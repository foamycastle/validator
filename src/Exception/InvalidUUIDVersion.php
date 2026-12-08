<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   0:37
*/


namespace Foamycastle\Validator\Exception;

final class InvalidUUIDVersion extends \Exception
{
    public function __construct()
    {
        parent::__construct("String UUID Versions must be one hexadecimal character or be a integer value between 0 and 15");
    }
}