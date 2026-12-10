<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\NumberRule;
use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Range;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(Range::class)]
#[CoversClass(NumberRule::class)]
final class RangeTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function insideOneToTen(): iterable
    {
        yield 'lower bound'          => [1];
        yield 'upper bound'          => [10];
        yield 'middle'               => [5];
        yield 'float'                => [5.5];
        yield 'float at lower bound' => [1.0];
        yield 'string'               => ['5'];
        yield 'string lower bound'   => ['1'];
        yield 'string upper bound'   => ['10'];
        yield 'decimal string'       => ['5.5'];
        yield 'decimal string bound' => ['10.0'];
    }

    #[Test]
    #[DataProvider('insideOneToTen')]
    public function valuesInsideTheRangePass(mixed $value): void
    {
        self::assertSame([], (new Range(1, 10))->validate($value, 'quantity'));
    }

    /** @return iterable<string, array{mixed, string}> value, code */
    public static function outsideOneToTen(): iterable
    {
        yield 'just below'          => [0, 'range_below'];
        yield 'negative'            => [-1, 'range_below'];
        yield 'float just below'    => [0.999, 'range_below'];
        yield 'string below'        => ['0', 'range_below'];
        yield 'decimal string below' => ['0.5', 'range_below'];
        yield 'negative string'     => ['-1', 'range_below'];
        yield 'just above'          => [11, 'range_above'];
        yield 'float just above'    => [10.001, 'range_above'];
        yield 'string above'        => ['11', 'range_above'];
        yield 'decimal string above' => ['10.5', 'range_above'];
    }

    #[Test]
    #[DataProvider('outsideOneToTen')]
    public function valuesOutsideTheRangeAreReported(mixed $value, string $code): void
    {
        $violations = (new Range(1, 10))->validate($value, 'order.quantity');

        self::assertSame([$code], self::codes($violations));
        self::assertSame('order.quantity', $violations[0]->path);
        self::assertSame(['min' => 1, 'max' => 10], $violations[0]->params);
    }

    #[Test]
    public function aMinimumOnlyRange(): void
    {
        $rule = new Range(min: 5);

        self::assertSame([], $rule->validate(5, 'n'));
        self::assertSame([], $rule->validate(PHP_INT_MAX, 'n'));
        self::assertSame(['range_below'], self::codes($rule->validate(4, 'n')));
        self::assertSame(['min' => 5], $rule->validate(4, 'n')[0]->params);
    }

    #[Test]
    public function aMaximumOnlyRange(): void
    {
        $rule = new Range(max: 100);

        self::assertSame([], $rule->validate(100, 'n'));
        self::assertSame([], $rule->validate(PHP_INT_MIN, 'n'));
        self::assertSame(['range_above'], self::codes($rule->validate(101, 'n')));
        self::assertSame(['max' => 100], $rule->validate(101, 'n')[0]->params);
    }

    #[Test]
    public function negativeAndDecimalLimitsWork(): void
    {
        self::assertSame([], (new Range(min: -5))->validate('-5', 'n'));
        self::assertSame(['range_below'], self::codes((new Range(min: -5))->validate('-6', 'n')));
        self::assertSame([], (new Range(min: 0.1))->validate(0.1, 'n'));
        self::assertSame(['range_below'], self::codes((new Range(min: 0.1))->validate(0, 'n')));
        self::assertSame([], (new Range(max: 0))->validate('-0.5', 'n'));
        self::assertSame(['range_above'], self::codes((new Range(max: -1))->validate(0, 'n')));
    }

    #[Test]
    public function equalBoundsAcceptOnlyThatValue(): void
    {
        $rule = new Range(5, 5);

        self::assertSame([], $rule->validate(5, 'n'));
        self::assertSame(['range_below'], self::codes($rule->validate(4, 'n')));
        self::assertSame(['range_above'], self::codes($rule->validate(6, 'n')));
    }

    /** @return iterable<string, array{mixed}> */
    public static function stringsThatAreNotPlainDecimals(): iterable
    {
        yield 'leading space'     => [' 5'];
        yield 'trailing space'    => ['5 '];
        yield 'trailing newline'  => ["5\n"];
        yield 'plus sign'         => ['+5'];
        yield 'leading dot'       => ['.5'];
        yield 'trailing dot'      => ['5.'];
        yield 'exponent'          => ['1e1'];
        yield 'leading zero'      => ['05'];
        yield 'hex'               => ['0x5'];
        yield 'thousands comma'   => ['1,000'];
        yield 'empty'             => [''];
        yield 'letters'           => ['abc'];
        yield 'Arabic-Indic digit' => ['١'];
    }

    #[Test]
    #[DataProvider('stringsThatAreNotPlainDecimals')]
    public function stringsThatAreNotPlainDecimalsAreATypeMismatch(string $value): void
    {
        $violations = (new Range(1, 10))->validate($value, 'n');

        self::assertSame(['range_invalid_type'], self::codes($violations));
        self::assertSame(['type' => 'string'], $violations[0]->params);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function otherTypes(): iterable
    {
        yield 'true'   => [true, 'bool'];
        yield 'false'  => [false, 'bool'];
        yield 'array'  => [[5], 'array'];
        yield 'object' => [new \stdClass(), 'stdClass'];
    }

    #[Test]
    #[DataProvider('otherTypes')]
    public function otherTypesAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new Range(1, 10))->validate($value, 'n');

        self::assertSame([Range::key(NumberRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => $type], $violations[0]->params);
    }

    #[Test]
    public function nanIsRejected(): void
    {
        self::assertSame(['range_is_nan'], self::codes((new Range(1, 10))->validate(NAN, 'n')));
        self::assertSame(['range_is_nan'], self::codes((new Range(min: 0))->validate(NAN, 'n')));
        self::assertSame(['range_is_nan'], self::codes((new Range(max: 0))->validate(NAN, 'n')));
    }

    #[Test]
    public function infinityIsRejectedEvenOnTheOpenSide(): void
    {
        self::assertSame(['range_infinity'], self::codes((new Range(1, 10))->validate(INF, 'n')));
        self::assertSame(['range_infinity'], self::codes((new Range(min: 0))->validate(INF, 'n')));
        self::assertSame(['range_infinity'], self::codes((new Range(max: 0))->validate(-INF, 'n')));
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Range(1, 10))->validate(null, 'n'));
    }

    #[Test]
    public function aHugeIntegerStringIsComparedAsAFloat(): void
    {
        // One more than PHP_INT_MAX becomes a float, which rounds to the same value as PHP_INT_MAX.
        // A value far enough over is still caught.
        $rule = new Range(max: PHP_INT_MAX);

        self::assertSame([], $rule->validate((string) PHP_INT_MAX, 'n'));
        self::assertSame(['range_above'], self::codes($rule->validate('99999999999999999999', 'n')));
    }

    #[Test]
    public function theValueNeverAppearsInTheViolation(): void
    {
        $violations = (new Range(1, 10))->validate('987654321', 'n');

        self::assertStringNotContainsString('987654321', (string) json_encode($violations));
    }

    /** @return iterable<string, array{int|float|null, int|float|null}> */
    public static function impossibleRanges(): iterable
    {
        yield 'no bounds'                   => [null, null];
        yield 'min above max'               => [10, 1];
        yield 'decimal min above max'       => [1.5, 1.4];
        yield 'negative min above negative max' => [-1, -5];
    }

    #[Test]
    #[DataProvider('impossibleRanges')]
    public function impossibleRangesThrow(int|float|null $min, int|float|null $max): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Range($min, $max);
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Range(1, 10);

        self::assertSame(['range_above'], self::codes($rule->validate(11, 'first')));
        self::assertSame([], $rule->validate('5', 'second'));
        self::assertSame('third', $rule->validate(0, 'third')[0]->path);
    }

    #[Test]
    public function itWorksInsideEach(): void
    {
        $violations = (new Each(new Range(0, 5)))->validate([1, '9', 'x', NAN], 'scores');

        self::assertSame(
            [['scores.1', 'range_above'], ['scores.2', 'range_invalid_type'], ['scores.3', 'range_is_nan']],
            array_map(static fn (Violation $v): array => [$v->path, $v->code], $violations),
        );
    }

    #[Test]
    public function itWorksAsARepeatableAttribute(): void
    {
        $fixture = new class {
            #[Range(1, 100)]
            #[Range(min: 10)]
            public int|string|null $perPage = 5;
        };

        self::assertCount(2, (new ReflectionProperty($fixture, 'perPage'))->getAttributes(Range::class));
        self::assertSame(['range_below'], Validator::validate($fixture)->codes());

        $fixture->perPage = '250';
        self::assertSame(['range_above'], Validator::validate($fixture)->codes());

        $fixture->perPage = '25';
        self::assertTrue(Validator::validate($fixture)->isValid());
    }

    /**
     * @param list<Violation> $violations
     * @return list<string>
     */
    private static function codes(array $violations): array
    {
        return array_map(static fn (Violation $violation): string => $violation->code, $violations);
    }
}
