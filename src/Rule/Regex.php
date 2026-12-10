<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/10/26
 *  Time:   16:20
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\StringRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Regex extends StringRule
{
    public const string KEY='regex';
    public const string REGEX_FAILURE = 'failure';
    public const string REGEX_NO_MATCH = 'no_match';
    public const string REGEX_MATCH = 'match';
    public function __construct(
        private string $pattern,
        private bool $match = true,
    )
    {
        $patternCheck = @preg_match($this->pattern, '');
        if($patternCheck===false) {
            throw new \InvalidArgumentException("The supplied pattern is invalid: ".(error_get_last()['message']??preg_last_error_msg()));
        }
    }

    protected function validateThis(string $value, string $path): array
    {
        $regex_result = @preg_match($this->pattern, $value);
        if($regex_result===false) {
            return [
                self::violation(
                    "Regex failure",
                    $path,
                    self::REGEX_FAILURE,
                    ['regex_message'=>preg_last_error_msg()]
                )
            ];
        }
        if($this->match) {
            if($regex_result===0){
                return [
                    self::violation(
                        "Regex does not match",
                        $path,
                        self::REGEX_NO_MATCH
                    )
                ];
            }
            return [];
        }else{
            if($regex_result===1){
                return [
                    self::violation(
                        "Regex matched",
                        $path,
                        self::REGEX_MATCH
                    )
                ];
            }
            return [];
        }

    }
}