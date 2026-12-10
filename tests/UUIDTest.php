<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Exception\InvalidUUIDVariant;
use Foamycastle\Validator\Exception\InvalidUUIDVersion;
use Foamycastle\Validator\Rule\UUID;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

#[CoversClass(UUID::class)]
final class UUIDTest extends TestCase
{
    private const string V4 = '550e8400-e29b-41d4-a716-446655440000';
    private const string V7 = '01890a5d-ac96-774b-bcce-b302099a8057';
    private const string NIL = '00000000-0000-0000-0000-000000000000';
    private const string MAX = 'ffffffff-ffff-ffff-ffff-ffffffffffff';

    // ---------------------------------------------------------------- format

    /** @return iterable<string, array{mixed}> */
    public static function wellFormed(): iterable
    {
        yield 'v4 hyphenated'   => [self::V4];
        yield 'v4 no hyphens'   => [str_replace('-', '', self::V4)];
        yield 'v7'              => [self::V7];
        yield 'uppercase'       => [strtoupper(self::V4)];
        yield 'nil UUID'        => [self::NIL];
        yield 'max UUID'        => [self::MAX];
        yield 'Stringable'      => [self::stringable(self::V4)];
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCharacters(): iterable
    {
        yield 'letter past f'    => ['550e8400-e29b-41d4-a716-44665544000g'];
        yield 'accented letter'  => ['550e8400-é29b-41d4-a716-446655440000'];
        yield 'invalid UTF-8'    => ["550e8400-e29b-41d4-a716-44665544000\xff"];
        yield 'braces'           => ['{' . self::V4 . '}'];
        yield 'urn prefix'       => ['urn:uuid:' . self::V4];
        yield 'trailing newline' => [self::V4 . "\n"];
        yield 'inner space'      => ['550e8400 e29b-41d4-a716-446655440000'];
    }

    /** @return iterable<string, array{string}> */
    public static function badSegmentation(): iterable
    {
        yield 'empty string'      => [''];
        yield 'one hyphen only'   => ['550e8400-e29b41d4a716446655440000'];
        yield 'mixed hyphens'     => ['550e8400e29b-41d4-a716-446655440000'];
        yield 'misplaced hyphens' => ['550e840-0e29b-41d4-a716-446655440000'];
        yield 'too short'         => [substr(self::V4, 0, -1)];
        yield 'too long'          => [self::V4 . '0'];
        yield 'double hyphen'     => ['550e8400--e29b-41d4-a716-446655440000'];
    }

    /** @return iterable<string, array{mixed, string}> value, expected type */
    public static function nonStrings(): iterable
    {
        yield 'int'          => [42, 'int'];
        yield 'float'        => [1.5, 'float'];
        yield 'true'         => [true, 'bool'];
        yield 'array'        => [[self::V4], 'array'];
        yield 'plain object' => [new \stdClass(), 'stdClass'];
    }

    #[Test]
    #[DataProvider('wellFormed')]
    public function wellFormedUuidsPass(mixed $value): void
    {
        self::assertSame([], (new UUID())->validate($value, 'id'));
    }

    #[Test]
    #[DataProvider('invalidCharacters')]
    public function nonHexCharactersAreReportedAsInvalidChars(string $value): void
    {
        $violations = (new UUID())->validate($value, 'order.id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(UUID::INVALID_CHARS), $violations[0]->code);
        self::assertSame('order.id', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('badSegmentation')]
    public function validCharactersInTheWrongLayoutAreReportedAsSegmentation(string $value): void
    {
        $violations = (new UUID())->validate($value, 'order.id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(UUID::SEGMENTATION), $violations[0]->code);
        self::assertSame('order.id', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new UUID())->validate($value, 'id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['type' => $type], $violations[0]->params);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new UUID(4, UUID::VARIANT_RFC))->validate(null, 'id'));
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

        $violations = (new UUID())->validate($broken, 'id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(StringRule::EXTRACT_FAILED), $violations[0]->code);
        self::assertSame(['class' => 'Stringable@anonymous'], $violations[0]->params);
        self::assertStringNotContainsString('users_secret', (string) json_encode($violations[0]));
    }

    // --------------------------------------------------------------- version

    /** @return iterable<string, array{int|string, string, int}> version arg, matching UUID, its version */
    public static function versions(): iterable
    {
        yield 'int 4'          => [4, self::V4, 4];
        yield 'string 4'       => ['4', self::V4, 4];
        yield 'int 7'          => [7, self::V7, 7];
        yield 'string 0, nil'  => ['0', self::NIL, 0];
        yield 'int 0, nil'     => [0, self::NIL, 0];
        yield 'string f, max'  => ['f', self::MAX, 15];
        yield 'string F, max'  => ['F', self::MAX, 15];
        yield 'int 15, max'    => [15, self::MAX, 15];
    }

    #[Test]
    #[DataProvider('versions')]
    public function aMatchingVersionPasses(int|string $version, string $uuid, int $versionNumber): void
    {
        self::assertSame([], (new UUID($version))->validate($uuid, 'id'), "version $versionNumber should match");
    }

    #[Test]
    #[DataProvider('versions')]
    public function aDifferentVersionIsReportedWithBothNumbers(int|string $version, string $uuid, int $expected): void
    {
        $other = $expected === 4 ? self::V7 : self::V4;
        $otherVersion = $expected === 4 ? 7 : 4;

        $violations = (new UUID($version))->validate($other, 'id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(UUID::VERSION_MISMATCH), $violations[0]->code);
        self::assertSame(['expected' => $expected, 'actual' => $otherVersion], $violations[0]->params);
    }

    /** @return iterable<string, array{int|string}> */
    public static function invalidVersions(): iterable
    {
        yield 'letter past f'  => ['g'];
        yield 'z'              => ['z'];
        yield 'hyphen'         => ['-'];
        yield 'space'          => [' '];
        yield 'empty string'   => [''];
        yield 'two characters' => ['44'];
        yield 'int 16'         => [16];
        yield 'negative int'   => [-1];
    }

    #[Test]
    #[DataProvider('invalidVersions')]
    public function anInvalidVersionIsRejectedAtConstruction(int|string $version): void
    {
        $this->expectException(InvalidUUIDVersion::class);

        new UUID($version);
    }

    // --------------------------------------------------------------- variant

    /**
     * The variant is read from the first hex digit of the 4th group.
     *
     * @return iterable<string, array{string, int}> that digit, the variant it means
     */
    public static function variantDigits(): iterable
    {
        foreach (str_split('01234567') as $digit) {
            yield "digit $digit is NCS" => [$digit, UUID::VARIANT_NCS];
        }
        foreach (str_split('89ab') as $digit) {
            yield "digit $digit is RFC" => [$digit, UUID::VARIANT_RFC];
        }
        foreach (str_split('cd') as $digit) {
            yield "digit $digit is Microsoft" => [$digit, UUID::VARIANT_MICROSOFT];
        }
        foreach (str_split('ef') as $digit) {
            yield "digit $digit is reserved" => [$digit, UUID::VARIANT_RESERVED];
        }
    }

    #[Test]
    #[DataProvider('variantDigits')]
    public function eachVariantDigitIsClassifiedCorrectly(string $digit, int $variant): void
    {
        $uuid = self::withVariantDigit($digit);

        if ($variant !== UUID::VARIANT_RESERVED) {
            self::assertSame([], (new UUID(variant: $variant))->validate($uuid, 'id'));
        }

        // Ask for a variant it is not, and check the report names the real one.
        $other = $variant === UUID::VARIANT_RFC ? UUID::VARIANT_NCS : UUID::VARIANT_RFC;
        $violations = (new UUID(variant: $other))->validate($uuid, 'id');

        self::assertCount(1, $violations);
        self::assertSame(UUID::key(UUID::VARIANT_MISMATCH), $violations[0]->code);
        self::assertSame(['expected' => $other, 'actual' => $variant], $violations[0]->params);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidVariants(): iterable
    {
        yield 'reserved cannot be requested' => [UUID::VARIANT_RESERVED];
        yield 'out of range'                 => [9];
        yield 'negative'                     => [-1];
    }

    #[Test]
    #[DataProvider('invalidVariants')]
    public function anInvalidVariantIsRejectedAtConstruction(int $variant): void
    {
        $this->expectException(InvalidUUIDVariant::class);

        new UUID(variant: $variant);
    }

    // -------------------------------------------------------------- combined

    #[Test]
    public function versionAndVariantCanBeRequiredTogether(): void
    {
        $rule = new UUID(4, UUID::VARIANT_RFC);

        self::assertSame([], $rule->validate(self::V4, 'id'));
        self::assertSame(UUID::key(UUID::VERSION_MISMATCH), $rule->validate(self::V7, 'id')[0]->code);
        self::assertSame(UUID::key(UUID::VARIANT_MISMATCH), $rule->validate(self::withVariantDigit('c'), 'id')[0]->code);
    }

    #[Test]
    public function versionAndVariantCanBeSetFromAnAttribute(): void
    {
        $fixture = new class {
            #[UUID(version: 4, variant: UUID::VARIANT_RFC)]
            public ?string $id = null;
        };

        $rule = (new ReflectionProperty($fixture, 'id'))->getAttributes(UUID::class)[0]->newInstance();

        self::assertInstanceOf(UUID::class, $rule);
        self::assertSame([], $rule->validate(self::V4, 'id'));
        self::assertSame(UUID::key(UUID::VERSION_MISMATCH), $rule->validate(self::V7, 'id')[0]->code);
    }

    // ----------------------------------------------------------------- codes

    /** @return iterable<string, array{UUID, mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'invalid chars'    => [new UUID(), 'zzzzzzzz-zzzz-zzzz-zzzz-zzzzzzzzzzzz', 'uuid_invalid_chars'];
        yield 'segmentation'     => [new UUID(), '550e8400-e29b-41d4-a716', 'uuid_segmentation'];
        yield 'invalid type'     => [new UUID(), 42, 'uuid_invalid_type'];
        yield 'version mismatch' => [new UUID(4), self::V7, 'uuid_version_mismatch'];
        yield 'variant mismatch' => [new UUID(variant: UUID::VARIANT_RFC), self::withVariantDigit('c'), 'uuid_variant_mismatch'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheUuidPrefix(UUID $rule, mixed $value, string $expectedCode): void
    {
        $violations = $rule->validate($value, 'id');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    // --------------------------------------------------------------- helpers

    /** A v4 UUID whose 4th group starts with the given hex digit. */
    private static function withVariantDigit(string $digit): string
    {
        return '550e8400-e29b-41d4-' . $digit . '716-446655440000';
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
