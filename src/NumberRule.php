<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   22:40
*/


namespace Foamycastle\Validator;

use Foamycastle\Validator\AbstractRule;

abstract readonly class NumberRule extends AbstractRule
{

    public const string INVALID_TYPE = "invalid_type";
    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        if ($value === null) return [];

        if(is_string($value) && preg_match('/^-?(0|[1-9][0-9]*)(\.[0-9]+)?\z/',$value, $number)==1) {
            $value = $number[0]+0;
        }

        if(!(is_int($value) || is_float($value))) return [
            self::violation(
                "Invalid type",
                $path,
                self::INVALID_TYPE,
                ['type'=>get_debug_type($value)]
            )
        ];

        return $this->validateThis($value, $path);
    }

    abstract protected function validateThis(mixed $value, string $path): array;
}