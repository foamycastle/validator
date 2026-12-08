<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Violation::class)]
final class ViolationTest extends TestCase
{
    #[Test]
    public function itHoldsWhatItWasGiven(): void
    {
        $violation = new Violation('Too short', 'user.name', 'min_length_chars', ['expected' => 3]);

        self::assertSame('Too short', $violation->message);
        self::assertSame('user.name', $violation->path);
        self::assertSame('min_length_chars', $violation->code);
        self::assertSame(['expected' => 3], $violation->params);
    }

    #[Test]
    public function codeAndParamsAreOptional(): void
    {
        $violation = new Violation('Too short', 'user.name');

        self::assertSame('', $violation->code);
        self::assertSame([], $violation->params);
    }

    #[Test]
    public function castingToStringGivesTheMessage(): void
    {
        self::assertSame('Too short', (string) new Violation('Too short', 'user.name'));
    }

    #[Test]
    public function actualExpectedKeepsMeasurementsAsGiven(): void
    {
        self::assertSame(['actual' => 2, 'expected' => 3], Violation::actualExpected(2, 3));
        self::assertSame(['actual' => 'int', 'expected' => 'string|countable'], Violation::actualExpected('int', 'string|countable'));
    }

    #[Test]
    public function itEncodesToJson(): void
    {
        $violation = new Violation('Too short', 'user.name', 'min_length_chars', ['actual' => 2, 'expected' => 3]);

        self::assertSame(
            '{"message":"Too short","path":"user.name","code":"min_length_chars","params":{"actual":2,"expected":3}}',
            json_encode($violation),
        );
    }
}
