<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/10/26
 *  Time:   20:04
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\StringRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class JSON extends StringRule
{

    public const string KEY = 'json';
    public const string INVALID = 'invalid';
    public function __construct(
        private int $maxDepth=2
    )
    {
        if($this->maxDepth<1 || $this->maxDepth>2147483646) {
            throw new \InvalidArgumentException("Invalid max depth.");
        }
    }

    protected function validateThis(string $value, string $path): array
    {
        $validate = json_validate($value,$this->maxDepth);
        if($validate===false) {
            return [
                self::violation(
                    json_last_error_msg(),
                    $path,
                    self::INVALID
                )
            ];
        }
        return [];
    }
}