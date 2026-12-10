<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Valid;
use Foamycastle\Validator\Tests\Fixtures\Address;
use Foamycastle\Validator\Tests\Fixtures\Customer;
use Foamycastle\Validator\Tests\Fixtures\Node;
use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Validator;
use Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Validator::class)]
final class ArrayValidationTest extends TestCase
{
    #[Test]
    public function eachObjectInTheArrayIsValidatedUnderItsIndex(): void
    {
        $result = self::validateArray([new Address('12345'), new Address()]);

        self::assertSame(
            [
                ['items.0.city', 'min_length_toofew_chars'],
                ['items.1.zip', 'required_null'],
                ['items.1.city', 'min_length_toofew_chars'],
            ],
            self::pathsAndCodes($result),
        );
    }

    #[Test]
    public function anArrayOfValidObjectsAddsNothing(): void
    {
        self::assertTrue(self::validateArray([new Address('1', 'Paris'), new Address('2', 'Rome')])->isValid());
    }

    #[Test]
    public function stringKeysAppearInThePath(): void
    {
        $result = self::validateArray(['home' => new Address(), 'work' => new Address('9', 'Rome')]);

        self::assertSame(['items.home.zip', 'items.home.city'], self::paths($result));
    }

    #[Test]
    public function arraysInsideArraysAreFollowed(): void
    {
        $result = self::validateArray([[new Address()], [new Address('1', 'Paris')]]);

        self::assertSame(['items.0.0.zip', 'items.0.0.city'], self::paths($result));
    }

    #[Test]
    public function objectsInTheArrayAreValidatedAllTheWayDown(): void
    {
        $result = self::validateArray([new Customer('bad')]);

        self::assertSame(
            ['items.0.email', 'items.0.address.zip', 'items.0.address.city'],
            self::paths($result),
        );
    }

    #[Test]
    public function elementsThatAreNotObjectsOrArraysAreIgnored(): void
    {
        self::assertTrue(self::validateArray(['text', null, 42, 1.5, true])->isValid());
    }

    #[Test]
    public function anEmptyArrayAddsNothing(): void
    {
        self::assertTrue(self::validateArray([])->isValid());
    }

    #[Test]
    public function requiredStillReportsAnEmptyArray(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Valid]
            public array $items = [];
        });

        self::assertSame([['items', 'required_empty_countable']], self::pathsAndCodes($result));
    }

    #[Test]
    public function theSameObjectTwiceIsValidatedAtBothIndexes(): void
    {
        $shared = new Address();

        $result = self::validateArray([$shared, $shared]);

        self::assertSame(['items.0.zip', 'items.0.city', 'items.1.zip', 'items.1.city'], self::paths($result));
    }

    #[Test]
    public function aCycleThroughAnArrayStops(): void
    {
        $node = new Node();
        $node->next = $node;

        $result = self::validateArray([$node]);

        self::assertSame(['items.0.name'], self::paths($result));
    }

    #[Test]
    public function anArrayWithoutValidIsNotEntered(): void
    {
        $result = Validator::validate(new class {
            public array $items;

            public function __construct()
            {
                $this->items = [new Address()];
            }
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function aGeneratorIsNotConsumed(): void
    {
        $generator = (static function (): Generator {
            yield new Address();
            yield new Address();
        })();

        $result = Validator::validate(new class ($generator) {
            public function __construct(
                #[Valid]
                public Generator $items,
            ) {
            }
        });

        self::assertTrue($result->isValid());
        self::assertSame(2, iterator_count($generator));
    }

    /** @param array<mixed> $items */
    private static function validateArray(array $items): ValidationResult
    {
        return Validator::validate(new class ($items) {
            /** @param array<mixed> $items */
            public function __construct(
                #[Valid]
                public array $items,
            ) {
            }
        });
    }

    /** @return list<string> */
    private static function paths(ValidationResult $result): array
    {
        return array_map(static fn ($violation): string => $violation->path, $result->violations);
    }

    /** @return list<array{string, string}> */
    private static function pathsAndCodes(ValidationResult $result): array
    {
        return array_map(static fn ($violation): array => [$violation->path, $violation->code], $result->violations);
    }
}
