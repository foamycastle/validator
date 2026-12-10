<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\In;
use Foamycastle\Validator\Tests\Fixtures\Status;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use ValueError;

#[CoversClass(In::class)]
final class InTest extends TestCase
{
    /** @return iterable<string, array{list<mixed>, mixed}> allowed list, a value in it */
    public static function allowedValues(): iterable
    {
        yield 'string'           => [['draft', 'published'], 'published'];
        yield 'empty string'     => [['', 'x'], ''];
        yield 'int'              => [[10, 25, 50], 25];
        yield 'float'            => [[0.5, 1.5], 1.5];
        yield 'bool'             => [[true], true];
        yield 'enum case'        => [[Status::Draft, Status::Published], Status::Draft];
        yield 'mixed list'       => [['a', 1, Status::Archived], 1];
        yield 'list with keys'   => [['first' => 'x', 'second' => 'y'], 'y'];
    }

    /** @param list<mixed> $allowed */
    #[Test]
    #[DataProvider('allowedValues')]
    public function aValueInTheListPasses(array $allowed, mixed $value): void
    {
        self::assertSame([], (new In($allowed))->validate($value, 'field'));
    }

    /** @return iterable<string, array{list<mixed>, mixed}> allowed list, a value that must be rejected */
    public static function rejectedValues(): iterable
    {
        yield 'other string'                  => [['draft', 'published'], 'deleted'];
        yield 'different case'                => [['draft', 'published'], 'Draft'];
        yield 'surrounding space'             => [['draft', 'published'], ' draft'];
        yield 'empty string'                  => [['draft', 'published'], ''];
        yield 'true against strings'          => [['draft', 'published'], true];
        yield 'numeric string against ints'   => [[10, 25, 50], '10'];
        yield 'exponent string against ints'  => [[10, 25, 50], '1e1'];
        yield 'float against ints'            => [[10, 25, 50], 10.0];
        yield 'int against numeric strings'   => [['10', '25'], 10];
        yield 'false against zero'            => [[0, 1], false];
        yield 'zero against an empty string'  => [['', 'x'], 0];
        yield 'enum value string'             => [[Status::Draft, Status::Published], 'draft'];
        yield 'enum case not listed'          => [[Status::Draft, Status::Published], Status::Archived];
        yield 'NAN never matches'             => [[NAN], NAN];
        yield 'array'                         => [['draft'], ['draft']];
        yield 'object'                        => [['draft'], new \stdClass()];
    }

    /** @param list<mixed> $allowed */
    #[Test]
    #[DataProvider('rejectedValues')]
    public function aValueNotInTheListIsReported(array $allowed, mixed $value): void
    {
        $violations = (new In($allowed))->validate($value, 'post.status');

        self::assertCount(1, $violations);
        self::assertSame('in_not_allowed', $violations[0]->code);
        self::assertSame(In::key(In::NOT_ALLOWED), $violations[0]->code);
        self::assertSame('post.status', $violations[0]->path);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new In(['draft']))->validate(null, 'field'));
    }

    #[Test]
    public function theRejectedValueNeverAppearsInTheViolation(): void
    {
        $violations = (new In(['draft', 'published']))->validate('s3cret-value', 'field');

        self::assertStringNotContainsString('s3cret-value', (string) json_encode($violations));
    }

    #[Test]
    public function anEmptyListThrows(): void
    {
        $this->expectException(ValueError::class);

        new In([]);
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new In(['draft', 'published']);

        self::assertCount(1, $rule->validate('deleted', 'first'));
        self::assertSame([], $rule->validate('draft', 'second'));
        self::assertSame('third', $rule->validate('x', 'third')[0]->path);
    }

    #[Test]
    public function itWorksInsideEach(): void
    {
        $violations = (new Each(new In(['red', 'green', 'blue'])))->validate(['red', 'pink', 'blue', 'RED'], 'colors');

        self::assertSame(
            [['colors.1', 'in_not_allowed'], ['colors.3', 'in_not_allowed']],
            array_map(static fn (Violation $v): array => [$v->path, $v->code], $violations),
        );
    }

    #[Test]
    public function itWorksAsAnAttributeWithStringsAndEnumCases(): void
    {
        $post = new class {
            #[In(['draft', 'published'])]
            public ?string $status = 'deleted';

            #[In([Status::Draft, Status::Published])]
            public ?Status $state = Status::Archived;

            #[In([10, 25, 50])]
            public ?int $perPage = 25;
        };

        $result = Validator::validate($post);

        self::assertSame(['in_not_allowed', 'in_not_allowed'], $result->codes());
        self::assertCount(1, $result->forPath('status'));
        self::assertCount(1, $result->forPath('state'));
        self::assertSame([], $result->forPath('perPage'));
    }

    #[Test]
    public function itCanBeRepeatedOnOneProperty(): void
    {
        $fixture = new class {
            #[In(['a', 'b', 'c'])]
            #[In(['b', 'c', 'd'])]
            public ?string $letter = 'a';
        };

        self::assertCount(2, (new ReflectionProperty($fixture, 'letter'))->getAttributes(In::class));
        self::assertSame(['in_not_allowed'], Validator::validate($fixture)->codes());

        $fixture->letter = 'b';
        self::assertTrue(Validator::validate($fixture)->isValid());
    }
}
