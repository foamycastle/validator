<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/10/26
 *  Time:   0:02
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\NumberRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Integer extends NumberRule
{
    public const string KEY = 'integer';
    public const string HAS_FRACTION = 'has_fraction';
    public const string OUT_OF_RANGE = 'out_of_range';
    public const string IS_FLOAT = 'is_float';


    protected function validateThis(int|float|null $value, string $path): array
    {
        if (is_int($value) || is_null($value)) return [];

        if(floor($value) !== $value) {
            return [
                self::violation(
                    "Value is a fraction",
                    $path,
                    self::HAS_FRACTION
                )
            ];
        }

        if($value >= (float)PHP_INT_MAX) {
            return [
                self::violation(
                    "Value is too large (positive)",
                    $path,
                    self::OUT_OF_RANGE
                )
            ];
        }

        if($value < (float)PHP_INT_MIN) {
            return [
                self::violation(
                    "Value is too large (negative)",
                    $path,
                    self::OUT_OF_RANGE
                )
            ];
        }
        return [
            self::violation(
                "Value is a float, not an integer",
                $path,
                self::IS_FLOAT
            )
        ];
    }
}