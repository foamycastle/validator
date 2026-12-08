<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use ArrayObject;
use Countable;
use Foamycastle\Validator\Exception\InvalidCountableValue;
use Foamycastle\Validator\MinLength;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionAttribute;
use ReflectionProperty;

#[CoversClass(MinLength::class)]
final class MinLengthTest extends TestCase
{
    /** @return iterable<string, array{int, mixed, string, int}> min, value, expected code, expected actual */
    public static function tooShort(): iterable
    {
        yield 'short string'              => [3, 'ab', MinLength::TOO_FEW_CHARS, 2];
        yield 'empty string'              => [1, '', MinLength::TOO_FEW_CHARS, 0];
        yield 'multibyte counts as chars' => [3, 'né', MinLength::TOO_FEW_CHARS, 2];   // 3 bytes
        yield 'short array'               => [3, [1, 2], MinLength::TOO_FEW_ELEMENTS, 2];
        yield 'empty array'               => [1, [], MinLength::TOO_FEW_ELEMENTS, 0];
        yield 'short ArrayObject'         => [3, new ArrayObject([1]), MinLength::TOO_FEW_ELEMENTS, 1];
        yield 'short Countable'           => [6, self::countableOf(5), MinLength::TOO_FEW_ELEMENTS, 5];
    }

    /** @return iterable<string, array{int, mixed}> */
    public static function longEnough(): iterable
    {
        yield 'string exactly at minimum' => [3, 'abc'];
        yield 'longer string'             => [3, 'abcdef'];
        yield 'multibyte string'          => [3, 'née'];
        yield 'emoji are one char each'   => [3, '😀😀😀'];    // 12 bytes
        yield 'array exactly at minimum'  => [3, [1, 2, 3]];
        yield 'longer array'              => [3, [1, 2, 3, 4]];
        yield 'ArrayObject at minimum'    => [3, new ArrayObject([1, 2, 3])];
        yield 'any Countable'             => [3, self::countableOf(5)];
    }

    /** @return iterable<string, array{mixed, string}> value, its type name */
    public static function wrongTypes(): iterable
    {
        yield 'int'      => [12, 'int'];
        yield 'float'    => [2.5, 'float'];
        yield 'true'     => [true, 'bool'];
        yield 'stdClass' => [new \stdClass(), 'stdClass'];
    }

    #[Test]
    #[DataProvider('tooShort')]
    public function tooShortValuesAreReportedWithTheirMeasurement(int $min, mixed $value, string $code, int $actual): void
    {
        $violations = (new MinLength($min))->validate($value, 'user.name');

        self::assertCount(1, $violations);
        self::assertSame('user.name', $violations[0]->path);
        self::assertSame(MinLength::key($code), $violations[0]->code);
        self::assertSame(['actual' => $actual, 'expected' => $min], $violations[0]->params);
    }

    #[Test]
    #[DataProvider('longEnough')]
    public function longEnoughValuesPass(int $min, mixed $value): void
    {
        self::assertSame([], (new MinLength($min))->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('wrongTypes')]
    public function valuesWithNoLengthAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new MinLength(3))->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame(MinLength::key(MinLength::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['actual' => $type, 'expected' => 'string|countable'], $violations[0]->params);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'too few chars'    => ['ab', 'min_length_toofew_chars'];
        yield 'too few elements' => [[1, 2], 'min_length_toofew_elements'];
        yield 'invalid type'     => [42, 'min_length_invalid_type'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheMinLengthPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new MinLength(3))->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new MinLength(3))->validate(null, 'nickname'));
    }

    #[Test]
    public function theRawValueNeverAppearsInTheViolation(): void
    {
        $violation = (new MinLength(20))->validate('hunter2', 'password')[0];

        self::assertStringNotContainsString('hunter2', $violation->message);
        self::assertNotContains('hunter2', $violation->params);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidMinimums(): iterable
    {
        yield 'zero'     => [0];
        yield 'negative' => [-5];
    }

    #[Test]
    #[DataProvider('invalidMinimums')]
    public function aMinimumBelowOneIsRejected(int $min): void
    {
        $this->expectException(InvalidCountableValue::class);

        new MinLength($min);
    }

    #[Test]
    public function itCanBeCreatedFromRepeatedPropertyAttributes(): void
    {
        $fixture = new class {
            #[MinLength(3)]
            #[MinLength(5)]
            public string $name = '';
        };

        $rules = array_map(
            static fn (ReflectionAttribute $attribute): MinLength => $attribute->newInstance(),
            (new ReflectionProperty($fixture, 'name'))->getAttributes(MinLength::class),
        );

        self::assertSame([3, 5], array_map(static fn (MinLength $rule): int => $rule->minLength, $rules));
    }

    private static function countableOf(int $count): Countable
    {
        return new readonly class ($count) implements Countable {
            public function __construct(private int $count)
            {
            }

            public function count(): int
            {
                return $this->count;
            }
        };
    }
}
