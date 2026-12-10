<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\NumberRule;
use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Integer;
use Foamycastle\Validator\Rule\Range;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(Integer::class)]
#[CoversClass(NumberRule::class)]
final class IntegerTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function integers(): iterable
    {
        yield 'positive'            => [42];
        yield 'zero'                => [0];
        yield 'negative'            => [-7];
        yield 'PHP_INT_MAX'         => [PHP_INT_MAX];
        yield 'PHP_INT_MIN'         => [PHP_INT_MIN];
        yield 'string'              => ['42'];
        yield 'negative string'     => ['-7'];
        yield 'zero string'         => ['0'];
        yield 'negative zero string' => ['-0'];
        yield 'PHP_INT_MAX string'  => [(string) PHP_INT_MAX];
        yield 'PHP_INT_MIN string'  => [(string) PHP_INT_MIN];
    }

    #[Test]
    #[DataProvider('integers')]
    public function integersPass(mixed $value): void
    {
        self::assertSame([], (new Integer())->validate($value, 'quantity'));
    }

    /** @return iterable<string, array{mixed, string}> value, code */
    public static function notIntegers(): iterable
    {
        yield 'float with a fraction'        => [4.2, 'integer_has_fraction'];
        yield 'string with a fraction'       => ['4.2', 'integer_has_fraction'];
        yield 'negative fraction string'     => ['-0.5', 'integer_has_fraction'];
        yield 'tiny fraction'                => [1.0000001, 'integer_has_fraction'];
        yield 'whole float'                  => [4.0, 'integer_is_float'];
        yield 'whole float string'           => ['4.0', 'integer_is_float'];
        yield 'negative whole float'         => [-12.0, 'integer_is_float'];
        yield 'zero as a float'              => [0.0, 'integer_is_float'];
        yield 'one past PHP_INT_MAX'         => ['9223372036854775808', 'integer_out_of_range'];
        yield 'far above'                    => ['99999999999999999999', 'integer_out_of_range'];
        yield 'large positive float'         => [1e19, 'integer_out_of_range'];
        yield 'large negative float'         => [-1e19, 'integer_out_of_range'];
        yield 'far below'                    => ['-99999999999999999999', 'integer_out_of_range'];
        yield 'NAN'                          => [NAN, 'integer_is_nan'];
        yield 'INF'                          => [INF, 'integer_infinity'];
        yield '-INF'                         => [-INF, 'integer_infinity'];
    }

    #[Test]
    #[DataProvider('notIntegers')]
    public function nonIntegerNumbersAreReported(mixed $value, string $code): void
    {
        $violations = (new Integer())->validate($value, 'order.quantity');

        self::assertSame([$code], self::codes($violations));
        self::assertSame('order.quantity', $violations[0]->path);
        self::assertSame([], $violations[0]->params);
    }

    #[Test]
    public function onePastPhpIntMinIsStillRejected(): void
    {
        // As a float it rounds to exactly PHP_INT_MIN, so it can't be told apart from a whole float;
        // it gets integer_is_float rather than integer_out_of_range, but it is never accepted.
        self::assertSame(['integer_is_float'], self::codes((new Integer())->validate('-9223372036854775809', 'n')));
    }

    /** @return iterable<string, array{mixed, string}> value, type */
    public static function otherTypes(): iterable
    {
        yield 'true'               => [true, 'bool'];
        yield 'false'              => [false, 'bool'];
        yield 'leading space'      => [' 5', 'string'];
        yield 'exponent'           => ['1e3', 'string'];
        yield 'leading zero'       => ['05', 'string'];
        yield 'hex'                => ['0x5', 'string'];
        yield 'plus sign'          => ['+5', 'string'];
        yield 'empty string'       => ['', 'string'];
        yield 'letters'            => ['abc', 'string'];
        yield 'array'              => [[1], 'array'];
        yield 'object'             => [new \stdClass(), 'stdClass'];
    }

    #[Test]
    #[DataProvider('otherTypes')]
    public function otherTypesAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new Integer())->validate($value, 'n');

        self::assertSame([Integer::key(NumberRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => $type], $violations[0]->params);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Integer())->validate(null, 'n'));
    }

    #[Test]
    public function theValueNeverAppearsInTheViolation(): void
    {
        $violations = (new Integer())->validate('123456.789', 'n');

        self::assertStringNotContainsString('123456', (string) json_encode($violations));
    }

    #[Test]
    public function rangeStillReportsNanAndInfinityWithItsOwnCodes(): void
    {
        // The checks moved into NumberRule; each rule keeps its own prefix.
        self::assertSame(['range_is_nan'], self::codes((new Range(1, 10))->validate(NAN, 'n')));
        self::assertSame(['range_infinity'], self::codes((new Range(1, 10))->validate(INF, 'n')));
        self::assertSame(['range_invalid_type'], self::codes((new Range(1, 10))->validate('0x5', 'n')));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Integer();

        self::assertSame(['integer_has_fraction'], self::codes($rule->validate(1.5, 'first')));
        self::assertSame([], $rule->validate('2', 'second'));
        self::assertSame('third', $rule->validate(3.0, 'third')[0]->path);
    }

    #[Test]
    public function itWorksInsideEach(): void
    {
        $violations = (new Each(new Integer()))->validate([1, '2', 3.5, 'x', 4.0], 'ids');

        self::assertSame(
            [['ids.2', 'integer_has_fraction'], ['ids.3', 'integer_invalid_type'], ['ids.4', 'integer_is_float']],
            array_map(static fn (Violation $v): array => [$v->path, $v->code], $violations),
        );
    }

    #[Test]
    public function itCombinesWithRangeAsAnAttribute(): void
    {
        $fixture = new class {
            #[Integer]
            #[Range(1, 99)]
            public int|string|null $quantity = '4.5';
        };

        self::assertCount(1, (new ReflectionProperty($fixture, 'quantity'))->getAttributes(Integer::class));
        self::assertSame(['integer_has_fraction'], Validator::validate($fixture)->codes());

        $fixture->quantity = '150';
        self::assertSame(['range_above'], Validator::validate($fixture)->codes());

        $fixture->quantity = '150.5';
        self::assertSame(['integer_has_fraction', 'range_above'], Validator::validate($fixture)->codes());

        $fixture->quantity = '42';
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
