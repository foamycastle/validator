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
final readonly class Hexadecimal extends StringRule
{
    public const string KEY = 'hexadecimal';
    public const string KEY_NOT_HEX = 'not_hex';
    public const string KEY_TOO_LONG = 'too_long';

    public function __construct(private bool $signed=false)
    {
    }

    /**
     * @inheritDoc
     */
    public function validateThis(mixed $value, string $path): array
    {

        if(strtolower(substr($value,0,2))=='0x') {
            //in this block, the '0x' signifies an integer
            //check the length to see if it exceeds PHP's upper limit
            $value = substr($value,2);

            //attempt to match hex characters
            if (preg_match('/^[0-9a-f]+\z/i',$value)!=1) {
                //chars not matched, return a violation
                return [
                    self::violation(
                        'contains non-hexadecimal characters',
                        $path,
                        self::KEY_NOT_HEX
                    )
                ];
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
                //the `$hexLength` is greater than the max amount of chars an integer would have; not valid
                return [
                    self::violation(
                        "Too many hexadecimal characters in data to be valid integer",
                        $path,
                        self::KEY_TOO_LONG,
                        ['length'=>$hexLength]
                    )
                ];
            }

        }
        elseif (preg_match('/^[0-9a-f]+\z/i',$value)!=1) {
            //in this block, check the actual chars to match them to hex
            //the assumption at this point is that this is a hash string, not an integer
            return [
                self::violation(
                    'contains non-hexadecimal characters',
                    $path,
                    self::KEY_NOT_HEX
                )
            ];
        }

        return [];
    }
}