<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Username;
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

#[CoversClass(Username::class)]
final class UsernameTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function validUsernames(): iterable
    {
        yield 'letters'                 => ['john'];
        yield 'mixed case'              => ['JohnDoe'];
        yield 'digits after a letter'   => ['john2'];
        yield 'each separator'          => ['j.doe-x_y'];
        yield 'shortest (3)'            => ['abc'];
        yield 'longest (16)'            => [str_repeat('a', 16)];
        yield 'reserved word as a part' => ['admin_2'];
        yield 'reserved word inside'    => ['rapid_fire'];
    }

    #[Test]
    #[DataProvider('validUsernames')]
    public function validUsernamesPass(string $username): void
    {
        self::assertSame([], (new Username())->validate($username, 'username'));
    }

    /** @return iterable<string, array{string, string}> username, the one code it should get */
    public static function oneProblem(): iterable
    {
        yield 'too short'                 => ['jo', 'username_too_short'];
        yield 'too long'                  => [str_repeat('a', 17), 'username_too_long'];
        yield 'space'                     => ['john doe', 'username_invalid_chars'];
        yield 'accented letter'           => ['jöhn', 'username_invalid_chars'];
        yield 'Cyrillic lookalike'        => ['pаypal', 'username_invalid_chars']; // the 'а' is Cyrillic
        yield 'symbol not in separators'  => ['john@doe', 'username_invalid_chars'];
        yield 'trailing newline'          => ["john\n", 'username_invalid_chars'];
        yield 'starts with a digit'       => ['1john', 'username_invalid_start'];
        yield 'starts with a separator'   => ['_john', 'username_invalid_start'];
        yield 'ends with a separator'     => ['john_', 'username_invalid_end'];
        yield 'two separators'            => ['john__doe', 'username_consecutive_separators'];
        yield 'mixed separators'          => ['john.-doe', 'username_consecutive_separators'];
        yield 'separators after a digit'  => ['jo1__doe', 'username_consecutive_separators'];
        yield 'three separators'          => ['john___doe', 'username_consecutive_separators'];
        yield 'reserved'                  => ['admin', 'username_reserved_name'];
        yield 'reserved, any case'        => ['ROOT', 'username_reserved_name'];
        yield 'reserved, mixed case'      => ['Www', 'username_reserved_name'];
    }

    #[Test]
    #[DataProvider('oneProblem')]
    public function eachProblemIsReportedWithItsCode(string $username, string $code): void
    {
        $violations = (new Username())->validate($username, 'user.username');

        self::assertSame([$code], self::codes($violations));
        self::assertSame('user.username', $violations[0]->path);
    }

    #[Test]
    public function everyProblemIsReportedAtOnce(): void
    {
        self::assertSame(
            ['username_too_short', 'username_invalid_start', 'username_invalid_end'],
            self::codes((new Username())->validate('1_', 'username')),
        );
    }

    #[Test]
    public function lengthViolationsCarryOnlyTheLimit(): void
    {
        self::assertSame(['min' => 3], (new Username())->validate('jo', 'username')[0]->params);
        self::assertSame(['max' => 16], (new Username())->validate(str_repeat('a', 17), 'username')[0]->params);
    }

    #[Test]
    public function theUsernameNeverAppearsInTheViolations(): void
    {
        $violations = (new Username())->validate('bad name!', 'username');

        self::assertNotSame([], $violations);
        self::assertStringNotContainsString('bad name', (string) json_encode($violations));
    }

    #[Test]
    public function invalidUtf8IsJustInvalidCharacters(): void
    {
        self::assertSame(['username_invalid_chars'], self::codes((new Username())->validate("john\xff", 'username')));
    }

    #[Test]
    public function customLengthLimitsAreUsed(): void
    {
        $rule = new Username(minLength: 5, maxLength: 8);

        self::assertSame(['username_too_short'], self::codes($rule->validate('john', 'username')));
        self::assertSame([], $rule->validate('johnny', 'username'));
        self::assertSame(['username_too_long'], self::codes($rule->validate('johnathan', 'username')));
    }

    #[Test]
    public function onlyTheChosenSeparatorsAreAllowed(): void
    {
        $rule = new Username(separators: '_');

        self::assertSame([], $rule->validate('john_doe', 'username'));
        self::assertSame(['username_invalid_chars'], self::codes($rule->validate('john.doe', 'username')));
        self::assertSame(['username_invalid_chars'], self::codes($rule->validate('john-doe', 'username')));
    }

    #[Test]
    public function aHyphenSeparatorDoesNotCreateACharacterRange(): void
    {
        // Unescaped, '-_' inside [...] would mean every character from '-' to '_', including '@' and '['.
        $rule = new Username(separators: '-_');

        self::assertSame([], $rule->validate('john-doe', 'username'));
        self::assertSame(['username_invalid_chars'], self::codes($rule->validate('john@doe', 'username')));
        self::assertSame(['username_invalid_chars'], self::codes($rule->validate('john[doe', 'username')));
    }

    #[Test]
    public function noSeparatorsMeansLettersAndDigitsOnly(): void
    {
        $rule = new Username(separators: '');

        self::assertSame([], $rule->validate('john2', 'username'));
        self::assertSame(['username_invalid_chars'], self::codes($rule->validate('john_doe', 'username')));
    }

    #[Test]
    public function theStartRuleCanBeTurnedOff(): void
    {
        self::assertSame([], (new Username(startWithAlpha: false))->validate('1john', 'username'));
    }

    #[Test]
    public function aCustomReservedListReplacesTheDefaultAndIgnoresCase(): void
    {
        $rule = new Username(reserved: ['Owner']);

        self::assertSame(['username_reserved_name'], self::codes($rule->validate('owner', 'username')));
        self::assertSame(['username_reserved_name'], self::codes($rule->validate('OWNER', 'username')));
        self::assertSame([], $rule->validate('admin', 'username'));
    }

    #[Test]
    public function anEmptyReservedListReservesNothing(): void
    {
        self::assertSame([], (new Username(reserved: []))->validate('admin', 'username'));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function impossibleSettings(): iterable
    {
        yield 'minimum below 1'              => [['minLength' => 0]];
        yield 'maximum below minimum'        => [['minLength' => 8, 'maxLength' => 4]];
        yield 'letter as a separator'        => [['separators' => 'a']];
        yield 'digit as a separator'         => [['separators' => '1']];
        yield 'space as a separator'         => [['separators' => ' ']];
        yield 'non-ASCII separator'          => [['separators' => '—']];
        yield 'separators with a newline'    => [['separators' => "_\n"]];
    }

    /** @param array<string, mixed> $options */
    #[Test]
    #[DataProvider('impossibleSettings')]
    public function impossibleSettingsThrow(array $options): void
    {
        $this->expectException(ValueError::class);

        new Username(...$options);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Username())->validate(null, 'username'));
    }

    #[Test]
    public function nonStringsAreATypeMismatch(): void
    {
        $violations = (new Username())->validate(42, 'username');

        self::assertSame([Username::key(StringRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => 'int'], $violations[0]->params);
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        $name = new class implements Stringable {
            public function __toString(): string
            {
                return 'admin';
            }
        };

        self::assertSame(['username_reserved_name'], self::codes((new Username())->validate($name, 'username')));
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

        $violations = (new Username())->validate($broken, 'username');

        self::assertSame([Username::key(StringRule::EXTRACT_FAILED)], self::codes($violations));
        self::assertStringNotContainsString('abc123', (string) json_encode($violations));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Username();

        self::assertSame(['username_reserved_name'], self::codes($rule->validate('admin', 'first')));
        self::assertSame([], $rule->validate('john', 'second'));
        self::assertSame(['username_invalid_end'], self::codes($rule->validate('john_', 'third')));
    }

    #[Test]
    public function itWorksAsARepeatableAttribute(): void
    {
        $result = Validator::validate(new class {
            #[Username]
            #[Username(minLength: 6)]
            public ?string $username = 'john';
        });

        self::assertSame(['username_too_short'], $result->codes());
        self::assertSame(['min' => 6], $result->forPath('username')[0]->params);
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
