<?php
declare (strict_types = 1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:55
*/


namespace Foamycastle\Validator;

use ArrayObject;
use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Required implements Rule
{
    public const string KEY = 'required';
    function validate(mixed $value, string $path): array
    {
        if (is_null($value)) {
            return [
                new Violation(
                    "Must have a value",
                    $path,
                    self::KEY . "_null_value",
                    Violation::ActualExpected(null, "non-null value")
                )
            ];
        }
        elseif((is_array($value)||($value instanceof ArrayObject)) && count($value) === 0) {
            return [
                new Violation(
                    "Must have at least one element",
                    $path,
                    self::KEY . "_zero_count",
                )
            ];
        }
        elseif (is_string($value) && trim($value) === '') {
            return [
                new Violation(
                    "String is empty",
                    $path,
                    self::KEY . "_zero_length_non_whitespace",
                )
            ];
        }
        return [];
    }
}