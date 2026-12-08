<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   11:15
*/


namespace Foamycastle\Validator;

use Foamycastle\Validator\Rule;

abstract readonly class AbstractRule implements Rule
{

    final static public function key(string $append): string
    {
        return static::KEY . "_" . $append;
    }

    final static protected function violation(
        string $message,
        string $path,
        string $keyConstant,
        array $params=[]
    ):Violation{
        return new Violation(
            $message,
            $path,
            self::key($keyConstant),
            $params
        );
    }
}