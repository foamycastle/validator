<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Exception\InvalidCountableValue;
use Foamycastle\Validator\Exception\NoRulesGiven;
use Foamycastle\Validator\Rule;
use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Valid;
use Foamycastle\Validator\Rules;
use Foamycastle\Validator\Tests\Fixtures\Status;
use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use TypeError;

#[CoversClass(Rules::class)]
final class RulesTest extends TestCase
{
    private const string V4 = '550e8400-e29b-41d4-a716-446655440000';
    private const string V7 = '01890a5d-ac96-774b-bcce-b302099a8057';

    /**
     * Each fluent method, a value it rejects with its code, and a value it accepts.
     *
     * @return iterable<string, array{Rules, mixed, string, mixed}>
     */
    public static function methods(): iterable
    {
        yield 'required'      => [Rules::create()->required(), null, 'required_null', 'x'];
        yield 'email'         => [Rules::create()->email(), 'bad', 'email_malformed', 'a@b.co'];
        yield 'numeric'       => [Rules::create()->numeric(), 'abc', 'numeric_fail_numeric', 42];
        yield 'alphanumeric'  => [Rules::create()->alphanumeric(), 'a-b', 'alphanumeric_not_alnum', 'abc123'];
        yield 'hexadecimal'   => [Rules::create()->hexadecimal(), 'xyz', 'hexadecimal_not_hex', 'ff'];
        yield 'minlength'     => [Rules::create()->minlength(3), 'ab', 'min_length_toofew_chars', 'abc'];
        yield 'maxlength'     => [Rules::create()->maxlength(3), 'abcd', 'max_length_exceeded', 'abc'];
        yield 'uuid'          => [Rules::create()->uuid(version: 4), self::V7, 'uuid_version_mismatch', self::V4];
        yield 'ipv4'          => [Rules::create()->ipv4(allowPrivate: false), '10.0.0.1', 'ipv4_private', '8.8.8.8'];
        yield 'password'      => [Rules::create()->password(minLength: 10), 'Abcdef1!', 'password_too_short', 'Abcdefgh1!'];
        yield 'username'      => [Rules::create()->username(reserved: ['owner']), 'Owner', 'username_reserved_name', 'admin'];
        yield 'in'            => [Rules::create()->in(['draft', 'published']), 'deleted', 'in_not_allowed', 'draft'];
        yield 'range'         => [Rules::create()->range(1, 10), '11', 'range_above', '10'];
        yield 'integer'       => [Rules::create()->integer(), '4.5', 'integer_has_fraction', '4'];
        yield 'enum'          => [Rules::create()->enum(Status::class), 'deleted', 'enum_invalid_value', 'draft'];
        yield 'slug'          => [Rules::create()->slug(separator: '_'), 'my-post', 'slug_invalid_chars', 'my_post'];
        yield 'regex'         => [Rules::create()->regex('/^[a-z]+\z/'), 'Abc', 'regex_no_match', 'abc'];
        yield 'regex (not)'   => [Rules::create()->regex('/admin/i', match: false), 'Admin', 'regex_match', 'alice'];
        yield 'json'          => [Rules::create()->json(), '{"a":1,}', 'json_invalid', '{"a":1}'];
        yield 'json (default depth)' => [Rules::create()->json(), '{"a":{"b":1}}', 'json_invalid', '[1, 2]'];
        yield 'json (maxDepth)' => [Rules::create()->json(maxDepth: 3), '{"a":{"b":{"c":1}}}', 'json_invalid', '{"a":{"b":1}}'];
        yield 'shape'         => [Rules::create()->shape(['name' => new Required()]), ['age' => 30], 'required_null', ['name' => 'Ann', 'age' => 30]];
        yield 'shape (closed)' => [Rules::create()->shape(['name' => new Required()], allowExtraKeys: false), ['name' => 'Ann', 'age' => 30], 'shape_extra_keys', ['name' => 'Ann']];
        yield 'each'          => [Rules::create()->each(new Email()), ['bad'], 'email_malformed', ['a@b.co']];
        yield 'rule (custom)' => [Rules::create()->rule(new Required()), '', 'required_blank_string', 'x'];
    }

    #[Test]
    #[DataProvider('methods')]
    public function eachMethodAddsItsRule(Rules $rules, mixed $bad, string $code, mixed $good): void
    {
        self::assertSame([$code], $rules->check($bad, 'field')->codes());
        self::assertTrue($rules->check($good, 'field')->isValid());
    }

    #[Test]
    public function optionsArePassedToTheRules(): void
    {
        self::assertFalse(Rules::create()->email()->check('jöhn@example.com')->isValid());
        self::assertTrue(Rules::create()->email(allowUnicode: true)->check('jöhn@example.com')->isValid());

        $justOverMax = '0x8' . str_repeat('0', PHP_INT_SIZE * 2 - 1);
        self::assertFalse(Rules::create()->hexadecimal()->check($justOverMax)->isValid());
        self::assertTrue(Rules::create()->hexadecimal(signed: true)->check($justOverMax)->isValid());

        // 'né' is 2 characters in UTF-8 but 3 bytes, which ASCII counts one by one.
        self::assertFalse(Rules::create()->minlength(3)->check('né')->isValid());
        self::assertTrue(Rules::create()->minlength(3, 'ASCII')->check('né')->isValid());
    }

