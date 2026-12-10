<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

#[CoversClass(Email::class)]
final class EmailTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function validAddresses(): iterable
    {
        yield 'simple'                  => ['user@example.com'];
        yield 'plus tag'                => ['user+tag@example.com'];
        yield 'dotted local part'       => ['first.last@example.com'];
        yield 'subdomain'               => ['user@mail.example.co.uk'];
        yield 'shortest'                => ['a@b.c'];
        yield 'punycode domain'         => ['user@xn--exmple-cua.com'];
        yield 'IPv4 literal'            => ['user@[127.0.0.1]'];
        yield 'IPv6 literal'            => ['user@[IPv6:::1]'];
        yield '64-char local part'      => [str_repeat('a', 64) . '@example.com'];
        yield '63-char domain label'    => ['a@' . str_repeat('b', 63) . '.com'];
        yield 'Stringable'              => [self::stringable('user@example.com')];
    }

    /** @return iterable<string, array{string}> */
    public static function malformedAddresses(): iterable
    {
        yield 'no at sign'              => ['user.example.com'];
        yield 'nothing after at'        => ['bad@'];
        yield 'nothing before at'       => ['@example.com'];
        yield 'two at signs'            => ['a@b@example.com'];
        yield 'dotless domain'          => ['user@localhost'];
        yield 'trailing dot in local'   => ['user.@example.com'];
        yield 'double dot in local'     => ['us..er@example.com'];
        yield 'domain starts with hyphen' => ['user@-example.com'];
        yield 'trailing dot in domain'  => ['user@example.com.'];
        yield 'underscore in domain'    => ['user@sub_domain.com'];
        yield 'quoted local with space' => ['"john doe"@example.com'];
        yield 'leading space'           => [' user@example.com'];
        yield 'trailing newline'        => ["user@example.com\n"];
        yield 'whitespace only'         => ['   '];
        yield 'Unicode domain'          => ['user@exämple.com'];
        yield '65-char local part'      => [str_repeat('a', 65) . '@example.com'];
        yield '64-char domain label'    => ['a@' . str_repeat('b', 64) . '.com'];
        yield 'over 254 chars in total' => ['a@' . implode('.', array_fill(0, 4, str_repeat('b', 62))) . '.com'];
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonStrings(): iterable
    {
        yield 'int'          => [42];
        yield 'float'        => [1.5];
        yield 'true'         => [true];
        yield 'false'        => [false];
        yield 'empty array'  => [[]];
        yield 'array'        => [['user@example.com']];
        yield 'plain object' => [new \stdClass()];
    }

    /** @return iterable<string, array{mixed}> */
    public static function blankValues(): iterable
    {
        yield 'empty string'            => [''];
        yield 'Stringable giving empty' => [self::stringable('')];
    }

    #[Test]
    #[DataProvider('validAddresses')]
    public function validAddressesPass(mixed $value): void
    {
        self::assertSame([], (new Email())->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('validAddresses')]
    public function validAddressesStillPassWithUnicodeAllowed(mixed $value): void
    {
        self::assertSame([], (new Email(allowUnicode: true))->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('malformedAddresses')]
    public function malformedAddressesAreReported(string $value): void
    {
        $violations = (new Email())->validate($value, 'user.email');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(Email::KEY_EMAIL_MALFORMED), $violations[0]->code);
        self::assertSame('user.email', $violations[0]->path);
    }

    #[Test]
    public function aUnicodeLocalPartFailsByDefault(): void
    {
        $violations = (new Email())->validate('jöhn@example.com', 'field');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(Email::KEY_EMAIL_MALFORMED), $violations[0]->code);
    }

    #[Test]
    public function aUnicodeLocalPartPassesWhenAllowed(): void
    {
        self::assertSame([], (new Email(allowUnicode: true))->validate('jöhn@example.com', 'field'));
    }

    #[Test]
    public function aUnicodeDomainFailsEvenWhenUnicodeIsAllowed(): void
    {
        $violations = (new Email(allowUnicode: true))->validate('user@exämple.com', 'field');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(Email::KEY_EMAIL_MALFORMED), $violations[0]->code);
    }

    #[Test]
    public function theAddressIsNotEchoedInTheViolation(): void
    {
        $violations = (new Email())->validate('private.person@', 'field');

        self::assertCount(1, $violations);
        self::assertStringNotContainsString('private.person', (string) json_encode($violations[0]));
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value): void
    {
        $violations = (new Email())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['type' => get_debug_type($value)], $violations[0]->params);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Email())->validate(null, 'field'));
    }

    #[Test]
    #[DataProvider('blankValues')]
    public function blankValuesAreReported(mixed $value): void
    {
        $violations = (new Email())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(Email::KEY_EMAIL_BLANK), $violations[0]->code);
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

        $violations = (new Email())->validate($broken, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Email::key(StringRule::EXTRACT_FAILED), $violations[0]->code);
        self::assertSame(['class' => 'Stringable@anonymous'], $violations[0]->params);
        self::assertStringNotContainsString('users_secret', (string) json_encode($violations[0]));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'malformed'    => ['bad@', 'email_malformed'];
        yield 'blank'        => ['', 'email_blank'];
        yield 'invalid type' => [42, 'email_invalid_type'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheEmailPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new Email())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function itCanBeCreatedFromAPropertyAttribute(): void
    {
        $fixture = new class {
            #[Email(allowUnicode: true)]
            public ?string $email = null;
        };

        $attributes = (new ReflectionProperty($fixture, 'email'))->getAttributes(Email::class);

        self::assertCount(1, $attributes);
        $rule = $attributes[0]->newInstance();
        self::assertInstanceOf(Email::class, $rule);
        self::assertTrue($rule->allowUnicode);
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
