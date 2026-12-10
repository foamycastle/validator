<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Valid;
use Foamycastle\Validator\Tests\Fixtures\Address;
use Foamycastle\Validator\Tests\Fixtures\Customer;
use Foamycastle\Validator\Tests\Fixtures\Node;
use Foamycastle\Validator\Tests\Fixtures\Order;
use Foamycastle\Validator\Tests\Fixtures\ParentWithPrivateRules;
use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

#[CoversClass(Validator::class)]
#[CoversClass(Valid::class)]
final class NestedValidationTest extends TestCase
{
    #[Test]
    public function aNestedObjectsViolationsArePrefixedWithItsProperty(): void
    {
        $result = Validator::validate(new Customer());

        self::assertSame(
            [['email', 'email_malformed'], ['address.zip', 'required_null'], ['address.city', 'min_length_toofew_chars']],
            self::pathsAndCodes($result),
        );
    }

    #[Test]
    public function pathsGrowWithEachLevel(): void
    {
        $result = Validator::validate(new Order());

        self::assertSame(
            ['customer.email', 'customer.address.zip', 'customer.address.city'],
            self::paths($result),
        );
    }

    #[Test]
    public function aValidNestedObjectAddsNothing(): void
    {
        $result = Validator::validate(new Customer('user@example.com', new Address('12345', 'Paris')));

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function aMissingRequiredNestedObjectIsReportedAndNotEntered(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Valid]
            public ?Address $address = null;
        });

        self::assertSame([['address', 'required_null']], self::pathsAndCodes($result));
    }

    #[Test]
    public function anUninitializedValidPropertyIsTreatedAsNull(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Valid]
            public Address $address;
        });

        self::assertSame([['address', 'required_null']], self::pathsAndCodes($result));
    }

    #[Test]
    public function aNullNestedObjectIsSkipped(): void
    {
        self::assertTrue(Validator::validate(new Customer('user@example.com', null))->isValid());
    }

    #[Test]
    public function anObjectWithoutValidIsNotEntered(): void
    {
        $result = Validator::validate(new class {
            public Address $address;

            public function __construct()
            {
                $this->address = new Address();
            }
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function aNonObjectInAValidPropertyIsIgnored(): void
    {
        $result = Validator::validate(new class {
            #[Valid]
            public mixed $address = 'not an object';
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function aPrivateValidPropertyIsEntered(): void
    {
        $result = Validator::validate(new class {
            #[Valid]
            private Address $hidden;

            public function __construct()
            {
                $this->hidden = new Address();
            }
        });

        self::assertSame(['hidden.zip', 'hidden.city'], self::paths($result));
    }

    #[Test]
    public function aNestedObjectsInheritedPrivateRulesAreValidated(): void
    {
        $result = Validator::validate(new class {
            #[Valid]
            public ParentWithPrivateRules $parent;

            public function __construct()
            {
                $this->parent = new ParentWithPrivateRules();
            }
        });

        self::assertContains('parent.parentSecret', self::paths($result));
        self::assertContains('parent.grandparentSecret', self::paths($result));
    }

    #[Test]
    public function anObjectThatPointsToItselfIsValidatedOnce(): void
    {
        $node = new Node();
        $node->next = $node;

        self::assertSame(['name'], self::paths(Validator::validate($node)));
    }

    #[Test]
    public function aCycleStopsWhenItReturnsToAnObjectInProgress(): void
    {
        $first = new Node();
        $second = new Node();
        $first->next = $second;
        $second->next = $first;

        self::assertSame(['name', 'next.name'], self::paths(Validator::validate($first)));
    }

    #[Test]
    public function aLongChainIsFollowedToTheEnd(): void
    {
        $head = new Node();
        $head->next = new Node();
        $head->next->next = new Node();

        self::assertSame(['name', 'next.name', 'next.next.name'], self::paths(Validator::validate($head)));
    }

    #[Test]
    public function aSharedObjectIsValidatedAtEveryPath(): void
    {
        $shared = new Address();

        $result = Validator::validate(new class ($shared) {
            #[Valid]
            public Address $billing;

            #[Valid]
            public Address $shipping;

            public function __construct(Address $address)
            {
                $this->billing = $address;
                $this->shipping = $address;
            }
        });

        self::assertSame(
            ['billing.zip', 'billing.city', 'shipping.zip', 'shipping.city'],
            self::paths($result),
        );
    }

    #[Test]
    public function validatingTheSameObjectTwiceGivesTheSameResult(): void
    {
        $order = new Order();

        self::assertEquals(Validator::validate($order), Validator::validate($order));
    }

    #[Test]
    public function validIsAPropertyOnlyNonRepeatableMarker(): void
    {
        $attribute = (new ReflectionClass(Valid::class))->getAttributes(\Attribute::class)[0]->newInstance();

        self::assertSame(\Attribute::TARGET_PROPERTY, $attribute->flags);
        self::assertFalse((new ReflectionClass(Valid::class))->implementsInterface(\Foamycastle\Validator\Rule::class));
        self::assertCount(1, (new ReflectionProperty(Customer::class, 'address'))->getAttributes(Valid::class));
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
