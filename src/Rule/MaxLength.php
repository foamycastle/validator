<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   12:50
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\AbstractRule;
use Foamycastle\Validator\Violation;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class MaxLength extends AbstractRule
{
    public const string KEY = 'max_length';
    public const string EXCEEDED = 'exceeded';
    public const string INVALID_TYPE = "invalid_type";
    public function __construct(private int $length, private string $encoding='UTF-8')
    {
    }

    public function validate(mixed $value, string $path): array
    {
        if($value === null) return [];


        if(is_string($value)) {
            $lengthTest = mb_strlen($value, $this->encoding);
            if ($lengthTest > $this->length) {
                return [
                    self::violation(
                        "Max length has been exceeded",
                        $path,
                        self::EXCEEDED,
                        Violation::actualExpected($lengthTest, $this->length)
                    )
                ];
            }
            return [];
        }
        if(is_countable($value)) {
            $lengthTest = count($value);
            if ($lengthTest > $this->length) {
                return [
                    self::violation(
                        "Max count has been exceeded",
                        $path,
                        self::EXCEEDED,
                        Violation::actualExpected($lengthTest, $this->length)
                    )
                ];
            }
            return [];
        }
        return [
            self::violation(
                "Value must be a string or implement Countable",
                $path,
                self::INVALID_TYPE,
                ['type'=>get_debug_type($value)],
            )
        ];
    }
}