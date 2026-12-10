<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use ArrayObject;
use Foamycastle\Validator\Rule\Required;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use SplObjectStorage;

#[CoversClass(Required::class)]
final class RequiredTest extends TestCase
{
    /** @return iterable<string, array{mixed, string}> value, expected code */
    public static function missingValues(): iterable
    {
        yield 'null'              => [null, Required::CODE_NULL];
        yield 'empty string'      => ['', Required::CODE_BLANK_STRING];
        yield 'whitespace only'   => ["  \t\n ", Required::CODE_BLANK_STRING];
        yield 'empty array'       => [[], Required::CODE_EMPTY_COUNTABLE];
        yield 'empty ArrayObject' => [new ArrayObject([]), Required::CODE_EMPTY_COUNTABLE];
        yield 'empty Countable'   => [new SplObjectStorage(), Required::CODE_EMPTY_COUNTABLE];
    }

    /** @return iterable<string, array{mixed}> */
    public static function presentValues(): iterable
    {
        yield 'non-empty string'      => ['bob'];
        yield 'string zero'           => ['0'];
        yield 'int zero'              => [0];
        yield 'float zero'            => [0.0];
        yield 'false'                 => [false];
        yield 'array holding a falsy' => [[0]];
        yield 'non-empty ArrayObject' => [new ArrayObject([1])];
        yield 'object'                => [new \stdClass()];
    }

    #[Test]
    #[DataProvider('missingValues')]
    public function missingValuesAreReportedWithACode(mixed $value, string $code): void
    {
        $violations = (new Required())->validate($value, 'user.address.zip');

        self::assertCount(1, $violations);
        self::assertSame(Required::key($code), $violations[0]->code);
        self::assertSame('user.address.zip', $violations[0]->path);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'null'            => [null, 'required_null'];
        yield 'blank string'    => ['', 'required_blank_string'];
        yield 'empty countable' => [[], 'required_empty_countable'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheRequiredPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new Required())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    #[DataProvider('presentValues')]
    public function presentValuesPass(mixed $value): void
    {
        self::assertSame([], (new Required())->validate($value, 'username'));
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
