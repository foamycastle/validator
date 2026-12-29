<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/28/26
 *  Time:   14:12
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\ArrayRule;
use Foamycastle\Validator\Exception\ArrayShapeDeclarationException;
use Foamycastle\Validator\Rule;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Shape extends ArrayRule
{
    public const string KEY = 'shape';
    public const string EXTRA_KEYS = 'extra_keys';

     /** @var Rule[]|array<array-key,Rule|Rule[]|Shape> $desiredShape */
    private array $shape;
    /**
     * @param Rule[]|array<array-key,Rule|Rule[]|Shape> $desiredShape
     * @param bool $allowExtraKeys
     * @throws ArrayShapeDeclarationException
     */
    public function __construct(
        array $desiredShape,
        private bool $allowExtraKeys = true,
        private bool $allowEmptyShape = false,
    )
    {
        if(!$this->allowEmptyShape){
            if (empty($desiredShape)) {
                throw new ArrayShapeDeclarationException("No array shape declared");
            }
        }

        foreach ($desiredShape as $key => $value) {

            if (is_array($value)) {

                //throw if the value is an empty array
                if (empty($value)) {
                    throw new ArrayShapeDeclarationException('Empty array given in an ArrayShape desired shape declaration');
                }

                //ensure that the list is composed entirely of rules
                $allRules = array_all($value,fn($rule)=>$rule instanceof Rule);
                if(!$allRules) {
                    throw new ArrayShapeDeclarationException('Shape declaration array must be entirely composed of Rule objects');
                }

                //move to the next item in the array
                continue;

            }

            if (!($value instanceof Rule)) {
                throw new ArrayShapeDeclarationException('Only rules and subclasses of rules allowed in the shape array');
            }

            $desiredShape[$key] = [$value];
        }

        $this->shape = $desiredShape;
    }

    protected function validateThis(array $value, string $path):array
    {
        $violations = [];

        if(!$this->allowExtraKeys) {
            $extraKeys = array_diff_key($value, $this->shape);
            foreach (array_keys($extraKeys) as $key) {
                $violations[] = self::violation('Unexpected key', $path === '' ? (string) $key : "$path.$key", self::EXTRA_KEYS);
            }
        }

        foreach ($this->shape as $key => $rules) {
            $item = $value[$key] ?? null;   // missing key → null
            $itemPath = $path === '' ? (string) $key : $path . '.' . $key;

            foreach ($rules as $rule) {
                array_push($violations, ...$rule->validate($item, $itemPath));
            }
        }
        return $violations;
    }
}