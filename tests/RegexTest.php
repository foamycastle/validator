<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Regex;
use Foamycastle\Validator\StringRule;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;

#[CoversClass(Regex::class)]
final class RegexTest extends TestCase
{
    /** Two capital letters, then six digits: a typical reference number. */
    private const string REFERENCE = '/^[A-Z]{2}[0-9]{6}\z/';

    /** @return iterable<string, array{string, string}> pattern, value */
    public static function matchingValues(): iterable
    {
        yield 'reference number'         => [self::REFERENCE, 'AB123456'];
        yield 'unanchored, middle'       => ['/[0-9]+/', 'abc123def'];
        yield 'case-insensitive flag'    => ['/^hello\z/i', 'HeLLo'];
        yield 'other delimiters'         => ['~^https?://~', 'https://example.com'];
        yield 'unicode with /u'          => ['/^\p{L}+\z/u', 'Ünïcödé'];
        yield 'empty string allowed'     => ['/^[a-z]*\z/', ''];
        yield 'dollar before newline'    => ['/^[0-9]+$/', "123\n"];
    }

    #[Test]
    #[DataProvider('matchingValues')]
    public function matchingValuesPass(string $pattern, string $value): void
    {
        self::assertSame([], (new Regex($pattern))->validate($value, 'field'));
    }

    /** @return iterable<string, array{string, string}> pattern, value */
    public static function nonMatches(): iterable
    {
        yield 'lowercase'                => [self::REFERENCE, 'ab123456'];
        yield 'too short'                => [self::REFERENCE, 'AB12345'];
        yield 'too long'                 => [self::REFERENCE, 'AB1234567'];
        yield 'trailing newline with \z' => [self::REFERENCE, "AB123456\n"];
        yield 'leading space'            => [self::REFERENCE, ' AB123456'];
        yield 'empty string'             => [self::REFERENCE, ''];
        yield 'case matters without /i'  => ['/^hello\z/', 'HeLLo'];
    }

    #[Test]
    #[DataProvider('nonMatches')]
    public function nonMatchingValuesFail(string $pattern, string $value): void
    {
        $violations = (new Regex($pattern))->validate($value, 'order.reference');

        self::assertSame(['regex_no_match'], self::codes($violations));
        self::assertSame('order.reference', $violations[0]->path);
        self::assertSame([], $violations[0]->params);
    }

    #[Test]
    public function matchFalseRejectsMatchingValues(): void
    {
        $rule = new Regex('~https?://~i', match: false);

        self::assertSame([], $rule->validate('John Smith', 'name'));
        self::assertSame(['regex_match'], self::codes($rule->validate('visit http://spam.example', 'name')));
        self::assertSame(['regex_match'], self::codes($rule->validate('HTTPS://spam.example', 'name')));
    }

    /** @return iterable<string, array{string, string, string}> pattern, value, error message */
    public static function failures(): iterable
    {
        yield 'invalid UTF-8 with /u' => ['/^\w+\z/u', "abc\xff", 'Malformed UTF-8 characters, possibly incorrectly encoded'];
        yield 'backtrack limit'       => ['/^(a+)+$/', str_repeat('a', 30) . 'b', 'Backtrack limit exhausted'];
    }

    #[Test]
    #[DataProvider('failures')]
    public function aFailedMatchIsAViolationInEitherMode(string $pattern, string $value, string $message): void
    {
        foreach ([true, false] as $match) {
            $violations = (new Regex($pattern, $match))->validate($value, 'field');

            self::assertSame(['regex_failure'], self::codes($violations), $match ? 'match: true' : 'match: false');
            self::assertSame(['regex_message' => $message], $violations[0]->params);
        }
    }

    #[Test]
    public function theValueNeverAppearsInTheViolations(): void
    {
        $cases = [
            [new Regex(self::REFERENCE), 'secret-token-abc'],
            [new Regex('/secret/', match: false), 'my secret-token-abc'],
            [new Regex('/^\w+\z/u'), "secret-token-abc\xff"],
        ];

        foreach ($cases as [$rule, $value]) {
            $violations = $rule->validate($value, 'field');

            self::assertNotSame([], $violations);
            self::assertStringNotContainsString('token-abc', (string) json_encode($violations, JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }

    /** @return iterable<string, array{string, string}> pattern, part of the exception message */
    public static function invalidPatterns(): iterable
    {
        yield 'unclosed class'          => ['/[a-z+/', 'missing terminating ] for character class'];
        yield 'no delimiters, quantity' => ['[a-z]+', "Unknown modifier '+'"];
        yield 'no delimiters, anchor'   => ['^\d+$', "No ending delimiter '^' found"];
        yield 'empty'                   => ['', 'Empty regular expression'];
        yield 'unknown modifier'        => ['/abc/q', "Unknown modifier 'q'"];
    }

    #[Test]
    #[DataProvider('invalidPatterns')]
    public function anInvalidPatternThrowsWithTheReason(string $pattern, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        new Regex($pattern);
    }

    #[Test]
    public function aPatternWithoutDelimitersCanStillCompile(): void
    {
        // '[a-z]' has no delimiters, so PHP takes '[' and ']' as delimiters and runs 'a-z'.
        $rule = new Regex('[a-z]');

        self::assertSame(['regex_no_match'], self::codes($rule->validate('abc', 'field')));
        self::assertSame([], $rule->validate('xa-zx', 'field'));
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Regex(self::REFERENCE))->validate(null, 'field'));
        self::assertSame([], (new Regex(self::REFERENCE, match: false))->validate(null, 'field'));
    }

    #[Test]
    public function nonStringsAreATypeMismatch(): void
    {
        $violations = (new Regex('/^[0-9]+\z/'))->validate(42, 'field');

        self::assertSame([Regex::key(StringRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => 'int'], $violations[0]->params);
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        $value = new class implements Stringable {
            public function __toString(): string
            {
                return 'AB123456';
            }
        };

        self::assertSame([], (new Regex(self::REFERENCE))->validate($value, 'field'));
    }

    #[Test]
    public function aThrowingToStringBecomesAViolationWithoutItsMessage(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('session token abc123 expired');
            }
        };

        $violations = (new Regex(self::REFERENCE))->validate($broken, 'field');

        self::assertSame([Regex::key(StringRule::EXTRACT_FAILED)], self::codes($violations));
        self::assertStringNotContainsString('abc123', (string) json_encode($violations));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Regex(self::REFERENCE);

        self::assertSame(['regex_no_match'], self::codes($rule->validate('nope', 'first')));
        self::assertSame([], $rule->validate('AB123456', 'second'));
        self::assertSame(['regex_failure'], self::codes((new Regex('/^\w+\z/u'))->validate("x\xff", 'third')));
        self::assertSame(['regex_no_match'], self::codes($rule->validate('AB12', 'fourth')));
    }

    #[Test]
    public function itWorksAsARepeatableAttribute(): void
    {
        $result = Validator::validate(new class {
            #[Regex('/^[A-Za-z ]+\z/')]
            #[Regex('/admin/i', match: false)]
            public ?string $name = 'Site Admin';
        });

        self::assertSame(['regex_match'], $result->codes());
        self::assertSame('name', $result->violations[0]->path);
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
