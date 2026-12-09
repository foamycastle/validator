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

class Validator
{
    public static function validate(object $data):ValidationResult
    {
        $reflection = new ReflectionClass(get_class($data));
        $properties = $reflection->getProperties();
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
}