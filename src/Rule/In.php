<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   22:21
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\AbstractRule;
use ValueError;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class In extends AbstractRule
{
    public const string KEY = 'in';
    public const string NOT_ALLOWED = 'not_allowed';

    public function __construct(private array $values)
    {
        if(empty($this->values)){
            throw new ValueError("Inclusion list cannot be empty");
        }
    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        if ($value === null) return [];

        if(!in_array($value, $this->values, true)){
            return [
                self::violation(
                    "value not allowed",
                    $path,
                    self::NOT_ALLOWED
                )
            ];
        }

        return [];
    }
}