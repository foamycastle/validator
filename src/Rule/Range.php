<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   22:55
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\NumberRule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Range extends NumberRule
{
    public const string KEY = 'range';
    public const string BELOW_RANGE = 'below';
    public const string ABOVE_RANGE = 'above';


    public function __construct(
        private int|float|null $min = null,
        private int|float|null $max = null
    )
    {
        if ($min === null && $max === null) {
            throw new \InvalidArgumentException('range is undefined');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new \InvalidArgumentException('min is greater than max');
        }
    }

    protected function validateThis(int|float|null $value, string $path): array
    {

        if ($this->min === null){
            if ($value > $this->max) {
                return [
                    self::violation(
                        "Value is greater than range",
                        $path,
                        self::ABOVE_RANGE,
                        ['max' => $this->max]
                    )
                ];
            }
            return [];
        }elseif ($this->max === null) {
            if ($value < $this->min) {
                return [
                    self::violation(
                        "Value is less than range",
                        $path,
                        self::BELOW_RANGE,
                        ['min' => $this->min]
                    )
                ];
            }
        }elseif($value > $this->min && $value > $this->max){
            return [
                self::violation(
                    "Value is greater than range",
                    $path,
                    self::ABOVE_RANGE,
                    ['min' => $this->min, 'max' => $this->max]
                )
            ];
        }elseif($value < $this->min && $value < $this->max){
            return [
                self::violation(
                    "Value is less than range",
                    $path,
                    self::BELOW_RANGE,
                    ['min' => $this->min, 'max' => $this->max]
                )
            ];
        }
        return [];
    }
}