<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Violation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ValidationResult::class)]
final class ValidationResultTest extends TestCase
{
    #[Test]
    public function anEmptyResultIsValid(): void
    {
        $result = new ValidationResult();

        self::assertTrue($result->isValid());
        self::assertSame([], $result->violations);
        self::assertSame([], $result->codes());
        self::assertSame([], $result->forPath('email'));
    }

    #[Test]
    public function aResultWithViolationsIsNotValid(): void
    {
        self::assertFalse(self::sampleResult()->isValid());
    }

    #[Test]
    public function codesAreListedInOrder(): void
    {
        self::assertSame(
            ['email_malformed', 'min_length_toofew_chars', 'required_blank_string'],
            self::sampleResult()->codes(),
        );
    }

    #[Test]
    public function forPathReturnsOnlyThatPathsViolationsAsAList(): void
    {
        $email = self::sampleResult()->forPath('email');

        self::assertCount(2, $email);
        self::assertSame([0, 1], array_keys($email));
        self::assertSame('email_malformed', $email[0]->code);
        self::assertSame('required_blank_string', $email[1]->code);
    }

    #[Test]
    public function forPathMatchesTheWholePathExactly(): void
    {
        $result = new ValidationResult([
            new Violation('m', 'address.zip', 'required_null'),
            new Violation('m', 'address', 'required_null'),
        ]);

        self::assertCount(1, $result->forPath('address'));
        self::assertCount(1, $result->forPath('address.zip'));
        self::assertSame([], $result->forPath('zip'));
        self::assertSame([], $result->forPath('Address'));
    }

    #[Test]
    public function forPathWithNoMatchesIsEmpty(): void
    {
        self::assertSame([], self::sampleResult()->forPath('city'));
    }

    private static function sampleResult(): ValidationResult
    {
        return new ValidationResult([
            new Violation('Invalid email address', 'email', 'email_malformed'),
            new Violation('Too short', 'name', 'min_length_toofew_chars'),
            new Violation('Must not be blank', 'email', 'required_blank_string'),
        ]);
    }
}
