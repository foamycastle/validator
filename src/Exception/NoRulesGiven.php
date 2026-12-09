<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   11:49
*/


namespace Foamycastle\Validator\Exception;

class NoRulesGiven extends \InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct("No rules given");
    }
}