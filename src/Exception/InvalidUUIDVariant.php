<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   0:41
*/


namespace Foamycastle\Validator\Exception;

final class InvalidUUIDVariant extends \Exception
{
    public function __construct()
    {
        parent::__construct("Invalid UUID Variant");
    }
}