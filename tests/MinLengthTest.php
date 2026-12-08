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
    /** @return iterable<string, array{int, mixed}> */
    public static function tooShort(): iterable
    {
        yield 'short string'               => [3, 'ab'];
        yield 'empty string'               => [1, ''];
        yield 'multibyte counts as chars'  => [3, 'né'];       // 2 characters, 3 bytes
        yield 'short array'                => [3, [1, 2]];
        yield 'empty array'                => [1, []];
        yield 'short ArrayObject'          => [3, new ArrayObject([1])];
        yield 'small int'                  => [3, 2];
        yield 'small float'                => [3, 2.5];
    }

    /** @return iterable<string, array{int, mixed}> */
    public static function longEnough(): iterable
    {
        yield 'string exactly at minimum'  => [3, 'abc'];
        yield 'longer string'              => [3, 'abcdef'];
        yield 'multibyte string'           => [3, 'née'];
        yield 'emoji are one char each'    => [3, '😀😀😀'];    // 3 characters, 12 bytes
        yield 'array exactly at minimum'   => [3, [1, 2, 3]];
        yield 'ArrayObject at minimum'     => [3, new ArrayObject([1, 2, 3])];
        yield 'int exactly at minimum'     => [3, 3];
        yield 'larger int'                 => [3, 12];
        yield 'float at minimum'           => [3, 3.0];
    }

    /** @return iterable<string, array{mixed}> */
    public static function unmeasurable(): iterable
    {
        yield 'true'     => [true];
        yield 'false'    => [false];
        yield 'stdClass' => [new \stdClass()];
    }

    #[Test]
    #[DataProvider('tooShort')]
    public function tooShortValuesProduceOneViolation(int $min, mixed $value): void
    {
        $violations = (new MinLength($min))->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertInstanceOf(Violation::class, $violations[0]);
    }

    #[Test]
    #[DataProvider('longEnough')]
    public function longEnoughValuesPass(int $min, mixed $value): void
    {
        self::assertSame([], (new MinLength($min))->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('unmeasurable')]
    public function valuesWithNoLengthProduceAViolation(mixed $value): void
    {
        self::assertCount(1, (new MinLength(3))->validate($value, 'field'));
    }

    #[Test]
    public function theViolationCarriesPathCodeAndParams(): void
    {
        $violation = (new MinLength(3))->validate('ab', 'user.name')[0];

        self::assertSame('user.name', $violation->path);
        self::assertSame('Minimum Length', $violation->code);
        self::assertSame('3', $violation->params['expected']);
    }

    /**
     * null means "no value". Reporting that is Required's job, so MinLength
     * should skip it and let an optional field with a minimum length work.
     * Currently null falls into the "must be countable" branch, so this fails.
     */
    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new MinLength(3))->validate(null, 'nickname'));
    }

    /**
     * Any Countable should be measured, not just ArrayObject.
     * Currently this is reported as "must be countable somehow", so this fails.
     */
    #[Test]
    public function anyCountableIsMeasured(): void
    {
        $fiveItems = new class implements Countable {
            public function count(): int
            {
                return 5;
            }
        };

        self::assertSame([], (new MinLength(3))->validate($fiveItems, 'items'));
        self::assertCount(1, (new MinLength(6))->validate($fiveItems, 'items'));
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
}
