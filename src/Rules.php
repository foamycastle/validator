<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   12:31
*/


namespace Foamycastle\Validator;

use Foamycastle\Validator\Rule\Alphanumeric;
use Foamycastle\Validator\Rule\Each;
use Foamycastle\Validator\Rule\Email;
use Foamycastle\Validator\Rule\Enum;
use Foamycastle\Validator\Rule\Hexadecimal;
use Foamycastle\Validator\Rule\In;
use Foamycastle\Validator\Rule\Integer;
use Foamycastle\Validator\Rule\IPv4;
use Foamycastle\Validator\Rule\JSON;
use Foamycastle\Validator\Rule\MaxLength;
use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Numeric;
use Foamycastle\Validator\Rule\Password;
use Foamycastle\Validator\Rule\Range;
use Foamycastle\Validator\Rule\Regex;
use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Shape;
use Foamycastle\Validator\Rule\Slug;
use Foamycastle\Validator\Rule\Username;
use Foamycastle\Validator\Rule\UUID;

final readonly class Rules implements Rule
{
    private function __construct(private array $rules=[])
    {
    }

    /**
     * Create a new rules object
     * @return self
     */
    public static function create():self
    {
        return new self;
    }

    /**
     * mutate the ruleset
     * @param Rule $rule
     * @return self
     */
    private function with(Rule $rule):self
    {
        return new self([...$this->rules, $rule]);
    }

    /**
     * Cycle through the collected rules and validate each one
     * @param mixed $value
     * @param string $path
     * @return array|Violation[]
     */
    public function validate(mixed $value, string $path): array
    {
        $violations = [];
        foreach ($this->rules as $rule) {
            array_push($violations, ...$rule->validate($value, $path));
        }
        return $violations;
    }

    /**
     * Initiate the string of validation
     * @param mixed $value
     * @param string $path
     * @return ValidationResult
     */
    public function check(mixed $value, string $path=''): ValidationResult
    {
        return new ValidationResult($this->validate($value, $path));
    }

    /**
     * @param Rule ...$rules
     * @return self
     */
    public function each(Rule ...$rules):self
    {
        return $this->with(new Each(...$rules));
    }

    /**
     * Set a generic rule
     * @param Rule $rule
     * @return self
     */
    public function rule(Rule $rule):self
    {
        return $this->with($rule);
    }

    /**
     * Validate a UUID string
     * @param ...$flags
     * @return self
     * @throws Exception\InvalidUUIDVariant
     * @throws Exception\InvalidUUIDVersion
     */
    public function uuid(...$flags):self
    {
        return $this->with(new UUID(...$flags));
    }

    /**
     * Require a value to be present
     * @return self
     */
    public function required():self
    {
        return $this->with(new Required());
    }

    /**
     * Test if a value is numeric
     * @return self
     */
    public function numeric():self{
        return $this->with(new Numeric());
    }

    /**
     * Test for a valid email
     * @param bool $allowUnicode
     * @return self
     */
    public function email(bool $allowUnicode=false):self{
        return $this->with(new Email($allowUnicode));
    }

    /**
     * Test for a valid hexadecimal string
     * @param bool $signed
     * @return self
     */
    public function hexadecimal(bool $signed=false):self
    {
        return $this->with(new Hexadecimal($signed));
    }

    /**
     * Test if a value is alphanumeric
     * @return self
     */
    public function alphanumeric():self{
        return $this->with(new Alphanumeric());
    }

    /**
     * Test if a string of characters or a countable has a minimum length
     * @param int $length
     * @param string $encoding
     * @return self
     * @pa
     */
    public function minlength(int $length, string $encoding='UTF-8'):self{

        //verify supplied encoding is supported
        if(!in_array($encoding, mb_list_encodings())){
            throw new \InvalidArgumentException("Encoding '$encoding' no supported");
        }
        return $this->with(new MinLength($length, $encoding));
    }

    /**
     * Tests if strings or countables have exceeded a maximum in length
     * @param int $length
     * @param string $encoding
     * @return self
     */
    public function maxlength(int $length, string $encoding="UTF-8"):self{

        //verify supplied encoding is real
        if(!in_array($encoding, mb_list_encodings())){
            throw new \InvalidArgumentException("Encoding '$encoding' no supported");
        }
        return $this->with(new MaxLength($length, $encoding));
    }

    /**
     * Validation of an IPv4 address
     * @param ...$flags
     * @return self
     */
    public function ipv4(...$flags):self{
        return $this->with(new IPv4(...$flags));
    }

    /**
     * Validate a password
     * @param ...$flags
     * @return self
     */
    public function password(...$flags):self
    {
        return $this->with(new Password(...$flags));
    }

    /**
     * Validate a username
     * @param ...$flags
     * @return self
     */
    public function username(...$flags):self{
        return $this->with(new Username(...$flags));
    }

    /**
     * Validate an item exists in a given list
     * @param array $values
     * @return self
     */
    public function in(array $values):self
    {
        return $this->with(new In($values));
    }

    /**
     * Compare a value against a range of numbers
     * @param mixed $min
     * @param mixed $max
     * @return self
     */
    public function range(int|float|null $min=null, int|float|null $max=null):self
    {
        return $this->with(new Range($min, $max));
    }

    /**
     * Validate that a value is an integer
     * @return self
     */
    public function integer():self
    {
        return $this->with(new Integer);
    }

    /**
     * Check a value against a backed enum
     * @param string $enumClass
     * @return self
     * @throws \ReflectionException
     */
    public function enum(string $enumClass):self
    {
        return $this->with(new Enum($enumClass));
    }

    /**
     * Validate the content of a slug
     * @param ...$flags
     * @return self
     */
    public function slug(...$flags):self
    {
        return $this->with(new Slug(...$flags));
    }

    public function regex(string $pattern, bool $match=true):self
    {
        return $this->with(new Regex($pattern, $match));
    }

    public function json(int $maxDepth=2):self{
        return $this->with(new JSON($maxDepth));
    }

    /**
     * Validate an array's shape
     * @param array $shape
     * @param ...$flags
     * @return self
     * @throws Exception\ArrayShapeDeclarationException
     */
    public function shape(array $shape,...$flags):self{
        return $this->with(new Shape($shape,...$flags));
    }
}