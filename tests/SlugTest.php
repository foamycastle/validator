<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Slug;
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
use Throwable;
use ValueError;

#[CoversClass(Slug::class)]
final class SlugTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function validSlugs(): iterable
    {
        yield 'one word'              => ['post'];
        yield 'words and separators'  => ['my-first-post'];
        yield 'digits'                => ['2026'];
        yield 'letters and digits'    => ['top-10-tips'];
        yield 'one character'         => ['a'];
        yield 'longest (4096 bytes)'  => [str_repeat('a', 4096)];
    }

    #[Test]
    #[DataProvider('validSlugs')]
    public function validSlugsPass(string $slug): void
    {
        self::assertSame([], (new Slug())->validate($slug, 'slug'));
    }

    /** @return iterable<string, array{string, string}> slug, the one code it should get */
    public static function oneProblem(): iterable
    {
        yield 'empty'                     => ['', 'slug_too_short'];
        yield 'too long'                  => [str_repeat('a', 4097), 'slug_too_long'];
        yield 'accented letter'           => ['café', 'slug_invalid_encoding'];
        yield 'Cyrillic lookalike'        => ['pаypal', 'slug_invalid_encoding']; // the 'а' is Cyrillic
        yield 'invalid UTF-8'             => ["post\xff", 'slug_invalid_encoding'];
        yield 'uppercase'                 => ['My-Post', 'slug_invalid_chars'];
        yield 'all uppercase'             => ['ABC', 'slug_invalid_chars'];
        yield 'space'                     => ['my post', 'slug_invalid_chars'];
        yield 'underscore'                => ['my_post', 'slug_invalid_chars'];
        yield 'punctuation'               => ['my-post!', 'slug_invalid_chars'];
        yield 'only punctuation'          => ['!!!', 'slug_invalid_chars'];
        yield 'slash'                     => ['blog/post', 'slug_invalid_chars'];
        yield 'trailing newline'          => ["post\n", 'slug_invalid_chars'];
        yield 'newline inside'            => ["my\npost", 'slug_invalid_chars'];
        yield 'starts with a separator'   => ['-post', 'slug_invalid_start'];
        yield 'only a separator'          => ['-', 'slug_invalid_start'];
        yield 'ends with a separator'     => ['post-', 'slug_invalid_end'];
        yield 'two separators'            => ['my--post', 'slug_consecutive_separators'];
        yield 'three separators'          => ['my---post', 'slug_consecutive_separators'];
    }

    #[Test]
    #[DataProvider('oneProblem')]
    public function eachProblemIsReportedWithItsCode(string $slug, string $code): void
    {
        $violations = (new Slug())->validate($slug, 'post.slug');

        self::assertSame([$code], self::codes($violations));
        self::assertSame('post.slug', $violations[0]->path);
    }

    /** @return iterable<string, array{string, string}> slug with several problems, the code reported */
    public static function firstProblemWins(): iterable
    {
        yield 'encoding before characters'  => ['Café', 'slug_invalid_encoding'];
        yield 'length before characters'    => [str_repeat('A', 4097), 'slug_too_long'];
        yield 'start before end'            => ['-post-', 'slug_invalid_start'];
        yield 'start before characters'     => ['-My-Post', 'slug_invalid_start'];
        yield 'end before characters'       => ['My-Post-', 'slug_invalid_end'];
        yield 'characters before doubles'   => ['My--Post', 'slug_invalid_chars'];
    }

    #[Test]
    #[DataProvider('firstProblemWins')]
    public function onlyTheFirstProblemIsReported(string $slug, string $code): void
    {
        self::assertSame([$code], self::codes((new Slug())->validate($slug, 'slug')));
    }

    #[Test]
    public function lengthViolationsCarryOnlyTheLimit(): void
    {
        $rule = new Slug(minLength: 3, maxLength: 5);

        self::assertSame(['min_bytes' => 3], $rule->validate('ab', 'slug')[0]->params);
        self::assertSame(['min_bytes' => 3], $rule->validate('', 'slug')[0]->params);
        self::assertSame(['max_bytes' => 5], $rule->validate('abcdef', 'slug')[0]->params);
    }

    #[Test]
    public function customLengthLimitsAreUsed(): void
    {
        $rule = new Slug(minLength: 3, maxLength: 5);

        self::assertSame(['slug_too_short'], self::codes($rule->validate('ab', 'slug')));
        self::assertSame([], $rule->validate('abc', 'slug'));
        self::assertSame([], $rule->validate('abcde', 'slug'));
        self::assertSame(['slug_too_long'], self::codes($rule->validate('abcdef', 'slug')));
    }

    #[Test]
    public function theSlugNeverAppearsInTheViolations(): void
    {
        foreach (['My Secret Post', 'my--secret', 'séCret'] as $slug) {
            $violations = (new Slug())->validate($slug, 'slug');

            self::assertNotSame([], $violations);
            self::assertStringNotContainsStringIgnoringCase('secret', (string) json_encode($violations));
        }
    }

    /** @return iterable<string, array{string, string, string, string}> separator, valid, doubled, other separator */
    public static function customSeparators(): iterable
    {
        yield 'underscore'    => ['_', 'my_post', 'my__post', 'my-post'];
        yield 'dot'           => ['.', 'my.post', 'my..post', 'my-post'];
        yield 'tilde'         => ['~', 'my~post', 'my~~post', 'my-post'];
        yield 'closing ]'     => [']', 'my]post', 'my]]post', 'my-post'];
        yield 'caret'         => ['^', 'my^post', 'my^^post', 'my-post'];
        yield 'backslash'     => ['\\', 'my\\post', 'my\\\\post', 'my-post'];
        yield 'slash'         => ['/', 'my/post', 'my//post', 'my-post'];
    }

    #[Test]
    #[DataProvider('customSeparators')]
    public function aCustomSeparatorReplacesTheHyphen(string $separator, string $valid, string $doubled, string $hyphenated): void
    {
        $rule = new Slug(separator: $separator);

        self::assertSame([], $rule->validate($valid, 'slug'));
        self::assertSame(['slug_consecutive_separators'], self::codes($rule->validate($doubled, 'slug')));
        self::assertSame(['slug_invalid_start'], self::codes($rule->validate($separator . 'post', 'slug')));
        self::assertSame(['slug_invalid_end'], self::codes($rule->validate('post' . $separator, 'slug')));
        self::assertSame(['slug_invalid_chars'], self::codes($rule->validate($hyphenated, 'slug')));
    }

    #[Test]
    public function aDotSeparatorIsNotAWildcard(): void
    {
        // Unescaped, '.' would match any character in the doubled-separator check.
        $rule = new Slug(separator: '.');

        self::assertSame([], $rule->validate('my.post', 'slug'));
        self::assertSame([], $rule->validate('mypost', 'slug'));
    }

    /** @return iterable<string, array{array<string, mixed>, class-string<Throwable>}> */
    public static function impossibleSettings(): iterable
    {
        yield 'maximum above the cap'     => [['maxLength' => 4097], ValueError::class];
        yield 'minimum below 1'           => [['minLength' => 0], ValueError::class];
        yield 'negative minimum'          => [['minLength' => -5], ValueError::class];
        yield 'maximum below 1'           => [['minLength' => 1, 'maxLength' => 0], InvalidArgumentException::class];
        yield 'minimum above maximum'     => [['minLength' => 8, 'maxLength' => 4], InvalidArgumentException::class];
        yield 'empty separator'           => [['separator' => ''], ValueError::class];
        yield 'two-character separator'   => [['separator' => '--'], ValueError::class];
        yield 'letter as a separator'     => [['separator' => 'a'], ValueError::class];
        yield 'digit as a separator'      => [['separator' => '1'], ValueError::class];
        yield 'space as a separator'      => [['separator' => ' '], ValueError::class];
        yield 'newline as a separator'    => [["separator" => "\n"], ValueError::class];
        yield 'non-ASCII separator'       => [['separator' => '—'], InvalidArgumentException::class];
    }

    /**
     * @param array<string, mixed> $options
     * @param class-string<Throwable> $exception
     */
    #[Test]
    #[DataProvider('impossibleSettings')]
    public function impossibleSettingsThrow(array $options, string $exception): void
    {
        $this->expectException($exception);

        new Slug(...$options);
    }

    #[Test]
    public function theCapItselfIsAllowed(): void
    {
        self::assertSame([], (new Slug(minLength: 4096, maxLength: 4096))->validate(str_repeat('a', 4096), 'slug'));
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new Slug())->validate(null, 'slug'));
    }

    #[Test]
    public function nonStringsAreATypeMismatch(): void
    {
        $violations = (new Slug())->validate(42, 'slug');

        self::assertSame([Slug::key(StringRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => 'int'], $violations[0]->params);
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        $slug = new class implements Stringable {
            public function __toString(): string
            {
                return 'My-Post';
            }
        };

        self::assertSame(['slug_invalid_chars'], self::codes((new Slug())->validate($slug, 'slug')));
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

        $violations = (new Slug())->validate($broken, 'slug');

        self::assertSame([Slug::key(StringRule::EXTRACT_FAILED)], self::codes($violations));
        self::assertStringNotContainsString('abc123', (string) json_encode($violations));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new Slug();

        self::assertSame(['slug_invalid_chars'], self::codes($rule->validate('My-Post', 'first')));
        self::assertSame([], $rule->validate('my-post', 'second'));
        self::assertSame(['slug_invalid_end'], self::codes($rule->validate('my-post-', 'third')));
    }

    #[Test]
    public function itWorksAsARepeatableAttribute(): void
    {
        $result = Validator::validate(new class {
            #[Slug]
            #[Slug(maxLength: 5)]
            public ?string $slug = 'my-post';
        });

        self::assertSame(['slug_too_long'], $result->codes());
        self::assertSame(['max_bytes' => 5], $result->forPath('slug')[0]->params);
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
