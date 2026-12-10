<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Enum;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Tests\Fixtures\Priority;
use Foamycastle\Validator\Tests\Fixtures\Status;
use Foamycastle\Validator\Tests\Fixtures\Suit;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

#[CoversClass(Enum::class)]
final class EnumTest extends TestCase
{
    // -------------------------------------------------------- string-backed

    /** @return iterable<string, array{mixed}> */
    public static function validStatusValues(): iterable
    {
        yield 'first value'      => ['draft'];
        yield 'another value'    => ['published'];
        yield 'enum case'        => [Status::Draft];
        yield 'another case'     => [Status::Archived];
        yield 'Stringable value' => [self::stringable('draft')];
    }

    #[Test]
    #[DataProvider('validStatusValues')]
    public function validValuesOfAStringEnumPass(mixed $value): void
    {
        self::assertSame([], (new Enum(Status::class))->validate($value, 'status'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function unknownStatusValues(): iterable
    {
        yield 'unknown value'      => ['deleted'];
        yield 'different case'     => ['Draft'];
        yield 'surrounding space'  => [' draft'];
        yield 'case name'          => ['Published'];
        yield 'empty string'       => [''];
    }

    #[Test]
    #[DataProvider('unknownStatusValues')]
    public function unknownValuesOfAStringEnumAreReported(mixed $value): void
    {
        $violations = (new Enum(Status::class))->validate($value, 'post.status');

        self::assertSame(['enum_invalid_value'], self::codes($violations));
        self::assertSame('post.status', $violations[0]->path);
    }

    /** @return iterable<string, array{mixed}> */
    public static function wrongTypesForStatus(): iterable
    {
        yield 'float'              => [1.5];
        yield 'true'               => [true];
        yield 'array'              => [['draft']];
        yield 'plain object'       => [new \stdClass()];
        yield 'case of other enum' => [Priority::Low];
    }

    #[Test]
    #[DataProvider('wrongTypesForStatus')]
    public function wrongTypesForAStringEnumAreATypeMismatch(mixed $value): void
    {
        self::assertSame(['enum_invalid_type'], self::codes((new Enum(Status::class))->validate($value, 'status')));
    }

    // ----------------------------------------------------------- int-backed

    /** @return iterable<string, array{mixed}> */
    public static function validPriorityValues(): iterable
    {
        yield 'int'             => [1];
        yield 'another int'     => [2];
        yield 'negative int'    => [-1];
        yield 'int string'      => ['1'];
        yield 'negative string' => ['-1'];
        yield 'enum case'       => [Priority::High];
    }

    #[Test]
    #[DataProvider('validPriorityValues')]
    public function validValuesOfAnIntEnumPass(mixed $value): void
    {
        self::assertSame([], (new Enum(Priority::class))->validate($value, 'priority'));
    }

    #[Test]
    public function unknownValuesOfAnIntEnumAreReported(): void
    {
        $rule = new Enum(Priority::class);

        self::assertSame(['enum_invalid_value'], self::codes($rule->validate(3, 'priority')));
        self::assertSame(['enum_invalid_value'], self::codes($rule->validate('0', 'priority')));
        self::assertSame(['enum_invalid_value'], self::codes($rule->validate('99999999999999999999', 'priority')));
    }

    /** @return iterable<string, array{mixed}> */
    public static function stringsThatAreNotPlainIntegers(): iterable
    {
        yield 'leading zero'      => ['01'];
        yield 'leading space'     => [' 1'];
        yield 'trailing newline'  => ["1\n"];
        yield 'decimal'           => ['1.5'];
        yield 'whole decimal'     => ['1.0'];
        yield 'trailing letters'  => ['1abc'];
        yield 'leading letters'   => ['x1'];
        yield 'plus sign'         => ['+1'];
        yield 'letters'           => ['abc'];
        yield 'empty'             => [''];
    }

    #[Test]
    #[DataProvider('stringsThatAreNotPlainIntegers')]
    public function stringsThatAreNotPlainIntegersAreATypeMismatchForAnIntEnum(string $value): void
    {
        self::assertSame(['enum_invalid_type'], self::codes((new Enum(Priority::class))->validate($value, 'priority')));
    }

    #[Test]
    public function otherTypesForAnIntEnumAreATypeMismatch(): void
    {
        $rule = new Enum(Priority::class);

        self::assertSame(['enum_invalid_type'], self::codes($rule->validate(1.0, 'priority')));
        self::assertSame(['enum_invalid_type'], self::codes($rule->validate(true, 'priority')));
        self::assertSame(['enum_invalid_type'], self::codes($rule->validate(Status::Draft, 'priority')));
    }

    // ------------------------------------------------------- shared behaviour

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Enum(Status::class))->validate(null, 'status'));
        self::assertSame([], (new Enum(Priority::class))->validate(null, 'priority'));
    }

    #[Test]
    public function aThrowingToStringBecomesAViolationWithoutItsMessage(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('token xyz789 expired');
            }
        };

        $violations = (new Enum(Status::class))->validate($broken, 'status');

        self::assertSame(['enum_extract_failed'], self::codes($violations));
        self::assertStringNotContainsString('xyz789', (string) json_encode($violations));
    }

    #[Test]
    public function theRejectedValueNeverAppearsInTheViolation(): void
    {
        $violations = (new Enum(Status::class))->validate('secret-status-value', 'status');

        self::assertStringNotContainsString('secret-status-value', (string) json_encode($violations));
    }

    /** @return iterable<string, array{string}> */
    public static function notBackedEnums(): iterable
    {
        yield 'pure enum'       => [Suit::class];
        yield 'missing class'   => ['App\\DoesNotExist'];
        yield 'ordinary class'  => [\stdClass::class];
        yield 'interface'       => [\BackedEnum::class];
    }

    #[Test]
    #[DataProvider('notBackedEnums')]
    public function onlyBackedEnumsCanBeUsed(string $class): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Enum($class);
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Enum(Status::class);

        self::assertSame(['enum_invalid_value'], self::codes($rule->validate('deleted', 'first')));
        self::assertSame([], $rule->validate('draft', 'second'));
        self::assertSame('third', $rule->validate('x', 'third')[0]->path);
    }

    #[Test]
    public function itWorksInsideEach(): void
    {
        $violations = (new Each(new Enum(Priority::class)))->validate([1, '2', '3', 'high'], 'levels');

        self::assertSame(
            [['levels.2', 'enum_invalid_value'], ['levels.3', 'enum_invalid_type']],
            array_map(static fn (Violation $v): array => [$v->path, $v->code], $violations),
        );
    }

    #[Test]
    public function itWorksAsAnAttribute(): void
    {
        $fixture = new class {
            #[Required]
            #[Enum(Status::class)]
            public ?string $status = 'deleted';

            #[Enum(Status::class)]
            public ?Status $state = Status::Archived;

            #[Enum(Priority::class)]
            public int|string|null $priority = '2';
        };

        self::assertCount(1, (new ReflectionProperty($fixture, 'status'))->getAttributes(Enum::class));
        self::assertSame(['enum_invalid_value'], Validator::validate($fixture)->codes());
        self::assertCount(1, Validator::validate($fixture)->forPath('status'));
    }

    /**
     * @param list<Violation> $violations
     * @return list<string>
     */
    private static function codes(array $violations): array
    {
        return array_map(static fn (Violation $violation): string => $violation->code, $violations);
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
