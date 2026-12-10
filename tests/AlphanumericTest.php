<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Alphanumeric;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

#[CoversClass(Alphanumeric::class)]
final class AlphanumericTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function alphanumericValues(): iterable
    {
        yield 'ASCII letters and digits' => ['abc123'];
        yield 'uppercase'                => ['ABC'];
        yield 'single digit zero'        => ['0'];
        yield 'composed accent'          => ["h\u{00E9}llo"];      // é as one code point
        yield 'decomposed accent'        => ["he\u{0301}llo"];     // e + combining acute accent
        yield 'CJK'                      => ['日本語'];
        yield 'Arabic-Indic digits'      => ['٣٤٥'];
        yield 'Stringable'               => [self::stringable('abc123')];
    }

    /** @return iterable<string, array{string}> */
    public static function nonAlphanumericStrings(): iterable
    {
        yield 'leading space'       => [' abc'];
        yield 'trailing space'      => ['abc '];
        yield 'inner space'         => ['ab cd'];
        yield 'trailing newline'    => ["abc\n"];
        yield 'whitespace only'     => ['   '];
        yield 'hyphen'              => ['ab-cd'];
        yield 'underscore'          => ['a_b'];
        yield 'punctuation'         => ['abc!'];
        yield 'negative number'     => ['-5'];
        yield 'decimal number'      => ['1.5'];
        yield 'superscript two'     => ['x²'];
        yield 'vulgar fraction'     => ['½'];
        yield 'circled digit'       => ['①'];
        yield 'invalid UTF-8'       => ["ab\xff"];
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonStrings(): iterable
    {
        yield 'int'          => [42];
        yield 'float'        => [1.5];
        yield 'infinity'     => [INF];
        yield 'true'         => [true];
        yield 'false'        => [false];
        yield 'empty array'  => [[]];
        yield 'array'        => [['abc']];
        yield 'plain object' => [new \stdClass()];
    }

    #[Test]
    #[DataProvider('alphanumericValues')]
    public function alphanumericValuesPass(mixed $value): void
    {
        self::assertSame([], (new Alphanumeric())->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('nonAlphanumericStrings')]
    public function stringsWithOtherCharactersAreReported(string $value): void
    {
        $rule = new Alphanumeric();
        $violations = $rule->validate($value, 'user.handle');

        self::assertCount(1, $violations);
        self::assertSame($rule->key(Alphanumeric::KEY_NONCHARS), $violations[0]->code);
        self::assertSame('user.handle', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value): void
    {
        $rule = new Alphanumeric();
        $violations = $rule->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($rule->key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['type' => get_debug_type($value)], $violations[0]->params);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Alphanumeric())->validate(null, 'field'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function blankValues(): iterable
    {
        yield 'empty string'           => [''];
        yield 'Stringable giving empty' => [self::stringable('')];
    }

    #[Test]
    #[DataProvider('blankValues')]
    public function blankValuesAreReported(mixed $value): void
    {
        $rule = new Alphanumeric();
        $violations = $rule->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($rule->key(Alphanumeric::KEY_BLANK), $violations[0]->code);
    }

    #[Test]
    public function aThrowingToStringBecomesAViolationWithoutItsMessage(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('SQLSTATE[42S02] table users_secret missing');
            }
        };

        $rule = new Alphanumeric();
        $violations = $rule->validate($broken, 'field');

        self::assertCount(1, $violations);
        self::assertSame($rule->key(StringRule::EXTRACT_FAILED), $violations[0]->code);
        self::assertSame(['class' => 'Stringable@anonymous'], $violations[0]->params);
        self::assertStringNotContainsString('users_secret', (string) json_encode($violations[0]));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'not alphanumeric' => ['ab-cd', 'alphanumeric_not_alnum'];
        yield 'blank'            => ['', 'alphanumeric_blank'];
        yield 'invalid type'     => [42, 'alphanumeric_invalid_type'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheAlphanumericPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new Alphanumeric())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function itCanBeCreatedFromAPropertyAttribute(): void
    {
        $fixture = new class {
            #[Alphanumeric]
            public ?string $handle = null;
        };

        $attributes = (new ReflectionProperty($fixture, 'handle'))->getAttributes(Alphanumeric::class);

        self::assertCount(1, $attributes);
        self::assertInstanceOf(Alphanumeric::class, $attributes[0]->newInstance());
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
