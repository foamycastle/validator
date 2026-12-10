<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:55
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\AbstractRule;

/**
 * Checks that a value is present: not null, not a blank string, and not an
 * empty array or Countable. Falsy values such as 0, '0' and false count as
 * present.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Required extends AbstractRule
{
    public const string KEY = 'required';
    public const string CODE_NULL = 'null';
    public const string CODE_BLANK_STRING = 'blank_string';
    public const string CODE_EMPTY_COUNTABLE = 'empty_countable';

    public function validate(mixed $value, string $path): array
    {
        if ($value === null) {
            return [
                self::violation(
                    'Must have a value.',
                    $path,
                    self::CODE_NULL
                )
            ];
        }

        if (is_string($value) && trim($value) === '') {
            return [
                self::violation(
                    'Must not be blank.',
                    $path,
                    self::CODE_BLANK_STRING
                )
            ];
        }

        if (is_countable($value) && count($value) === 0) {
            return [
                self::violation(
                    'Must have at least one element.',
                    $path,
                    self::CODE_EMPTY_COUNTABLE
                )
            ];
        }

        return [];
    }
}
