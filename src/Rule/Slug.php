<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/10/26
 *  Time:   9:50
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\StringRule;
use InvalidArgumentException;
use ValueError;

#[Attribute(Attribute::TARGET_PROPERTY|Attribute::IS_REPEATABLE)]
final readonly class Slug extends StringRule
{
    public const string SEPARATOR = '-';
    public const string KEY = 'slug';
    public const string INVALID_CHARS = 'invalid_chars';
    public const string INVALID_START = 'invalid_start';
    public const string INVALID_END = 'invalid_end';
    public const string INVALID_ENCODING = 'invalid_encoding';
    public const string CONSECUTIVE_SEPARATORS = 'consecutive_separators';
    public const string TOO_LONG = 'too_long';
    public const string TOO_SHORT = 'too_short';
    public const int LENGTH_CAP = 4096;
    public const int LENGTH_REQ = 1;



    public function __construct(
        private string $separator=self::SEPARATOR,
        private int $minLength=self::LENGTH_REQ,
        private int $maxLength=self::LENGTH_CAP,
    )
    {

        if ($maxLength > self::LENGTH_CAP) {
            throw new ValueError("This validation library caps the length of slugs at " . self::LENGTH_CAP . " bytes");
        }
        if ($minLength < self::LENGTH_REQ) {
            throw new ValueError("This validation library requires slugs be at least " . self::LENGTH_REQ . " bytes");
        }
        if ($minLength > $maxLength) {
            throw new InvalidArgumentException("Minimum length cannot be greater than maximum length");
        }

        if(!mb_check_encoding($separator, 'ASCII')) {
            throw new InvalidArgumentException("Invalid SEPARATOR encoding. Must Be ASCII");
        }
        if($separator=='') {
            throw new ValueError("Separator can't be empty");
        }
        if(strlen($separator) > 1) {
            throw new ValueError("Separator can't be more than 1 character");
        }
        if(preg_match("/^[[:punct:]]\z/i", $separator)!=1) {
            throw new ValueError("Invalid SEPARATOR character. Must use punctuation character");
        }
    }

    protected function validateThis(string $value, string $path): array
    {
        //ASCII check
        if(!mb_check_encoding($value, 'ASCII')) {
            return [
                self::violation(
                    "Slugs are required to be ASCII strings",
                    $path,
                    self::INVALID_ENCODING,
                    ['encoding'=>mb_detect_encoding($value, null, true) ?: 'indeterminate']
                )
            ];
        }

        //Length Checks
        $slugLength = strlen($value);
        if($slugLength==0) {
            return [
                self::violation(
                    "Slug is empty",
                    $path,
                    self::TOO_SHORT,
                    ['min_bytes'=>$this->minLength]
                )
            ];
        }
        if($slugLength>$this->maxLength) {
            return [
                self::violation(
                    "Slug length can't be more than ".$this->maxLength." bytes",
                    $path,
                    self::TOO_LONG,
                    ['max_bytes'=>$this->maxLength]
                )
            ];
        }
        if($slugLength<$this->minLength) {
            return [
                self::violation(
                    "Slug length can't be less than ".$this->minLength." bytes",
                    $path,
                    self::TOO_SHORT,
                    ['min_bytes'=>$this->minLength]
                )
            ];
        }

        //start and end checks
        if(str_starts_with($value, $this->separator)) {
            return [
                self::violation(
                    "Slug can't start with an separator",
                    $path,
                    self::INVALID_START
                )
            ];
        }
        if(str_ends_with($value, $this->separator)) {
            return [
                self::violation(
                    "Slug can't end with an separator",
                    $path,
                    self::INVALID_END
                )
            ];
        }

        //illegal character checks
        if(preg_match('/[^a-z0-9'.preg_quote($this->separator,"/").']/',$value)==1){
                return [
                    self::violation(
                        "Slug contains illegal characters",
                        $path,
                        self::INVALID_CHARS
                    )
                ];
            }

        //consecutive separator check
        if(preg_match('/['.preg_quote($this->separator,'/').']{2,}/',$value)==1){
            return [
                self::violation(
                    "Slug cannot contain consecutive separators",
                    $path,
                    self::CONSECUTIVE_SEPARATORS
                )
            ];
        }

        return [];
    }
}