<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Exception\NoRulesGiven;
use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Valid;
use Foamycastle\Validator\Rules;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Stringable;
use TypeError;

#[CoversClass(Each::class)]
#[CoversClass(NoRulesGiven::class)]
final class EachTest extends TestCase
{
    #[Test]
    public function validElementsPass(): void
    {
        self::assertSame([], (new Each(new Email()))->validate(['a@b.co', 'user@example.com'], 'emails'));
    }

    #[Test]
    public function aBadElementIsReportedUnderItsIndexWithTheInnerRulesCode(): void
    {
        $violations = (new Each(new Email()))->validate(['a@b.co', 'bad'], 'emails');

        self::assertSame([['emails.1', 'email_malformed']], self::pathsAndCodes($violations));
    }

    #[Test]
    public function everyRuleRunsOnEveryElementGroupedByElement(): void
    {
        $violations = (new Each(new Required(), new Email()))->validate(['a@b.co', '', 'bad'], 'emails');

        self::assertSame(
            [
                ['emails.1', 'required_blank_string'],
                ['emails.1', 'email_blank'],
                ['emails.2', 'email_malformed'],
            ],
            self::pathsAndCodes($violations),
        );
    }

    #[Test]
    public function nullElementsAreLeftToEachRule(): void
    {
        self::assertSame(
            [['emails.0', 'required_null']],
            self::pathsAndCodes((new Each(new Required(), new Email()))->validate([null], 'emails')),
        );
        self::assertSame([], (new Each(new Email()))->validate([null], 'emails'));
    }

    #[Test]
    public function stringKeysAppearInThePath(): void
    {
        $violations = (new Each(new Email()))->validate(['home' => 'bad', 'work' => 'a@b.co'], 'emails');

        self::assertSame([['emails.home', 'email_malformed']], self::pathsAndCodes($violations));
    }

    #[Test]
    public function withoutAPathTheKeyAloneIsThePath(): void
    {
        $each = new Each(new Email());

        self::assertSame([['1', 'email_malformed']], self::pathsAndCodes($each->validate(['a@b.co', 'bad'], '')));
        self::assertSame([['home', 'email_malformed']], self::pathsAndCodes($each->validate(['home' => 'bad'], '')));
        self::assertSame(
            [['0.1', 'email_malformed']],
            self::pathsAndCodes((new Each(new Each(new Email())))->validate([['a@b.co', 'bad']], '')),
        );
    }

    #[Test]
    public function aChainCheckedWithoutAPathGivesTheKeyAlone(): void
    {
        $result = Rules::create()->each(new Email())->check(['a@b.co', 'bad']);

        self::assertSame([['1', 'email_malformed']], self::pathsAndCodes($result->violations));
    }

    #[Test]
    public function innerArraysAreGivenToTheRulesWhole(): void
    {
        $violations = (new Each(new MinLength(2)))->validate([[1], [1, 2]], 'groups');

        self::assertSame([['groups.0', 'min_length_toofew_elements']], self::pathsAndCodes($violations));
    }

    #[Test]
    public function nestedEachReachesTheInnerElements(): void
    {
        $violations = (new Each(new Each(new Email())))->validate([['a@b.co', 'bad'], ['bad']], 'emails');

        self::assertSame(
            [['emails.0.1', 'email_malformed'], ['emails.1.0', 'email_malformed']],
            self::pathsAndCodes($violations),
        );
    }

    #[Test]
    public function stringableElementsAreGivenToTheRules(): void
    {
        $bad = new class implements Stringable {
            public function __toString(): string
            {
                return 'bad';
            }
        };

        $violations = (new Each(new Email()))->validate([$bad], 'emails');

        self::assertSame([['emails.0', 'email_malformed']], self::pathsAndCodes($violations));
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Each(new Required()))->validate(null, 'emails'));
    }

    #[Test]
    public function anEmptyArrayPasses(): void
    {
        self::assertSame([], (new Each(new Required()))->validate([], 'emails'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonArrays(): iterable
    {
        yield 'string'      => ['a@b.co'];
        yield 'int'         => [42];
        yield 'object'      => [new \stdClass()];
        yield 'ArrayObject' => [new \ArrayObject(['bad'])];
    }

    #[Test]
    #[DataProvider('nonArrays')]
    public function nonArraysAreATypeMismatch(mixed $value): void
    {
        $violations = (new Each(new Email()))->validate($value, 'emails');

        self::assertCount(1, $violations);
        self::assertSame(Each::key(Each::INVALID_TYPE), $violations[0]->code);
        self::assertSame('emails', $violations[0]->path);
        self::assertSame(['type' => get_debug_type($value)], $violations[0]->params);
    }

    #[Test]
    public function aGeneratorIsRejectedWithoutBeingConsumed(): void
    {
        $generator = (static function (): Generator {
            yield 'bad';
        })();

        $violations = (new Each(new Email()))->validate($generator, 'emails');

        self::assertSame([['emails', 'each_invalid_type']], self::pathsAndCodes($violations));
        self::assertSame(1, iterator_count($generator));
    }

    #[Test]
    public function theTypeCodeCarriesTheEachPrefix(): void
    {
        self::assertSame('each_invalid_type', (new Each(new Email()))->validate('x', 'emails')[0]->code);
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Each(new Email());

        self::assertCount(1, $rule->validate(['bad'], 'first'));
        self::assertSame([], $rule->validate(['a@b.co'], 'second'));
        self::assertSame([['third.0', 'email_malformed']], self::pathsAndCodes($rule->validate(['bad'], 'third')));
    }

    #[Test]
    public function noRulesThrows(): void
    {
        $this->expectException(NoRulesGiven::class);

        new Each();
    }

    #[Test]
    public function aNonRuleArgumentThrows(): void
    {
        $this->expectException(TypeError::class);

        new Each(new Valid());
    }

    #[Test]
    public function itWorksThroughTheValidator(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Each(new Required(), new Email())]
            public array $emails = ['a@b.co', 'bad', null];
        });

        self::assertSame(['email_malformed', 'required_null'], $result->codes());
        self::assertSame('email_malformed', $result->forPath('emails.1')[0]->code);
        self::assertSame('required_null', $result->forPath('emails.2')[0]->code);
    }

    #[Test]
    public function aValidArrayIsValidThroughTheValidator(): void
    {
        $result = Validator::validate(new class {
            #[Each(new Email())]
            public array $emails = ['a@b.co', 'user@example.com'];
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function itCanBeRepeatedOnOneProperty(): void
    {
        $fixture = new class {
            #[Each(new Email())]
            #[Each(new MinLength(8))]
            public array $emails = ['a@b.co'];
        };

        self::assertCount(2, (new ReflectionProperty($fixture, 'emails'))->getAttributes(Each::class));
        self::assertSame(['min_length_toofew_chars'], Validator::validate($fixture)->codes());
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
