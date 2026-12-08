<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:51
*/


namespace Foamycastle\Validator;

use ArrayObject;
use Attribute;
use Foamycastle\Validator\Exception\InvalidCountableValue;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE) ]
final readonly class MinLength implements Rule
{
    public const KEY ='min_length';
    public function __construct(public int $minLength)
    {
        if($minLength < 1) {
            throw new InvalidCountableValue($minLength);
        }
    }

    function validate(mixed $value, string $path): array
    {
        if ($value === null) {
            return [
                new Violation(
                    "The value is a null value and is not countable",
                    $path,
                    'min_length_null',
                    Violation::ActualExpected("null", "[countable]")
                )
            ];
        }
        elseif (is_countable($value) && count($value) < $this->minLength) {
            return [
                new Violation(
                    "Counted too few elements",
                    $path,
                    'min_length_element',
                    Violation::ActualExpected(count($value), $this->minLength)
                )
            ];
        }
        elseif (is_string($value)) {
            if (mb_strlen($value) < $this->minLength) {
                return [
                    new Violation(
                        "The string must be at least $this->minLength characters.",
                        $path,
                        'min_length_chars',
                        Violation::ActualExpected($value, $this->minLength)
                    )
                ];
            }
        }
        elseif (is_int($value) || is_float($value)) {
            if (strlen((string)$value) < $this->minLength) {
                return [
                    new Violation(
                        "The value must be at least $this->minLength characters in length.",
                        $path,
                        'min_length_chars',
                        Violation::ActualExpected($value, $this->minLength)
                    )
                ];
            }
        }
        else{
            return [
                new Violation(
                    "The value passed must be countable somehow",
                    $path,
                    'min_length_invalid_countable',
                    Violation::ActualExpected($value, "[countable]")
                )
            ];
        }
        return [];
    }
}