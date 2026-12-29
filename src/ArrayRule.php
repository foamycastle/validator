<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/28/26
 *  Time:   11:13
*/


namespace Foamycastle\Validator;

abstract readonly class ArrayRule extends AbstractRule
{
    public const string INVALID_TYPE = 'invalid_type';
    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        //allow null values
        if($value===null) return [];

        if(!is_array($value)){
            return [
                $this->violation(
                    "Value must be an array.",
                    $path,
                    self::INVALID_TYPE,
                    ['type'=>get_debug_type($value)],
                )
            ];
        }

        return $this->validateThis($value, $path);
    }

    abstract protected function validateThis(array $value, string $path);
}