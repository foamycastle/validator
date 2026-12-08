<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   10:25
*/


namespace Foamycastle\Validator;

use Attribute;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD)]
class IPv4 implements Rule
{

    public const string KEY = 'ipv4';
    public const string KEY_INVALID_TYPE = self::KEY.'_invalid_type';
    public const string KEY_EXTRACTION_FAILED = self::KEY.'_extraction_failed';


    /**
     * @inheritDoc
     */


}