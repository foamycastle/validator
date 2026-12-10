<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Password;
use Foamycastle\Validator\StringRule;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;
use ValueError;

#[CoversClass(Password::class)]
final class PasswordTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function strongPasswords(): iterable
    {
        yield 'exactly 8 characters'     => ['Abcdef1!'];
        yield 'exactly 64 characters'    => [str_repeat('Aa1!', 16)];
        yield 'space as the symbol'      => ['Abcdef 1'];
        yield 'accented letters'         => ['Éabcdé1!'];
        yield 'Arabic-Indic digit'       => ['Abcdef٣!'];
        yield 'emoji as the symbol'      => ['Abcdef1😀'];
    }

    #[Test]
    #[DataProvider('strongPasswords')]
    public function strongPasswordsPass(string $password): void
    {
        self::assertSame([], (new Password())->validate($password, 'password'));
    }

    /** @return iterable<string, array{string, string}> password, the one code it should get */
    public static function oneRequirementMissing(): iterable
    {
        yield 'too short'    => ['Abcde1!', 'password_too_short'];
        yield 'too long'     => [str_repeat('Aa1!', 16) . 'A', 'password_too_long'];
        yield 'no lowercase' => ['ABCDEF1!', 'password_no_lowercase'];
        yield 'no uppercase' => ['abcdef1!', 'password_no_uppercase'];
        yield 'no digit'     => ['Abcdefg!', 'password_no_digit'];
        yield 'no symbol'    => ['Abcdefg1', 'password_no_symbol'];
    }

    #[Test]
    #[DataProvider('oneRequirementMissing')]
    public function eachMissingRequirementIsReported(string $password, string $code): void
    {
        $violations = (new Password())->validate($password, 'user.password');

        self::assertSame([$code], self::codes($violations));
        self::assertSame('user.password', $violations[0]->path);
    }

    #[Test]
    public function everyFailedRequirementIsReportedAtOnce(): void
    {
        self::assertSame(
            ['password_too_short', 'password_no_lowercase', 'password_no_uppercase', 'password_no_digit', 'password_no_symbol'],
            self::codes((new Password())->validate('', 'password')),
        );
        self::assertSame(
            ['password_too_short', 'password_no_uppercase', 'password_no_digit', 'password_no_symbol'],
            self::codes((new Password())->validate('a', 'password')),
        );
    }

    #[Test]
    public function lengthIsCountedInCharactersNotBytes(): void
    {
        // 8 characters, 12 bytes: long enough.
        self::assertSame([], (new Password())->validate('Éééé1!Ab', 'password'));

        // 64 characters, 96 bytes: not too long.
        self::assertSame([], (new Password())->validate(str_repeat('Éé1!', 16), 'password'));
    }

    #[Test]
    public function uppercaseAndLowercaseAreToldApart(): void
    {
        self::assertSame(['password_no_lowercase'], self::codes((new Password())->validate('ÉÀÇÔABC1!', 'password')));
        self::assertSame(['password_no_uppercase'], self::codes((new Password())->validate('éàçôabc1!', 'password')));
    }

    #[Test]
    public function lengthViolationsCarryOnlyTheLimit(): void
    {
        $short = (new Password())->validate('Ab1!', 'password')[0];
        $long = (new Password())->validate(str_repeat('Aa1!', 17), 'password')[0];

        self::assertSame(['min' => 8], $short->params);
        self::assertSame(['max' => 64], $long->params);
    }

    #[Test]
    public function thePasswordNeverAppearsInTheViolations(): void
    {
        $violations = (new Password())->validate('hunter2', 'password');

        self::assertNotSame([], $violations);
        self::assertStringNotContainsString('hunter2', (string) json_encode($violations));
    }

    #[Test]
    public function invalidUtf8IsOneViolationInsteadOfFour(): void
    {
        $violations = (new Password())->validate("Abcdef1!\xff", 'password');

        self::assertSame(['password_invalid_encoding'], self::codes($violations));
    }

    /** @return iterable<string, array{array<string, bool>, string, string}> flags, password, code that disappears */
    public static function requirementsTurnedOff(): iterable
    {
        yield 'uppercase' => [['reqUpper' => false], 'abcdef1!', 'password_no_uppercase'];
        yield 'lowercase' => [['reqLower' => false], 'ABCDEF1!', 'password_no_lowercase'];
        yield 'digit'     => [['reqNumber' => false], 'Abcdefg!', 'password_no_digit'];
        yield 'symbol'    => [['reqSymbol' => false], 'Abcdefg1', 'password_no_symbol'];
    }

    /** @param array<string, bool> $flags */
    #[Test]
    #[DataProvider('requirementsTurnedOff')]
    public function aRequirementCanBeTurnedOff(array $flags, string $password, string $code): void
    {
        self::assertSame([$code], self::codes((new Password())->validate($password, 'password')));
        self::assertSame([], (new Password(...$flags))->validate($password, 'password'));
    }

    #[Test]
    public function aLengthOnlyPolicyAcceptsAPassphrase(): void
    {
        $rule = new Password(minLength: 12, maxLength: 128, reqUpper: false, reqLower: false, reqNumber: false, reqSymbol: false);

        self::assertSame([], $rule->validate('correct horse battery staple', 'password'));
        self::assertSame(['password_too_short'], self::codes($rule->validate('elevenchars', 'password')));
    }

    #[Test]
    public function customLengthLimitsAreUsed(): void
    {
        $rule = new Password(minLength: 10, maxLength: 12);

        self::assertSame(['password_too_short'], self::codes($rule->validate('Abcdef1!', 'password')));
        self::assertSame([], $rule->validate('Abcdefgh1!', 'password'));
        self::assertSame(['password_too_long'], self::codes($rule->validate('Abcdefghijk1!', 'password')));
        self::assertSame(['min' => 10], $rule->validate('Abcdef1!', 'password')[0]->params);
    }

    #[Test]
    public function minimumAndMaximumMayBeEqual(): void
    {
        $rule = new Password(minLength: 8, maxLength: 8);

        self::assertSame([], $rule->validate('Abcdef1!', 'password'));
    }

    #[Test]
    public function aMinimumBelowOneThrows(): void
    {
        $this->expectException(ValueError::class);

        new Password(minLength: 0);
    }

    #[Test]
    public function aMaximumBelowTheMinimumThrows(): void
    {
        $this->expectException(ValueError::class);

        new Password(minLength: 12, maxLength: 8);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Password())->validate(null, 'password'));
    }

    #[Test]
    public function nonStringsAreATypeMismatch(): void
    {
        $violations = (new Password())->validate(12345678, 'password');

        self::assertSame([Password::key(StringRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => 'int'], $violations[0]->params);
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        $weak = new class implements Stringable {
            public function __toString(): string
            {
                return 'abc';
            }
        };

        self::assertContains('password_too_short', self::codes((new Password())->validate($weak, 'password')));
    }

    #[Test]
    public function aThrowingToStringBecomesAViolationWithoutItsMessage(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('vault key s3cret unavailable');
            }
        };

        $violations = (new Password())->validate($broken, 'password');

        self::assertSame([Password::key(StringRule::EXTRACT_FAILED)], self::codes($violations));
        self::assertStringNotContainsString('s3cret', (string) json_encode($violations));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Password();

        self::assertCount(5, $rule->validate('', 'first'));
        self::assertSame([], $rule->validate('Abcdef1!', 'second'));
        self::assertSame(['password_no_digit'], self::codes($rule->validate('Abcdefg!', 'third')));
    }

    #[Test]
    public function itWorksAsAnAttribute(): void
    {
        $result = Validator::validate(new class {
            #[Password(minLength: 12, reqSymbol: false)]
            public ?string $password = 'Abcdef1!';
        });

        self::assertSame(['password_too_short'], $result->codes());
        self::assertSame(['min' => 12], $result->forPath('password')[0]->params);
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
