<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Hexadecimal;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

/**
 * Integer-range cases are built from PHP_INT_SIZE, so they hold on both
 * 64-bit PHP (16 hex digits) and 32-bit PHP (8 hex digits).
 */
#[CoversClass(Hexadecimal::class)]
final class HexadecimalTest extends TestCase
{
    /** @return iterable<string, array{mixed}> */
    public static function validInBothModes(): iterable
    {
        yield 'lowercase hash'          => ['deadbeef'];
        yield 'uppercase hash'          => ['DEADBEEF'];
        yield 'long hash, no prefix'    => [str_repeat('ab', 32)];   // no length limit without 0x
        yield 'single digit'            => ['0'];
        yield '0x prefix'               => ['0xFF'];
        yield '0X prefix'               => ['0X1a'];
        yield '0x zero'                 => ['0x0'];
        yield '0x all zeros'            => ['0x000'];
        yield 'largest int'             => ['0x' . self::maxInt()];
        yield 'largest int, zero-padded' => ['0x0' . self::maxInt()];
        yield 'one, heavily zero-padded' => ['0x' . str_repeat('0', self::digits() + 1) . '1'];
        yield 'Stringable'              => [self::stringable('cafe')];
    }

    /** @return iterable<string, array{string}> */
    public static function notHex(): iterable
    {
        yield 'empty string'        => [''];
        yield 'letters past f'      => ['xyz'];
        yield 'bare prefix'         => ['0x'];
        yield 'prefix then non-hex' => ['0xZZ'];
        yield 'double prefix'       => ['0x0x1'];
        yield 'space'               => ['de ad'];
        yield 'trailing newline'    => ["ff\n"];
        yield 'leading space'       => [' ff'];
        yield 'negative sign'       => ['-ff'];
        yield 'NUL byte'            => ["ff\0"];
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonStrings(): iterable
    {
        yield 'int'          => [255];
        yield 'float'        => [1.5];
        yield 'true'         => [true];
        yield 'array'        => [['ff']];
        yield 'plain object' => [new \stdClass()];
    }

    /** @return iterable<string, array{bool}> */
    public static function modes(): iterable
    {
        yield 'default'  => [false];
        yield 'signed'   => [true];
    }

    #[Test]
    #[DataProvider('validInBothModes')]
    public function validValuesPassInDefaultMode(mixed $value): void
    {
        self::assertSame([], (new Hexadecimal())->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('validInBothModes')]
    public function validValuesPassInSignedMode(mixed $value): void
    {
        self::assertSame([], (new Hexadecimal(signed: true))->validate($value, 'field'));
    }

    #[Test]
    #[DataProvider('notHex')]
    public function nonHexStringsAreReported(string $value): void
    {
        $violations = (new Hexadecimal())->validate($value, 'device.id');

        self::assertCount(1, $violations);
        self::assertSame(Hexadecimal::key(Hexadecimal::KEY_NOT_HEX), $violations[0]->code);
        self::assertSame('device.id', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value): void
    {
        $violations = (new Hexadecimal())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Hexadecimal::key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['type' => get_debug_type($value)], $violations[0]->params);
    }

    #[Test]
    #[DataProvider('modes')]
    public function nullIsLeftToRequired(bool $signed): void
    {
        self::assertSame([], (new Hexadecimal($signed))->validate(null, 'field'));
    }

    /**
     * Without the signed flag, a 0x value must come back from hexdec()/intval()
     * as the same int, so anything above PHP_INT_MAX is too long.
     */
    #[Test]
    public function defaultModeRejectsValuesAbovePhpIntMax(): void
    {
        $digits = self::digits();

        foreach (['8' . str_repeat('0', $digits - 1), str_repeat('F', $digits)] as $hex) {
            $violations = (new Hexadecimal())->validate('0x' . $hex, 'field');

            self::assertCount(1, $violations, "0x$hex should be too long");
            self::assertSame(Hexadecimal::key(Hexadecimal::KEY_TOO_LONG), $violations[0]->code);
            self::assertSame(['length' => $digits], $violations[0]->params);
            self::assertIsNotInt(hexdec($hex), "0x$hex really does overflow a PHP int");
        }
    }

    /**
     * With the signed flag, every full-width pattern is a valid two's-complement int.
     */
    #[Test]
    public function signedModeAcceptsEveryFullWidthPattern(): void
    {
        $digits = self::digits();
        $rule = new Hexadecimal(signed: true);

        self::assertSame([], $rule->validate('0x8' . str_repeat('0', $digits - 1), 'field'));   // PHP_INT_MIN
        self::assertSame([], $rule->validate('0x' . str_repeat('F', $digits), 'field'));        // -1
    }

    #[Test]
    #[DataProvider('modes')]
    public function moreDigitsThanAnIntHoldsIsTooLongInBothModes(bool $signed): void
    {
        $tooWide = '0x1' . str_repeat('0', self::digits());

        $violations = (new Hexadecimal($signed))->validate($tooWide, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Hexadecimal::key(Hexadecimal::KEY_TOO_LONG), $violations[0]->code);
        self::assertSame(['length' => self::digits() + 1], $violations[0]->params);
    }

    #[Test]
    public function aThrowingToStringBecomesAViolation(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('SQLSTATE[42S02] table users_secret missing');
            }
        };

        $violations = (new Hexadecimal())->validate($broken, 'field');

        self::assertCount(1, $violations);
        self::assertSame(Hexadecimal::key(StringRule::EXTRACT_FAILED), $violations[0]->code);
        self::assertSame(['class' => 'Stringable@anonymous'], $violations[0]->params);
        self::assertStringNotContainsString('users_secret', (string) json_encode($violations[0]));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'not hex'      => ['xyz', 'hexadecimal_not_hex'];
        yield 'too long'     => ['0x1' . str_repeat('0', PHP_INT_SIZE * 2), 'hexadecimal_too_long'];
        yield 'invalid type' => [255, 'hexadecimal_invalid_type'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheHexadecimalPrefix(mixed $value, string $expectedCode): void
    {
        $violations = (new Hexadecimal())->validate($value, 'field');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function theSignedFlagCanBeSetFromAnAttribute(): void
    {
        $fixture = new class {
            #[Hexadecimal]
            public ?string $unsigned = null;

            #[Hexadecimal(signed: true)]
            public ?string $signed = null;
        };
        $allOnes = '0x' . str_repeat('F', self::digits());

        $unsigned = (new ReflectionProperty($fixture, 'unsigned'))->getAttributes(Hexadecimal::class)[0]->newInstance();
        $signed = (new ReflectionProperty($fixture, 'signed'))->getAttributes(Hexadecimal::class)[0]->newInstance();

        self::assertCount(1, $unsigned->validate($allOnes, 'unsigned'));
        self::assertSame([], $signed->validate($allOnes, 'signed'));
    }

    /** Hex digits in a PHP int: 16 on 64-bit, 8 on 32-bit. */
    private static function digits(): int
    {
        return PHP_INT_SIZE * 2;
    }

    /** PHP_INT_MAX in hex, e.g. 7FFFFFFFFFFFFFFF. */
    private static function maxInt(): string
    {
        return '7' . str_repeat('F', self::digits() - 1);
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
