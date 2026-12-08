<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   20:37
*/


namespace Foamycastle\Validator\Exception;

use InvalidArgumentException;

/**
 * Thrown when a rule is configured with a length or count below 1.
 */
final class InvalidCountableValue extends InvalidArgumentException
{
    public function __construct(int $value)
    {
        parent::__construct("A minimum length must be 1 or more; got $value.");
    }
}
