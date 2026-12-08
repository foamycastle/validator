<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   9:29
*/


namespace Foamycastle\Validator;

use Attribute;
use Foamycastle\Validator\Rule;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class Email implements Rule
{
    public const string KEY = 'email';
    public const string KEY_EMAIL_MALFORMED = self::KEY . '_malformed';
    public const string KEY_EMAIL_BLANK = self::KEY . '_blank';
    public const string KEY_EXTRACTION_FAILED = self::KEY . '_extraction_failed';
    public const string KEY_INVALID_TYPE = self::KEY . '_invalid_type';

    public function __construct(public readonly bool $allowUnicode = false)
    {
    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        //allow null values
        if ($value===null) return [];

        if(!is_string($value) && !($value instanceof Stringable)){
            return [new Violation('Invalid data type', $path, self::KEY_INVALID_TYPE, ['type' => get_debug_type($value)])];
        }

        try{
            $value = (string)$value;
        }catch (Throwable){
            return [new Violation('String extraction failed', $path, self::KEY_EXTRACTION_FAILED, ['class'=>get_debug_type($value)])];
        }


        if ($value==''){
            return [new Violation('Email cannot be blank', $path, self::KEY_EMAIL_BLANK)];
        }

        $result = filter_var($value, FILTER_VALIDATE_EMAIL, $this->allowUnicode ? FILTER_FLAG_EMAIL_UNICODE : 0);
        if (!$result) {
            return [new Violation('Invalid email address', $path, self::KEY_EMAIL_MALFORMED )];
        }

        return [];
    }
}