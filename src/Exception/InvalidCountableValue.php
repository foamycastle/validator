<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   20:37
*/


namespace Foamycastle\Validator\Exception;

class InvalidCountableValue extends \Exception
{
    public function __construct(mixed $value)
    {
        parent::__construct("$value is not a valid countable value");
    }
}