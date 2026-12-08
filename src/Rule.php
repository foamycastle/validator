<?php
declare(strict_types=1);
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
     * Check one value and report every way it fails.
     *
     * @param mixed $value The data to check
     * @param string $path Where the value sits in the data being validated; copied onto each Violation
     * @return list<Violation> Empty when the value passes
     */
    public function validate(mixed $value, string $path): array;
}
