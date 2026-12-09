<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   15:15
*/


namespace Foamycastle\Validator;

final readonly class ValidationResult
{
    private array $codes;
    /** @param list<Violation> $violations */
    public function __construct(public array $violations = [])
    {
        $codes = [];
        foreach ($violations as $violation) {
            $codes[]=$violation->code;
        }
        $this->codes = $codes;
    }

    public function isValid(): bool
    {
        return $this->violations === [];
    }

    /** @return list<Violation> */
    public function forPath(string $path): array
    {
        $filteredViolations = [];
        foreach ($this->violations as $violation) {
            if($violation->path === $path){
                $filteredViolations[] = $violation;
            }
        }
        return $filteredViolations;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return $this->codes;
    }
}