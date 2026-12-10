<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Exception\InvalidCountableValue;
use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Valid;
use Foamycastle\Validator\Tests\Fixtures\CountedDto;
use Foamycastle\Validator\Tests\Fixtures\CountingRule;
use Foamycastle\Validator\Tests\Fixtures\Order;
use Foamycastle\Validator\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Validator::class)]
final class CachingTest extends TestCase
{
    protected function setUp(): void
    {
        Validator::clearCache();
        CountingRule::$constructed = 0;
    }

    protected function tearDown(): void
    {
        Validator::clearCache();
    }

    #[Test]
    public function rulesAreBuiltOncePerClassNotOncePerObject(): void
    {
        for ($i = 0; $i < 100; $i++) {
            Validator::validate(new CountedDto());
        }

        self::assertSame(2, CountingRule::$constructed);
    }

    #[Test]
    public function valuesAreReadFreshForEveryObject(): void
    {
        self::assertTrue(Validator::validate(new CountedDto('good', 'good'))->isValid());
        self::assertSame(['first'], self::paths(Validator::validate(new CountedDto('bad', 'good'))));
        self::assertSame(['second'], self::paths(Validator::validate(new CountedDto('good', 'bad'))));
    }

    #[Test]
    public function aChangedValueOnTheSameObjectIsSeen(): void
    {
        $dto = new CountedDto();
        self::assertTrue(Validator::validate($dto)->isValid());

        $dto->first = 'bad';
        self::assertSame(['first'], self::paths(Validator::validate($dto)));
    }

    #[Test]
    public function eachClassGetsItsOwnPlan(): void
    {
        Validator::validate(new CountedDto());

        $other = new class {
            #[CountingRule]
            public ?string $only = 'bad';
        };

        self::assertSame(['only'], self::paths(Validator::validate($other)));
        self::assertSame(3, CountingRule::$constructed);
    }

    #[Test]
    public function nestedClassesAreCachedToo(): void
    {
        $parent = new class {
            #[Valid]
            public array $items;

            public function __construct()
            {
                $this->items = [new CountedDto(), new CountedDto(), new CountedDto('bad')];
            }
        };

        self::assertSame(['items.2.first'], self::paths(Validator::validate($parent)));
        self::assertSame(2, CountingRule::$constructed);
    }

    #[Test]
    public function clearCacheForcesTheRulesToBeBuiltAgain(): void
    {
        Validator::validate(new CountedDto());
        Validator::validate(new CountedDto());
        self::assertSame(2, CountingRule::$constructed);

        Validator::clearCache();
        Validator::validate(new CountedDto());

        self::assertSame(4, CountingRule::$constructed);
    }

    #[Test]
    public function cachedResultsMatchUncachedResults(): void
    {
        $first = Validator::validate(new Order());
        $cached = Validator::validate(new Order());
        Validator::clearCache();
        $rebuilt = Validator::validate(new Order());

        self::assertEquals($first, $cached);
        self::assertEquals($first, $rebuilt);
    }

    #[Test]
    public function aBrokenAttributeThrowsEveryTimeAndIsNotCached(): void
    {
        $broken = new class {
            #[MinLength(0)]
            public ?string $name = 'x';
        };

        foreach ([1, 2] as $attempt) {
            try {
                Validator::validate($broken);
                self::fail("Attempt $attempt should have thrown");
            } catch (InvalidCountableValue) {
                self::addToAssertionCount(1);
            }
        }
    }

    /** @return list<string> */
    private static function paths(\Foamycastle\Validator\ValidationResult $result): array
    {
        return array_map(static fn ($violation): string => $violation->path, $result->violations);
    }
}
