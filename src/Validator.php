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

class Validator
{
    public static function validate(object $data):ValidationResult
    {
        $reflection = new ReflectionClass(get_class($data));
        $properties = self::getAncestorProperties($reflection);
        $path = $prefix = '';
        $violations = [];
        $resultCache=[];


        foreach ($properties as $property) {
            if($property->isStatic()) continue;
            $path = $prefix ==''?$property->getName() : $prefix .".". $property->getName();
            $attrs = $property->getAttributes(Rule::class, ReflectionAttribute::IS_INSTANCEOF);
            $propValue = $property->isInitialized($data) ? $property->getValue($data) : null;
            foreach ($attrs as $attr) {
                $attrInstance = $attr->newInstance();
                array_push($violations, ...$attrInstance->validate($propValue, $path));
            }

        }
        return new ValidationResult($violations);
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