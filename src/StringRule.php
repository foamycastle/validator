<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   10:49
*/


namespace Foamycastle\Validator;

use Foamycastle\Validator\Rule;
use Stringable;
use Throwable;

abstract readonly class StringRule extends AbstractRule
{

    public const string EXTRACT_FAILED = "extract_failed";
    public const string INVALID_TYPE="invalid_type";
    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        //allow null values
        if($value===null) return [];

        //type check
        if(!is_string($value) && !($value instanceof Stringable)){

            return [
                $this->violation(
                    "Invalid Data Type",
                    $path,
                    self::INVALID_TYPE,
                    ['type' => get_debug_type($value)]
                )
            ];

        }

        //attempt to extract the string
        try{
            $value = (string)$value;
        }catch(Throwable){

            return [
                $this->violation(
                    "String extraction failed",
                    $path,
                    self::EXTRACT_FAILED,
                    ['class' => get_debug_type($value)]
                )
            ];

        }

        return $this->validateThis($value, $path);
    }

    abstract protected function validateThis(string $value, string $path): array;
}