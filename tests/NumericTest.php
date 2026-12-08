<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Numeric;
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
    }

    /** @return iterable<string, array{mixed, string}> value, expected type param */
    public static function nonNumericValues(): iterable
    {
        yield 'letters'          => ['abc', 'string'];
        yield 'empty string'     => ['', 'string'];
        yield 'whitespace only'  => ['   ', 'string'];
        yield 'hex'              => ['0x1A', 'string'];
        yield 'digit separator'  => ['1_000', 'string'];
        yield 'NUL byte after'   => ["42\0", 'string'];
        yield 'NUL byte before'  => ["\0" . '42', 'string'];
        yield 'true'             => [true, 'bool'];
        yield 'false'            => [false, 'bool'];
        yield 'array'            => [[1, 2], 'array'];
        yield 'plain object'     => [new \stdClass(), 'stdClass'];
        yield 'anonymous class'  => [new class {}, 'class@anonymous'];
        yield 'Stringable'       => [self::stringable('42'), 'Stringable@anonymous'];
    }

    #[Test]
    #[DataProvider('numericValues')]
    public function numericValuesPass(mixed $value): void
    {
        self::assertSame([], (new Numeric())->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('nonNumericValues')]
    public function nonNumericValuesAreReportedWithTheirType(mixed $value, string $type): void
    {
        $violations = (new Numeric())->validate($value, 'order.quantity');

        self::assertCount(1, $violations);
        self::assertSame(Numeric::KEY_FAIL_NUMERIC, $violations[0]->code);
        self::assertSame('order.quantity', $violations[0]->path);
        self::assertSame(['type' => $type], $violations[0]->params);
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
