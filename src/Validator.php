<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   15:18
*/


namespace Foamycastle\Validator;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionProperty;
use SplObjectStorage;

class Validator
{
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

        foreach (self::getAncestorProperties(new ReflectionClass($data)) as $property) {

            //skip static properties
            if($property->isStatic()) continue;

            //build the path
            $path = $prefix ==''?$property->getName() : $prefix .".". $property->getName();

            //get the Rule::class attributes of the property
            $ruleAttrs = $property->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF);

            //establish a null value for uninitialized properties, and get the value of init'd props
            $propValue = $property->isInitialized($data) ? $property->getValue($data) : null;

            //cycle through the Rule::class attrs one at a time and call the validator method on each
            foreach ($ruleAttrs as $attr) {
                $attrInstance = $attr->newInstance();

                //this line runs the validation method and returns the violations, if any
                array_push($violations, ...$attrInstance->validate($propValue, $path));
            }

            //if the property is an object, that object becomes the new focus of a recursive call
            //prevent validating the same object twice with `!$progress->contain()` call
            if ($property->getAttributes(Valid::class) !== []) {
                array_push($violations, ...self::validateValue($propValue, $path, $progress));
            }

        }
        $progress->detach($data);
        return $violations;
    }

    /**
     * Collect all ancestor private properties that are not available through an ordinary `reflection->getProperties()` call
     * @param ReflectionClass $reflection
     * @return array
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