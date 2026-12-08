<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   22:41
*/


namespace Foamycastle\Validator;

use Attribute;
use Foamycastle\Validator\Rule;
use Stringable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
class Hexadecimal implements Rule
{
    public const string KEY = 'hexadecimal';
    public const string KEY_NOT_STRING = self::KEY.'_not_string';
    public const string KEY_NOT_HEX = self::KEY.'_not_hex';
    public const string KEY_TOO_LONG = self::KEY.'_too_long';
    public const string KEY_EXTRACT_FAILED = self::KEY.'_extraction_failed';

    public function __construct(private bool $signed=false)
    {
    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        if($value === null) return [];

        if (!is_string($value) && !($value instanceof Stringable)) {
            return [new Violation("hexadecimal value must be a string or an instance of Stringable",$path,self::KEY_NOT_STRING)];
        }

        try{
            $value = (string)$value;
        }catch (\Exception | \Error){
            return [new Violation("string extraction failed",$path,self::KEY_EXTRACT_FAILED,['class'=>get_debug_type($value)])];
        }


        if(strtolower(substr($value,0,2))=='0x') {
            //in this block, the '0x' signifies an integer
            //check the length to see if it exceeds PHP's upper limit
            $value = substr($value,2);

            if (preg_match('/^[0-9a-f]+\z/i',$value)!=1) {
                //in this block, check the actual chars to match them to hex
                //the assumption at this point is that this is a hash string, not an integer
                return [new Violation('contains non-hexadecimal characters',$path,self::KEY_NOT_HEX)];
            }

            //strip leading zeroes
            $value = ltrim($value,'0');

            //$value was actually '0x000', a valid hexadecimal string
            //return to valid hex
            if($value=='') {
                $value = '0';
            }

            //get max int size
            $maxIntSize = PHP_INT_SIZE * 2;
            $hexLength = strlen($value);

            //if the signed flag is true, interpret hex as 2's complement
            if($this->signed) {
                if($maxIntSize >= $hexLength) {
                    return [];
                }
            }

            //if signed is false, judge the hex value based on PHP_INT_MAX
            if (
                $maxIntSize < $hexLength || ($hexLength===$maxIntSize && stripos('01234567', $value[0])===false)
            ){
                return [new Violation("Too many hexadecimal characters in data to be valid integer",$path,self::KEY_TOO_LONG,['length'=>$hexLength])];
            }

        }elseif (preg_match('/^[0-9a-f]+\z/i',$value)!=1) {
            //in this block, check the actual chars to match them to hex
            //the assumption at this point is that this is a hash string, not an integer
            return [new Violation('contains non-hexadecimal characters',$path,self::KEY_NOT_HEX)];
        }

        return [];
    }
}