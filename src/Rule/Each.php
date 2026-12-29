<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   11:47
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\AbstractRule;
use Foamycastle\Validator\Exception\NoRulesGiven;
use Foamycastle\Validator\Rule;
use Foamycastle\Validator\ValidationResult;
use Foamycastle\Validator\Violation;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Each extends AbstractRule
{

    public const string KEY = 'each';
    public const string INVALID_TYPE = 'invalid_type';

    /**
     * @var list<Rule>
     */
    private array $rules;

    /**
     * @inheritDoc
     */

    public function __construct(Rule ...$rules)
    {
        if($rules === []) {
            throw new NoRulesGiven;
        }
        $this->rules = $rules;
    }

    /**
     * Validate each of the rules given in the constructor
     * @param mixed $value
     * @param string $path
     * @return Violation[]
     */
    public function validate(mixed $value, string $path): array
    {
        //allow null values to pass through
        if ($value === null)  return [];

        //Each only applies to arrays, so if `$value` is not an array, violate with INVALID_TYPE
        if(!is_array($value)) {
            return [
                self::violation(
                    "The each attribute may only be used on arrays.",
                    $path,
                    self::INVALID_TYPE,
                    ['type'=>get_debug_type($value)]
                )
            ];
        }

        /**
         * @var $violations list<ValidationResult>
         */
        $violations = [];

        foreach($value as $k=>$v) {
            if($path==''){
                foreach ($this->rules as $rule) {
                    array_push($violations, ...$rule->validate($v, (string)$k));
                }
            }else{
                foreach($this->rules as $rule) {
                    array_push($violations,...$rule->validate($v,$path.".".(string)$k));
                }
            }
        }
        return $violations;
    }
}