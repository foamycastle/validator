<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Exception\InvalidCountableValue;
use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\Rule\IPv4;
use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Tests\Fixtures\ChildRedeclaringRules;
use Foamycastle\Validator\Tests\Fixtures\HasPrivateRule;
use Foamycastle\Validator\Tests\Fixtures\ParentWithPrivateRules;
use Foamycastle\Validator\Tests\Fixtures\ParentWithRules;
use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Validator::class)]
final class ValidatorTest extends TestCase
{
    #[Test]
    public function aValidObjectHasNoViolations(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Email]
            public ?string $email = 'user@example.com';

            #[MinLength(3)]
            public string $name = 'Ada';
        });

        self::assertInstanceOf(ValidationResult::class, $result);
        self::assertTrue($result->isValid());
        self::assertSame([], $result->violations);
    }

    #[Test]
    public function eachFailingPropertyIsReportedUnderItsOwnName(): void
    {
        $result = Validator::validate(new class {
            #[Email]
            public ?string $email = 'bad';

            #[MinLength(3)]
            public string $name = 'ab';

            #[Required]
            public ?string $city = null;
        });

        self::assertFalse($result->isValid());
        self::assertSame(['email_malformed', 'min_length_toofew_chars', 'required_null'], $result->codes());
        self::assertSame(['email', 'name', 'city'], self::paths($result));
    }

    #[Test]
    public function everyRuleOnAPropertyRunsInOrder(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[MinLength(3)]
            public ?string $name = '';
        });

        self::assertSame(['required_blank_string', 'min_length_toofew_chars'], $result->codes());
        self::assertCount(2, $result->forPath('name'));
    }

    #[Test]
    public function passingRulesAddNothing(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            #[Email]
            public ?string $email = 'bad';
        });

        self::assertSame(['email_malformed'], $result->codes());
    }

    #[Test]
    public function privateAndProtectedPropertiesAreValidated(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            private ?string $secret = null;

            #[Required]
            protected ?string $internal = null;
        });

        self::assertSame(['secret', 'internal'], self::paths($result));
    }

    #[Test]
    public function anUninitializedPropertyIsTreatedAsNull(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            public string $name;

            #[Email]
            public string $email;
        });

        self::assertSame(['required_null'], $result->codes());
        self::assertSame(['name'], self::paths($result));
    }

    #[Test]
    public function staticPropertiesAreSkipped(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            public static ?string $shared = null;
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function propertiesWithoutRulesAreIgnored(): void
    {
        $result = Validator::validate(new class {
            public ?string $notes = null;
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function attributesThatAreNotRulesAreNeverInstantiated(): void
    {
        // The attribute class doesn't exist: instantiating it would throw.
        $result = Validator::validate(new class {
            #[\Foamycastle\Validator\Tests\NoSuchAttribute]
            #[Required]
            public ?string $name = 'Ada';
        });

        self::assertTrue($result->isValid());
    }

    #[Test]
    public function repeatedAttributesAreEachApplied(): void
    {
        $fixture = new class {
            #[IPv4(allowPrivate: false)]
            #[IPv4(allowLoopback: false)]
            public ?string $ip = null;
        };

        $fixture->ip = '10.0.0.1';
        self::assertSame(['ipv4_private'], Validator::validate($fixture)->codes());

        $fixture->ip = '127.0.0.1';
        self::assertSame(['ipv4_loopback'], Validator::validate($fixture)->codes());
    }

    #[Test]
    public function constructorPromotedPropertiesAreValidated(): void
    {
        $result = Validator::validate(new class ('bad') {
            public function __construct(
                #[Email]
                public ?string $email,
            ) {
            }
        });

        self::assertSame(['email_malformed'], $result->codes());
        self::assertSame(['email'], self::paths($result));
    }

    #[Test]
    public function inheritedProtectedPropertiesAreValidated(): void
    {
        $result = Validator::validate(new class extends ParentWithRules {
        });

        self::assertSame(['required_null'], $result->codes());
        self::assertSame(['inheritedProtected'], self::paths($result));
    }

    #[Test]
    public function aParentsPrivatePropertiesAreValidated(): void
    {
        $paths = self::paths(Validator::validate(new ParentWithPrivateRules()));

        self::assertContains('parentSecret', $paths);
    }

    #[Test]
    public function aGrandparentsPrivatePropertiesAreValidated(): void
    {
        $fromParent = self::paths(Validator::validate(new ParentWithPrivateRules()));
        $fromChild = self::paths(Validator::validate(new ChildRedeclaringRules()));

        self::assertContains('grandparentSecret', $fromParent);
        self::assertContains('grandparentSecret', $fromChild);
        self::assertContains('parentSecret', $fromChild);
    }

    #[Test]
    public function anAncestorsPrivateStaticPropertiesAreSkipped(): void
    {
        $paths = self::paths(Validator::validate(new ChildRedeclaringRules()));

        self::assertNotContains('grandparentStatic', $paths);
    }

    #[Test]
    public function eachInheritedPropertyIsValidatedOnce(): void
    {
        $counts = array_count_values(self::paths(Validator::validate(new ChildRedeclaringRules())));

        self::assertSame(1, $counts['parentSecret']);
        self::assertSame(1, $counts['grandparentSecret']);
    }

    #[Test]
    public function samePrivateNamesInParentAndChildAreBothValidated(): void
    {
        // The parent's 'p' and the child's 'c' are separate properties, both too short.
        $result = Validator::validate(new ChildRedeclaringRules());

        $shadowed = $result->forPath('shadowed');
        self::assertCount(2, $shadowed);
        self::assertSame(['min_length_toofew_chars', 'min_length_toofew_chars'], array_map(
            static fn ($violation): string => $violation->code,
            $shadowed,
        ));
    }

    #[Test]
    public function aRedeclaredPropertyLosesTheParentsRule(): void
    {
        self::assertContains('redeclared', self::paths(Validator::validate(new ParentWithPrivateRules())));
        self::assertNotContains('redeclared', self::paths(Validator::validate(new ChildRedeclaringRules())));
    }

    #[Test]
    public function aTraitsPrivatePropertiesAreValidated(): void
    {
        $result = Validator::validate(new class {
            use HasPrivateRule;
        });

        self::assertSame(['required_null'], $result->codes());
        self::assertSame(['fromTrait'], self::paths($result));
    }

    #[Test]
    public function pathsNeverContainTheClassName(): void
    {
        $result = Validator::validate(new class {
            #[Required]
            public ?string $name = null;
        });

        foreach (self::paths($result) as $path) {
            self::assertStringNotContainsString('@anonymous', $path);
            self::assertStringNotContainsString("\0", $path);
            self::assertStringNotContainsString(__FILE__, $path);
        }
    }

    #[Test]
    public function aBrokenRuleDeclarationThrowsInsteadOfBecomingAViolation(): void
    {
        $this->expectException(InvalidCountableValue::class);

        Validator::validate(new class {
            #[MinLength(0)]
            public ?string $name = 'Ada';
        });
    }

    /** @return list<string> */
    private static function paths(ValidationResult $result): array
    {
        return array_map(static fn ($violation): string => $violation->path, $result->violations);
    }
}
