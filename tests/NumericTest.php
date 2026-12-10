<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Numeric;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Stringable;

#[CoversClass(Numeric::class)]
final class NumericTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function numericValues(): iterable
    {
        yield 'int'                   => [42];
        yield 'negative int'          => [-7];
        yield 'zero'                  => [0];
        yield 'float'                 => [1.5];
        yield 'integer string'        => ['42'];
        yield 'negative string'       => ['-3.5'];
        yield 'explicit plus sign'    => ['+5'];
        yield 'leading decimal point' => ['.5'];
        yield 'trailing decimal point' => ['5.'];
        yield 'exponent'              => ['1e5'];
        yield 'surrounding spaces'    => [' 42 '];
        yield 'trailing newline'      => ["42\n"];
        yield 'infinity'              => [INF];
        yield 'not a number'          => [NAN];
        yield 'Stringable'            => [self::stringable('42')];
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonNumericStrings(): iterable
    {
        yield 'letters'               => ['abc'];
        yield 'empty string'          => [''];
        yield 'whitespace only'       => ['   '];
        yield 'hex'                   => ['0x1A'];
        yield 'digit separator'       => ['1_000'];
        yield 'NUL byte after'        => ["42\0"];
        yield 'NUL byte before'       => ["\0" . '42'];
        yield 'Stringable of letters' => [self::stringable('abc')];
    }

    /** @return iterable<string, array{mixed, string}> value, expected type param */
    public static function nonStrings(): iterable
    {
        yield 'true'            => [true, 'bool'];
        yield 'false'           => [false, 'bool'];
        yield 'array'           => [[1, 2], 'array'];
        yield 'plain object'    => [new \stdClass(), 'stdClass'];
        yield 'anonymous class' => [new class {}, 'class@anonymous'];
    }

    #[Test]
    #[DataProvider('numericValues')]
    public function numericValuesPass(mixed $value): void
    {
        self::assertSame([], (new Numeric())->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('nonNumericStrings')]
    public function nonNumericStringsAreReported(mixed $value): void
    {
        $violations = (new Numeric())->validate($value, 'order.quantity');

        self::assertCount(1, $violations);
        self::assertSame(Numeric::key(Numeric::KEY_FAIL_NUMERIC), $violations[0]->code);
        self::assertSame('order.quantity', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function otherTypesAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new Numeric())->validate($value, 'order.quantity');

        self::assertCount(1, $violations);
        self::assertSame(Numeric::key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame('order.quantity', $violations[0]->path);
        self::assertSame(['type' => $type], $violations[0]->params);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'not numeric'  => ['abc', 'numeric_fail_numeric'];
        yield 'invalid type' => [true, 'numeric_invalid_type'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheNumericPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new Numeric())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Numeric())->validate(null, 'field'));
    }

    #[Test]
    public function theRawValueNeverAppearsInTheViolation(): void
    {
        $violation = (new Numeric())->validate('hunter2', 'pin')[0];

        self::assertStringNotContainsString('hunter2', (string) json_encode($violation));
    }

    #[Test]
    public function itCanBeCreatedFromAPropertyAttribute(): void
    {
        $fixture = new class {
            #[Numeric]
            public mixed $quantity = null;
        };

        $attributes = (new ReflectionProperty($fixture, 'quantity'))->getAttributes(Numeric::class);

        self::assertCount(1, $attributes);
        self::assertInstanceOf(Numeric::class, $attributes[0]->newInstance());
    }

    private static function stringable(string $text): Stringable
    {
        return new readonly class ($text) implements Stringable {
            public function __construct(private string $text)
            {
            }

            public function __toString(): string
            {
                return $this->text;
            }
        };
    }
}
