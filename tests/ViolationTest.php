<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use ArrayObject;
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
        $violation = new Violation('Too short', 'user.name', 'min_length', ['expected' => '3']);

        self::assertSame('Too short', $violation->message);
        self::assertSame('user.name', $violation->path);
        self::assertSame('min_length', $violation->code);
        self::assertSame(['expected' => '3'], $violation->params);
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
    public function actualExpectedDescribesScalarsByType(): void
    {
        self::assertSame(
            ['actual' => 'string', 'expected' => '3'],
            Violation::ActualExpected('ab', 3),
        );
    }

    #[Test]
    public function actualExpectedDescribesObjectsByClass(): void
    {
        self::assertSame(
            ['actual' => ArrayObject::class, 'expected' => '[countable]'],
            Violation::ActualExpected(new ArrayObject(), '[countable]'),
        );
    }
}