    #[Test]
    public function rulesRunInTheOrderTheyWereAdded(): void
    {
        $result = Rules::create()->required()->minlength(3)->check('', 'name');

        self::assertSame(['required_blank_string', 'min_length_toofew_chars'], $result->codes());
    }

    #[Test]
    public function passingRulesAddNothing(): void
    {
        $result = Rules::create()->required()->email()->minlength(3)->check('bad', 'email');

        self::assertSame(['email_malformed'], $result->codes());
    }

    #[Test]
    public function checkReturnsAResultWithThePath(): void
    {
        $result = Rules::create()->required()->check(null, 'user.email');

        self::assertInstanceOf(ValidationResult::class, $result);
        self::assertSame('user.email', $result->violations[0]->path);
    }

    #[Test]
    public function thePathDefaultsToEmpty(): void
    {
        self::assertSame('', Rules::create()->required()->check(null)->violations[0]->path);
    }

    #[Test]
    public function validateReturnsTheSameViolationsAsCheck(): void
    {
        $rules = Rules::create()->required()->email();

        self::assertEquals($rules->check('bad', 'email')->violations, $rules->validate('bad', 'email'));
    }

    #[Test]
    public function anEmptyChainPasses(): void
    {
        self::assertTrue(Rules::create()->check('anything')->isValid());
        self::assertTrue(Rules::create()->check(null)->isValid());
    }

    #[Test]
    public function eachMethodReturnsANewChainAndLeavesTheOriginalUnchanged(): void
    {
        $base = Rules::create()->required();
        $email = $base->email();
        $name = $base->minlength(3);

        self::assertNotSame($base, $email);
        self::assertTrue($base->check('bad')->isValid());
        self::assertSame(['email_malformed'], $email->check('bad')->codes());
        self::assertSame(['min_length_toofew_chars'], $name->check('ab')->codes());
        self::assertTrue($name->check('bad')->isValid());
    }

    #[Test]
    public function aChainCanBeReusedForManyValues(): void
    {
        $rules = Rules::create()->required()->email();

        self::assertSame(['email_malformed'], $rules->check('bad', 'first')->codes());
        self::assertTrue($rules->check('a@b.co', 'second')->isValid());
        self::assertSame('third', $rules->check(null, 'third')->violations[0]->path);
    }

    #[Test]
    public function aChainIsARule(): void
    {
        self::assertInstanceOf(Rule::class, Rules::create());
    }

    #[Test]
    public function eachAcceptsAChain(): void
    {
        $result = Rules::create()
            ->required()
            ->maxlength(2)
            ->each(Rules::create()->required()->email())
            ->check(['a@b.co', 'bad', null], 'emails');

        self::assertSame(
            [['emails', 'max_length_exceeded'], ['emails.1', 'email_malformed'], ['emails.2', 'required_null']],
            self::pathsAndCodes($result->violations),
        );
    }

    #[Test]
    public function eachAcceptsSingleRules(): void
    {
        $result = Rules::create()->each(new Required(), new Email())->check(['', 'bad'], 'emails');

        self::assertSame(
            [['emails.0', 'required_blank_string'], ['emails.0', 'email_blank'], ['emails.1', 'email_malformed']],
            self::pathsAndCodes($result->violations),
        );
    }

    #[Test]
    public function nestedEachReachesTheInnerElements(): void
    {
        $result = Rules::create()
            ->each(Rules::create()->each(Rules::create()->email()))
            ->check([['a@b.co', 'bad']], 'emails');

        self::assertSame([['emails.0.1', 'email_malformed']], self::pathsAndCodes($result->violations));
    }

    #[Test]
    public function aChainWorksInsideTheEachRuleDirectly(): void
    {
        $violations = (new Each(Rules::create()->required()->email()))->validate(['bad', null], 'emails');

        self::assertSame([['emails.0', 'email_malformed'], ['emails.1', 'required_null']], self::pathsAndCodes($violations));
    }

    #[Test]
    public function aChainCanBeAddedToAnotherChain(): void
    {
        $email = Rules::create()->required()->email();

        self::assertSame(['email_malformed', 'min_length_toofew_chars'], Rules::create()->rule($email)->minlength(8)->check('bad')->codes());
    }

    #[Test]
    public function eachWithNoRulesThrowsWhenTheChainIsBuilt(): void
    {
        $this->expectException(NoRulesGiven::class);

        Rules::create()->each();
    }

    #[Test]
    public function eachRejectsANonRule(): void
    {
        $this->expectException(TypeError::class);

        Rules::create()->each(new Valid());
    }

    #[Test]
    public function aBadRuleArgumentThrowsWhenTheChainIsBuilt(): void
    {
        $this->expectException(InvalidCountableValue::class);

        Rules::create()->minlength(0);
    }

    #[Test]
    public function aWrongFlagTypeIsATypeError(): void
    {
        $this->expectException(TypeError::class);

        Rules::create()->ipv4(allowPrivate: 'no');
    }

    #[Test]
    public function aMisspelledFlagIsAnError(): void
    {
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Unknown named parameter');

        Rules::create()->ipv4(alowPrivate: false);
    }

    #[Test]
    public function theConstructorIsPrivate(): void
    {
        self::assertTrue((new ReflectionMethod(Rules::class, '__construct'))->isPrivate());
    }

    /**
     * @param list<Violation> $violations
     * @return list<array{string, string}>
     */
    private static function pathsAndCodes(array $violations): array
    {
        return array_map(static fn (Violation $violation): array => [$violation->path, $violation->code], $violations);
    }
}
