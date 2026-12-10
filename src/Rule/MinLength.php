<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:51
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\AbstractRule;
use Foamycastle\Validator\Exception\InvalidCountableValue;
use Foamycastle\Validator\Violation;

/**
 * Checks that a string has at least N characters, or that an array or
 * Countable has at least N elements.
 *
 * null is skipped: reporting a missing value is Required's job, so an
 * optional field can still carry a minimum length.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class MinLength extends AbstractRule
{
    public const string KEY = 'min_length';
    public const string TOO_FEW_CHARS = 'toofew_chars';
    public const string INVALID_TYPE = 'invalid_type';
    public const string TOO_FEW_ELEMENTS = 'toofew_elements';

    public function __construct(public int $minLength, public string $encoding='UTF-8')
    {
        if ($minLength < 1) {
            throw new InvalidCountableValue($minLength);
        }
    }

    public function validate(mixed $value, string $path): array
    {
        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $length = mb_strlen($value,$this->encoding);
            if ($length < $this->minLength) {
                return [
                    self::violation(
                        "Must be at least $this->minLength characters.",
                        $path,
                        self::TOO_FEW_CHARS,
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
                    self::violation(
                        "Must contain at least $this->minLength elements.",
                        $path,
                        self::TOO_FEW_ELEMENTS,
                        Violation::actualExpected($count, $this->minLength),
                    ),
                ];
            }
            return [];
        }

        return [
            self::violation(
                'Must be a string, an array, or a Countable object.',
                $path,
                self::INVALID_TYPE,
                Violation::actualExpected(get_debug_type($value), 'string|countable'),
            ),
        ];
    }
}
