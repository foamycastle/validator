<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   15:44
*/


namespace Foamycastle\Validator;

/**
 * A single check that a value either passes or fails.
 *
 * Implementations must be stateless: validate() must not change the rule or
 * depend on earlier calls. One rule object is reused for every value it checks:
 * the Validator caches the rules created from a class's attributes and runs the
 * same objects for every object of that class, and a fluent Rules chain or an
 * Each rule may be reused for many values. Keep the violations for a call in a
 * local variable and return them; never store them on the rule.
 */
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
