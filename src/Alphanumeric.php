<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   21:25
*/


namespace Foamycastle\Validator;

use Attribute;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Alphanumeric extends StringRule
{

    public const string KEY = 'alphanumeric';
    public const string KEY_NONCHARS = "not_alnum";
    public const string KEY_BLANK = "blank";


    public function __construct()
    {
    }

    protected function validateThis(mixed $value, string $path): array
    {
        if($value==''){
            return [self::violation("string is blank", $path, $this->key(self::KEY_BLANK))];
        }

        //allow unicode chars to pass as alpha-numeric
        if (preg_match('/^[\p{L}\p{M}\p{Nd}]+\z/u', $value)==0) {
            return [self::violation("contains non-alphanumeric characters", $path, $this->key(self::KEY_NONCHARS))];
        }

        return [];
    }


}