<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests;

use Foamycastle\Validator\Rule\JSON;
use Foamycastle\Validator\StringRule;
use Foamycastle\Validator\Validator;
use Foamycastle\Validator\Violation;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;

#[CoversClass(JSON::class)]
final class JSONTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function validJson(): iterable
    {
        yield 'settings object'          => ['{"theme":"dark","fontSize":14,"beta":false}'];
        yield 'webhook payload'          => ['{"event":"order.paid","data":{"id":"ord_123","items":[{"sku":"A1","qty":2}]}}'];
        yield 'array'                    => ['[1, 2, 3]'];
        yield 'empty object'             => ['{}'];
        yield 'empty array'              => ['[]'];
        yield 'surrounding whitespace'   => [" {\"a\": 1}\n"];
        yield 'pretty-printed'           => ["{\n    \"a\": [\n        1\n    ]\n}"];
        yield 'unicode text'             => ['{"name":"Zoë","city":"東京"}'];
        yield 'escaped unicode'          => ['{"name":"Zoë"}'];
        yield 'number'                   => ['42'];
        yield 'string'                   => ['"hello"'];
        yield 'true'                     => ['true'];
        yield 'the text null'            => ['null'];
        yield 'duplicate keys'           => ['{"a":1,"a":2}'];
    }

    #[Test]
    #[DataProvider('validJson')]
    public function validJsonPasses(string $value): void
    {
        self::assertSame([], (new JSON(512))->validate($value, 'field'));
    }

    /** @return iterable<string, array{string, string}> value, PHP's reason */
    public static function invalidJson(): iterable
    {
        yield 'trailing comma'          => ['{"a":1,}', 'Syntax error'];
        yield 'single quotes'           => ["{'a':1}", 'Syntax error'];
        yield 'unquoted key'            => ['{a:1}', 'Syntax error'];
        yield 'comment'                 => ['{"a":1 /* note */}', 'Syntax error'];
        yield 'unclosed object'         => ['{"a":1', 'Syntax error'];
        yield 'empty string'            => ['', 'Syntax error'];
        yield 'only whitespace'         => ['   ', 'Syntax error'];
        yield 'byte order mark'         => ["\xEF\xBB\xBF{\"a\":1}", 'Syntax error'];
        yield 'plain text'              => ['hello', 'Syntax error'];
        yield 'mismatched brackets'     => ['[1}', 'State mismatch (invalid or malformed JSON)'];
        yield 'line break in a string'  => ["{\"a\":\"line1\nline2\"}", 'Control character error, possibly incorrectly encoded'];
        yield 'invalid UTF-8'           => ["{\"a\":\"caf\xe9\"}", 'Malformed UTF-8 characters, possibly incorrectly encoded'];
        yield 'lone surrogate'          => ['"\ud800"', 'Single unpaired UTF-16 surrogate in unicode escape'];
    }

    #[Test]
    #[DataProvider('invalidJson')]
    public function invalidJsonFailsWithPhpsReason(string $value, string $reason): void
    {
        $violations = (new JSON(512))->validate($value, 'webhook.payload');

        self::assertSame(['json_invalid'], self::codes($violations));
        self::assertSame('webhook.payload', $violations[0]->path);
        self::assertSame($reason, $violations[0]->message);
        self::assertSame([], $violations[0]->params);
    }

    #[Test]
    public function maxDepthUsesPhpsCount(): void
    {
        // PHP's depth is one more than the levels of nesting: 1 allows plain values only.
        $one = new JSON(1);
        self::assertSame([], $one->validate('"x"', 'field'));
        self::assertSame([], $one->validate('42', 'field'));
        self::assertSame(['json_invalid'], self::codes($one->validate('{}', 'field')));
        self::assertSame(['json_invalid'], self::codes($one->validate('[]', 'field')));

        $two = new JSON(2);
        self::assertSame([], $two->validate('{"a":1}', 'field'));
        self::assertSame([], $two->validate('[1, 2]', 'field'));

        $violations = $two->validate('{"a":{"b":1}}', 'field');
        self::assertSame(['json_invalid'], self::codes($violations));
        self::assertSame('Maximum stack depth exceeded', $violations[0]->message);

        self::assertSame([], (new JSON(3))->validate('{"a":{"b":1}}', 'field'));
    }

    #[Test]
    public function deeplyNestedInputFailsQuickly(): void
    {
        $deep = str_repeat('[', 200_000) . str_repeat(']', 200_000);
        $unclosed = str_repeat('[', 2_000_000);

        foreach ([new JSON(512), new JSON(2147483646)] as $rule) {
            $start = microtime(true);

            self::assertSame(['json_invalid'], self::codes($rule->validate($deep, 'field')));
            self::assertSame(['json_invalid'], self::codes($rule->validate($unclosed, 'field')));
            self::assertLessThan(1.0, microtime(true) - $start);
        }
    }

    #[Test]
    public function theLargestDepthIsAccepted(): void
    {
        self::assertSame([], (new JSON(2147483646))->validate('{"a":[1,{"b":2}]}', 'field'));
    }

    /** @return iterable<string, array{int}> */
    public static function invalidDepths(): iterable
    {
        yield 'zero'            => [0];
        yield 'negative'        => [-1];
        yield 'above PHP limit' => [2147483647];
    }

    #[Test]
    #[DataProvider('invalidDepths')]
    public function anInvalidDepthThrows(int $depth): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid max depth.');

        new JSON($depth);
    }

    #[Test]
    public function theValueNeverAppearsInTheViolations(): void
    {
        $values = [
            '{"token":"secret-token-abc",}',
            "{\"token\":\"secret-token-abc\xff\"}",
            '{"token":{"inner":"secret-token-abc"}}',
        ];

        foreach ($values as $value) {
            $violations = (new JSON(2))->validate($value, 'field');

            self::assertNotSame([], $violations);
            self::assertStringNotContainsString('token-abc', (string) json_encode($violations, JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }

    #[Test]
    public function nullIsLeftToRequired(): void
    {
        self::assertSame([], (new JSON(512))->validate(null, 'field'));
    }

    /** @return iterable<string, array{mixed, string}> value, type name */
    public static function nonStrings(): iterable
    {
        yield 'int'         => [42, 'int'];
        yield 'bool'        => [true, 'bool'];
        yield 'PHP array'   => [['a' => 1], 'array'];
    }

    #[Test]
    #[DataProvider('nonStrings')]
    public function nonStringsAreATypeMismatch(mixed $value, string $type): void
    {
        $violations = (new JSON(512))->validate($value, 'field');

        self::assertSame([JSON::key(StringRule::INVALID_TYPE)], self::codes($violations));
        self::assertSame(['type' => $type], $violations[0]->params);
    }

    #[Test]
    public function aStringableIsCheckedByItsText(): void
    {
        $value = new class implements Stringable {
            public function __toString(): string
            {
                return '{"a":1}';
            }
        };

        self::assertSame([], (new JSON(512))->validate($value, 'field'));
    }

    #[Test]
    public function aThrowingToStringBecomesAViolationWithoutItsMessage(): void
    {
        $broken = new class implements Stringable {
            public function __toString(): string
            {
                throw new RuntimeException('session token abc123 expired');
            }
        };

        $violations = (new JSON(512))->validate($broken, 'field');

        self::assertSame([JSON::key(StringRule::EXTRACT_FAILED)], self::codes($violations));
        self::assertStringNotContainsString('abc123', (string) json_encode($violations));
    }

    #[Test]
    public function aRuleObjectCanBeReused(): void
    {
        $rule = new JSON(2);

        self::assertSame('Syntax error', $rule->validate('{"a":1,}', 'first')[0]->message);
        self::assertSame([], $rule->validate('{"a":1}', 'second'));
        self::assertSame('Maximum stack depth exceeded', $rule->validate('[[1]]', 'third')[0]->message);
        self::assertSame('Malformed UTF-8 characters, possibly incorrectly encoded', $rule->validate("\"\xff\"", 'fourth')[0]->message);
        self::assertSame([], $rule->validate('[1]', 'fifth'));
    }

    #[Test]
    public function itWorksAsARepeatableAttribute(): void
    {
        $result = Validator::validate(new class {
            #[JSON(512)]
            #[JSON(2)]
            public ?string $settings = '{"display":{"theme":"dark"}}';
        });

        self::assertSame(['json_invalid'], $result->codes());
        self::assertSame('settings', $result->violations[0]->path);
        self::assertSame('Maximum stack depth exceeded', $result->violations[0]->message);
    }

    /**
     * @param list<Violation> $violations
     * @return list<string>
     */
    private static function codes(array $violations): array
    {
        return array_map(static fn (Violation $violation): string => $violation->code, $violations);
    }
}
