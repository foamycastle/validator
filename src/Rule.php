<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:44
*/


namespace Foamycastle\Validator;

interface Rule
{
    /**
     * Perform the logic of validating data
     * @param mixed $value
     * @param string $path
     * @return list<Violation>
     */
    function validate(mixed $value, string $path):array;
}