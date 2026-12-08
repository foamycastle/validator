<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use ArrayObject;
use Countable;
use Foamycastle\Validator\Required;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SplObjectStorage;

#[CoversClass(Required::class)]
final class RequiredTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function missingValues(): iterable
    {
        yield 'null'              => [null];
        yield 'empty string'      => [''];
        yield 'whitespace only'   => ["  \t\n "];
        yield 'empty array'       => [[]];
        yield 'empty ArrayObject' => [new ArrayObject([])];
    }

    /** @return iterable<string, array{mixed}> */
    public static function presentValues(): iterable
    {
        yield 'non-empty string'         => ['bob'];
        yield 'string zero'              => ['0'];
        yield 'int zero'                 => [0];
        yield 'float zero'               => [0.0];
        yield 'false'                    => [false];
        yield 'array holding a falsy'    => [[0]];
        yield 'non-empty ArrayObject'    => [new ArrayObject([1])];
        yield 'object'                   => [new \stdClass()];
    }

    #[Test]
    #[DataProvider('missingValues')]
    public function missingValuesProduceOneViolation(mixed $value): void
    {
        $violations = (new Required())->validate($value, 'username');

        self::assertCount(1, $violations);
        self::assertInstanceOf(Violation::class, $violations[0]);
    }

    #[Test]
    #[DataProvider('presentValues')]
    public function presentValuesPass(mixed $value): void
    {
        self::assertSame([], (new Required())->validate($value, 'username'));
    }

    #[Test]
    public function thePathIsCopiedOntoTheViolation(): void
    {
        $violations = (new Required())->validate(null, 'user.address.zip');

        self::assertSame('user.address.zip', $violations[0]->path);
    }

    /**
     * Any empty Countable (not just ArrayObject) should count as missing.
     * Currently only arrays and ArrayObject are checked, so this fails.
     */
    #[Test]
    public function anEmptyCountableIsMissing(): void
    {
        $violations = (new Required())->validate(new SplObjectStorage(), 'tags');

        self::assertCount(1, $violations, 'An empty Countable should be reported as missing');
    }

    /**
     * Errors are meant to be keyed and coded, so every violation needs a code.
     * Required currently leaves the code empty, so this fails.
     */
    #[Test]
    #[DataProvider('missingValues')]
    public function violationsCarryACode(mixed $value): void
    {
        $violations = (new Required())->validate($value, 'username');

        self::assertNotSame('', $violations[0]->code, 'Required violations should carry a code');
    }

    #[Test]
    public function itCanBeCreatedFromAPropertyAttribute(): void
    {
        $fixture = new class {
            #[Required]
            public ?string $name = null;
        };

        $attributes = (new ReflectionProperty($fixture, 'name'))->getAttributes(Required::class);

        self::assertCount(1, $attributes);
        self::assertInstanceOf(Required::class, $attributes[0]->newInstance());
    }
}
