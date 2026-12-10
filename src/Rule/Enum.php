<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/10/26
 *  Time:   0:43
*/


namespace Foamycastle\Validator\Rule;

use BackedEnum;
use Foamycastle\Validator\AbstractRule;
use Attribute;
use Foamycastle\Validator\Violation;
use ReflectionEnum;
use ReflectionException;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Enum extends AbstractRule
{
    public const string KEY = 'enum';
    public const string INVALID_TYPE = 'invalid_type';
    public const string EXTRACTION_FAILED = 'extract_failed';
    public const string INVALID_VALUE = 'invalid_value';

    private string $enumType;
    private ReflectionEnum $enumReflection;

    /**
     * @param class-string<BackedEnum> $enum
     * @throws ReflectionException
     */
    public function __construct(private string $enum)
    {
        if (!is_subclass_of($enum, BackedEnum::class)) {
            throw new \InvalidArgumentException('class must be a BackedEnum');
        }

        $this->enumReflection = new ReflectionEnum($this->enum);
        $this->enumType = $this->enumReflection->getBackingType()->getName();


    }

    /**
     * @inheritDoc
     */
    public function validate(mixed $value, string $path): array
    {
        if($value === null) return [];

        if($value instanceof $this->enum) return [];

        if(!(is_int($value) || is_string($value) || ($value instanceof \Stringable))){
            return [
                self::violation(
                    "Invalid data type",
                    $path,
                    self::INVALID_TYPE,
                    ['type'=>get_debug_type($value)],
                )
            ];
        }

        //Enum case is already assigned to the property

        //String extraction and testing
        if(is_string($value) || ($value instanceof \Stringable)) {
            try{
                $value = (string)$value;
            }catch(\Throwable){
                return [
                    self::violation(
                        "String extraction failed",
                        $path,
                        self::EXTRACTION_FAILED
                    )
                ];
            }
        }

        if($this->enumType=='int' && !is_int($value)) {
            if(preg_match('/^-?(0|[1-9][0-9]*)\z/',$value,$matches)==1){
                $value = (int)$matches[0];
            }else{
                return[
                    self::violation(
                        "Given data type does not match expected type",
                        $path,
                        self::INVALID_TYPE,
                        ['type'=>get_debug_type($value)]
                    )
                ];
            }
        }
        if($this->enumType=='string' && !is_string($value)) {
            $value = (string)$value;
        }
        if ($this->enum::tryFrom($value) !== null) return [];

        //tryFrom returned null.  no matching value
        return [
            self::violation(
                "Value is not in enum",
                $path,
                self::INVALID_VALUE
            )
        ];

    }
}