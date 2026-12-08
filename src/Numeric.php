<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   22:14
*/


namespace Foamycastle\Validator;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Numeric extends StringRule
{
    public const string KEY = 'numeric';
    public const string KEY_FAIL_NUMERIC = '_fail_numeric';

    /**
     * @inheritDoc
     */
    public function validateThis(mixed $value, string $path): array
    {
        if (!is_numeric($value)) {
            $paramsArray=[];
            $type = get_debug_type($value);
            $paramsArray['type'] = $type;

            return [
                self::violation(
                    "Failed to validate numeric value",
                    $path,
                    self::KEY_FAIL_NUMERIC,
                    $paramsArray
                )
            ];
        }

        return [];
    }
}