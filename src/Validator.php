<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   15:18
*/


namespace Foamycastle\Validator;

use Foamycastle\Validator\Rule\Valid;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionProperty;
use SplObjectStorage;

class Validator
{
    /**
     * @var array<class-string, list<array{property: ReflectionProperty, rules: list<Rule>, valid: bool}>>
     */
    private static array $plans;

    /**
     * Return stored plans or return newly built plans to the `validateObject()` method
     * @param object $data
     * @return array
     */
    private static function plan(object $data):array
    {
        return self::$plans[$data::class] ??= self::buildPlan(new ReflectionClass($data));
    }

    /**
     * Clear all plans
     * @return void
     */
    public static function clearCache():void
    {
        self::$plans = [];
    }

    /**
     * Extract which properties have rules and build an array that holds them so plan() can reuse the constructed
     * rules
     * @param ReflectionClass $class
     * @return array
     */
    private static function buildPlan(ReflectionClass $class):array
    {
        $plan=[];
        foreach (self::getAncestorProperties($class) as $property) {
            if($property->isStatic()) continue;
            $plan[]=[
                'property' => $property,
                'rules' => array_map(
                    static fn (ReflectionAttribute $a):Rule => $a->newInstance(),
                    $property->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF)
                ),
                'valid' => $property->getAttributes(Valid::class) !== []
            ];
        }
        return $plan;
    }

    /**
     * Traverse the flat properties of an object including inherited private properties
     * @param object $data
     * @return ValidationResult
     */
    public static function validate(object $data):ValidationResult
    {
        return new ValidationResult(self::validateObject($data,'', new SplObjectStorage()));
    }


    /**
     * Does the work of decide what is in an object and what is an array
     * @param mixed $value
     * @param string $path
     * @param SplObjectStorage $progress
     * @return array|Violation[]
     */
    private static function validateValue(mixed $value, string $path, SplObjectStorage $progress):array
    {
        //object validation branch
        if(is_object($value)) {
            return $progress->contains($value) ? [] : self::validateObject($value, $path, $progress);
        }

        //array validation branch
        if(is_array($value)) {
            $violations = [];
            foreach ($value as $key => $element) {
                array_push($violations, ...self::validateValue($element, $path.".".$key, $progress));
            }
            return $violations;
        }
        return [];
    }
    /**
     * Cycle through the object's properties and validate them one at a time, recursing into object properties
     * @param object $data
     * @param string $prefix
     * @param SplObjectStorage $progress
     * @return list<Violation>
     */
    private static function validateObject(object $data, string $prefix, SplObjectStorage $progress):array
    {
        $progress->attach($data);
        $violations = [];

        foreach(self::plan($data) as $step){

            $property = $step['property'];
            $path = $prefix == "" ? $property->getName() : $prefix . "." . $property->getName();
            $propValue = $property->isInitialized($data) ? $property->getValue($data) : null;

            foreach($step['rules'] as $rule){
                array_push($violations, ...$rule->validate($propValue, $path));
            }

            if($step['valid']){
                array_push($violations, ...self::validateValue($propValue, $path, $progress));
            }
        }

        $progress->detach($data);
        return $violations;
    }

    /**
     * Collect all ancestor private properties that are not available through an ordinary `reflection->getProperties()` call
     * @param ReflectionClass $reflection
     * @return list<ReflectionProperty>
     */
    private static function getAncestorProperties(ReflectionClass $reflection): array
    {
        $properties = $reflection->getProperties();

        for ($ancestor = $reflection->getParentClass(); $ancestor !== false; $ancestor = $ancestor->getParentClass()) {
            array_push($properties, ...$ancestor->getProperties(ReflectionProperty::IS_PRIVATE));
        }

        return $properties;
    }

}