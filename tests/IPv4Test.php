<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\IPv4;
use Foamycastle\Validator\StringRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use Stringable;

#[CoversClass(IPv4::class)]
final class IPv4Test extends TestCase
{
    /** Every constructor flag, by name. */
    private const array FLAGS = [
        'allowLinkLocal',
        'allowLoopback',
        'allowPrivate',
        'allowPublic',
        'allowBroadcast',
        'allowReserved',
        'allowNat',
        'allowDocumentation',
        'allowMulticast',
        'allowBenchMarking',
    ];

    /**
     * Each address with the one flag that should reject it and the code it should get.
     * Covers the first and last address of every range, plus the public addresses
     * just outside each edge.
     *
     * @return iterable<string, array{string, string, string}> address, flag, code suffix
     */
    public static function addresses(): iterable
    {
        yield 'private 10/8 start'        => ['10.0.0.0', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'private 10/8 end'          => ['10.255.255.255', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'private 172.16/12 start'   => ['172.16.0.0', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'private 172.16/12 end'     => ['172.31.255.255', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'private 192.168/16 start'  => ['192.168.0.0', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'private 192.168/16 end'    => ['192.168.255.255', 'allowPrivate', IPv4::KEY_PRIVATE];
        yield 'NAT start'                 => ['100.64.0.0', 'allowNat', IPv4::KEY_NAT];
        yield 'NAT end'                   => ['100.127.255.255', 'allowNat', IPv4::KEY_NAT];
        yield 'loopback start'            => ['127.0.0.0', 'allowLoopback', IPv4::KEY_LOOPBACK];
        yield 'loopback usual'            => ['127.0.0.1', 'allowLoopback', IPv4::KEY_LOOPBACK];
        yield 'loopback end'              => ['127.255.255.255', 'allowLoopback', IPv4::KEY_LOOPBACK];
        yield 'link-local start'          => ['169.254.0.0', 'allowLinkLocal', IPv4::KEY_LINKLOCAL];
        yield 'link-local end'            => ['169.254.255.255', 'allowLinkLocal', IPv4::KEY_LINKLOCAL];
        yield 'TEST-NET-1'                => ['192.0.2.1', 'allowDocumentation', IPv4::KEY_DOCUMENTATION];
        yield 'TEST-NET-2'                => ['198.51.100.1', 'allowDocumentation', IPv4::KEY_DOCUMENTATION];
        yield 'TEST-NET-3'                => ['203.0.113.255', 'allowDocumentation', IPv4::KEY_DOCUMENTATION];
        yield 'benchmarking start'        => ['198.18.0.0', 'allowBenchMarking', IPv4::KEY_BENCHMARKING];
        yield 'benchmarking end'          => ['198.19.255.255', 'allowBenchMarking', IPv4::KEY_BENCHMARKING];
        yield 'multicast start'           => ['224.0.0.0', 'allowMulticast', IPv4::KEY_MULTICAST];
        yield 'multicast end'             => ['239.255.255.255', 'allowMulticast', IPv4::KEY_MULTICAST];
        yield 'this network start'        => ['0.0.0.0', 'allowReserved', IPv4::KEY_RESERVED];
        yield 'this network end'          => ['0.255.255.255', 'allowReserved', IPv4::KEY_RESERVED];
        yield 'future use start'          => ['240.0.0.0', 'allowReserved', IPv4::KEY_RESERVED];
        yield 'future use end'            => ['255.255.255.254', 'allowReserved', IPv4::KEY_RESERVED];
        yield 'limited broadcast'         => ['255.255.255.255', 'allowBroadcast', IPv4::KEY_BROADCAST];
        yield 'public DNS'                => ['8.8.8.8', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before 10/8'        => ['9.255.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after 10/8'         => ['11.0.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before NAT'         => ['100.63.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after NAT'          => ['100.128.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before loopback'    => ['126.255.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after loopback'     => ['128.0.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before 172.16/12'   => ['172.15.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after 172.16/12'    => ['172.32.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after link-local'   => ['169.255.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before benchmarking' => ['198.17.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public after benchmarking' => ['198.20.0.0', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'public before multicast'   => ['223.255.255.255', 'allowPublic', IPv4::KEY_PUBLIC];
        // Not in the range table yet, so these count as public for now.
        yield 'IETF protocol assignments' => ['192.0.0.1', 'allowPublic', IPv4::KEY_PUBLIC];
        yield 'deprecated 6to4 relay'     => ['192.88.99.1', 'allowPublic', IPv4::KEY_PUBLIC];
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformed(): iterable
    {
        yield 'empty string'         => [''];
        yield 'letters'              => ['abc'];
        yield 'octet over 255'       => ['256.1.1.1'];
        yield 'three octets'         => ['1.2.3'];
        yield 'five octets'          => ['1.2.3.4.5'];
        yield 'empty octet'          => ['1..3.4'];
        yield 'leading zero'         => ['01.2.3.4'];
        yield 'leading zero at end'  => ['1.2.3.04'];
        yield 'shorthand'            => ['127.1'];
        yield 'hex octet'            => ['0x7f.0.0.1'];
        yield 'plus sign'            => ['+1.2.3.4'];
        yield 'leading space'        => [' 1.2.3.4'];
        yield 'trailing space'       => ['1.2.3.4 '];
        yield 'trailing newline'     => ["1.2.3.4\n"];
        yield 'NUL byte then junk'   => ["1.2.3.4\0junk"];
        yield 'CIDR suffix'          => ['1.2.3.4/24'];
        yield 'port'                 => ['1.2.3.4:80'];
        yield 'fullwidth digit'      => ['１.2.3.4'];
        yield 'IPv6 loopback'        => ['::1'];
        yield 'IPv4-mapped IPv6'     => ['::ffff:1.2.3.4'];
        yield 'Stringable of junk'   => [self::stringable('not an ip')];
    }

    /** @return iterable<string, array{mixed}> */
    public static function nonStrings(): iterable
    {
        yield 'int'          => [167772161];
        yield 'float'        => [1.5];
        yield 'true'         => [true];
        yield 'array'        => [['10.0.0.1']];
        yield 'plain object' => [new \stdClass()];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function everyAddressPassesWithTheDefaults(string $address, string $flag, string $code): void
    {
        self::assertSame([], (new IPv4())->validate($address, 'ip'));
    }

    #[Test]
    #[DataProvider('addresses')]
    public function turningOffItsFlagReportsItsRange(string $address, string $flag, string $code): void
    {
        $violations = (new IPv4(...[$flag => false]))->validate($address, 'server.ip');

        self::assertCount(1, $violations);
        self::assertSame(IPv4::key($code), $violations[0]->code);
        self::assertSame('server.ip', $violations[0]->path);
    }

    #[Test]
    #[DataProvider('addresses')]
    public function turningOffEveryOtherFlagStillPasses(string $address, string $flag, string $code): void
    {
        $others = array_values(array_diff(self::FLAGS, [$flag]));
        $rule = new IPv4(...array_fill_keys($others, false));

        self::assertSame([], $rule->validate($address, 'ip'));
    }

    #[Test]
    public function onlyPrivateAddressesFailWhenPrivateIsOff(): void
    {
        $rule = new IPv4(allowPrivate: false);

        self::assertCount(1, $rule->validate('192.168.1.1', 'ip'));
        self::assertSame([], $rule->validate('8.8.8.8', 'ip'));
        self::assertSame([], $rule->validate('127.0.0.1', 'ip'));
    }

    #[Test]
    public function aPublicOnlyRuleRejectsEveryNonPublicRange(): void
    {
        $nonPublic = array_values(array_diff(self::FLAGS, ['allowPublic']));
        $rule = new IPv4(...array_fill_keys($nonPublic, false));

        self::assertSame([], $rule->validate('8.8.8.8', 'ip'));
        foreach (['10.0.0.1', '100.64.0.1', '127.0.0.1', '169.254.1.1', '192.0.2.1', '198.18.0.1', '224.0.0.1', '0.0.0.0', '240.0.0.1', '255.255.255.255'] as $address) {
            self::assertCount(1, $rule->validate($address, 'ip'), $address);
        }
    }

    #[Test]
    #[DataProvider('malformed')]
    public function malformedAddressesAreReported(mixed $value): void
    {
        $violations = (new IPv4())->validate($value, 'ip');

        self::assertCount(1, $violations);
        self::assertSame(IPv4::key(IPv4::KEY_INVALID_FORMAT), $violations[0]->code);
    }

    #[Test]
    public function theFormatIsCheckedBeforeTheRanges(): void
    {
        $violations = (new IPv4(allowPublic: false))->validate('256.1.1.1', 'ip');

        self::assertCount(1, $violations);
        self::assertSame(IPv4::key(IPv4::KEY_INVALID_FORMAT), $violations[0]->code);
    }

    #[Test]
    public function theAddressIsNotEchoedInTheViolation(): void
    {
        $violations = (new IPv4(allowPrivate: false))->validate('10.123.45.67', 'ip');

        self::assertCount(1, $violations);
        self::assertSame([], $violations[0]->params);
        self::assertStringNotContainsString('10.123.45.67', (string) json_encode($violations[0]));
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value): void
    {
        $violations = (new IPv4())->validate($value, 'ip');

        self::assertCount(1, $violations);
        self::assertSame(IPv4::key(StringRule::INVALID_TYPE), $violations[0]->code);
        self::assertSame(['type' => get_debug_type($value)], $violations[0]->params);
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new IPv4(allowPublic: false))->validate(null, 'ip'));
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        self::assertSame([], (new IPv4())->validate(self::stringable('8.8.8.8'), 'ip'));
        self::assertCount(1, (new IPv4(allowPrivate: false))->validate(self::stringable('10.0.0.1'), 'ip'));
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

        $violations = (new IPv4())->validate($broken, 'ip');

        self::assertCount(1, $violations);
        self::assertSame(IPv4::key(StringRule::EXTRACT_FAILED), $violations[0]->code);
        self::assertSame(['class' => 'Stringable@anonymous'], $violations[0]->params);
        self::assertStringNotContainsString('users_secret', (string) json_encode($violations[0]));
    }

    /** @return iterable<string, array{array<string, bool>, mixed, string}> */
    public static function exactCodes(): iterable
    {
        yield 'invalid format' => [[], '1.2.3', 'ipv4_invalid_format'];
        yield 'invalid type'   => [[], 42, 'ipv4_invalid_type'];
        yield 'private'        => [['allowPrivate' => false], '10.0.0.1', 'ipv4_private'];
        yield 'NAT'            => [['allowNat' => false], '100.64.0.1', 'ipv4_nat'];
        yield 'loopback'       => [['allowLoopback' => false], '127.0.0.1', 'ipv4_loopback'];
        yield 'link-local'     => [['allowLinkLocal' => false], '169.254.1.1', 'ipv4_link_local'];
        yield 'documentation'  => [['allowDocumentation' => false], '192.0.2.1', 'ipv4_documentation'];
        yield 'benchmarking'   => [['allowBenchMarking' => false], '198.18.0.1', 'ipv4_benchmarking'];
        yield 'multicast'      => [['allowMulticast' => false], '224.0.0.1', 'ipv4_multicast'];
        yield 'reserved'       => [['allowReserved' => false], '240.0.0.1', 'ipv4_reserved'];
        yield 'broadcast'      => [['allowBroadcast' => false], '255.255.255.255', 'ipv4_broadcast'];
        yield 'public'         => [['allowPublic' => false], '8.8.8.8', 'ipv4_public'];
    }

    /**
     * Pins the literal codes, so a change to a constant or to key() can't
     * silently change what callers receive.
     *
     * @param array<string, bool> $flags
     */
    #[Test]
    #[DataProvider('exactCodes')]
    public function codesCarryTheIpv4Prefix(array $flags, mixed $value, string $expectedCode): void
    {
        $violations = (new IPv4(...$flags))->validate($value, 'ip');

        self::assertCount(1, $violations);
        self::assertSame($expectedCode, $violations[0]->code);
    }

    #[Test]
    public function flagsCanBeSetFromRepeatedPropertyAttributes(): void
    {
        $fixture = new class {
            #[IPv4(allowPrivate: false)]
            #[IPv4(allowLoopback: false)]
            public ?string $ip = null;
        };

        $rules = array_map(
            static fn ($attribute) => $attribute->newInstance(),
            (new ReflectionProperty($fixture, 'ip'))->getAttributes(IPv4::class),
        );

        self::assertCount(2, $rules);
        self::assertCount(1, $rules[0]->validate('10.0.0.1', 'ip'));
        self::assertSame([], $rules[0]->validate('127.0.0.1', 'ip'));
        self::assertSame([], $rules[1]->validate('10.0.0.1', 'ip'));
        self::assertCount(1, $rules[1]->validate('127.0.0.1', 'ip'));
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
