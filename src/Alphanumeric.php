<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   21:25
*/


namespace Foamycastle\Validator;

use Attribute;
use Error;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class Alphanumeric implements Rule
{
    public const string KEY = 'alphanumeric';
    public const string KEY_NOTSTRING = self::KEY."_not_string";
    public const string KEY_NONCHARS = self::KEY."_not_alnum";
    public const string KEY_EXTRACT_FAILED = self::KEY."_extract_failed";
    public const string KEY_BLANK = self::KEY."_blank";


    public function __construct()
    {
    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        if ($value===null) return [];

        if (!is_string($value) && !$value instanceof Stringable) {
            return [new Violation("value not a string or cannot be cast thereto", $path, self::KEY_NOTSTRING)];
        }

        /*
         * Try to catch a __toString() method that throws
         */
        try{
            $value = (string)$value;
        }catch (Throwable $e){
            return [new Violation("string extraction failed", $path, self::KEY_EXTRACT_FAILED,['error_class'=>get_class($e)])
            ];
        }

        if($value==''){
            return [new Violation("string is blank", $path, self::KEY_BLANK)];
        }

        //allow unicode chars to pass as alpha-numeric
        if (preg_match('/^[\p{L}\p{M}\p{Nd}]+\z/u', $value)==0) {
                return [new Violation("contains non-alphanumeric characters", $path, self::KEY_NONCHARS)];
        }

        return [];
    }
}