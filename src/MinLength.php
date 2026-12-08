<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:51
*/


namespace Foamycastle\Validator;

use Attribute;
use Foamycastle\Validator\Exception\InvalidCountableValue;

/**
 * Checks that a string has at least N characters, or that an array or
 * Countable has at least N elements.
 *
 * null is skipped: reporting a missing value is Required's job, so an
 * optional field can still carry a minimum length.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class MinLength extends StringRule
{
    public const string KEY = 'min_length';
    public const string CODE_TOO_FEW_CHARS = self::KEY . '_chars';
    public const string CODE_TOO_FEW_ELEMENTS = self::KEY . '_elements';
    public const string CODE_INVALID_TYPE = self::KEY . '_invalid_type';

    public function __construct(public int $minLength)
    {
        if ($minLength < 1) {
            throw new InvalidCountableValue($minLength);
        }
    }

    public function validateThis(mixed $value, string $path): array
    {
        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $length = mb_strlen($value);
            if ($length < $this->minLength) {
                return [
                    new Violation(
                        "Must be at least $this->minLength characters.",
                        $path,
                        self::CODE_TOO_FEW_CHARS,
                        Violation::actualExpected($length, $this->minLength),
                    ),
                ];
            }
            return [];
        }

        if (is_countable($value)) {
            $count = count($value);
            if ($count < $this->minLength) {
                return [
                    new Violation(
                        "Must contain at least $this->minLength elements.",
                        $path,
                        self::CODE_TOO_FEW_ELEMENTS,
                        Violation::actualExpected($count, $this->minLength),
                    ),
                ];
            }
            return [];
        }

        return [
            new Violation(
                'Must be a string, an array, or a Countable object.',
                $path,
                self::CODE_INVALID_TYPE,
                Violation::actualExpected(get_debug_type($value), 'string|countable'),
            ),
        ];
    }
}
