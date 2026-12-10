<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   19:55
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\StringRule;

#[Attribute(Attribute::TARGET_PROPERTY |  Attribute::IS_REPEATABLE)]
final readonly class Password extends StringRule
{
    public const string KEY = "password";
    public const string TOO_SHORT = "too_short";
    public const string TOO_LONG = "too_long";
    public const string NO_UPPERCASE = "no_uppercase";
    public const string NO_LOWERCASE = "no_lowercase";
    public const string NO_DIGIT = "no_digit";
    public const string NO_SYMBOL = "no_symbol";
    public const string INVALID_ENCODING = "invalid_encoding";

    public function __construct(
        private int $minLength=8,
        private int $maxLength=64,
        private bool $reqUpper=true,
        private bool $reqLower=true,
        private bool $reqNumber=true,
        private bool $reqSymbol=true,
    )
    {
        if($minLength < 1 ) {
            throw new \ValueError("Minimum length specified ($minLength) is less than 1");
        }
        if($maxLength < $minLength) {
            throw new \ValueError("Maximum length specified ($maxLength) is less than $minLength");
        }
    }

    protected function validateThis(string $value, string $path): array
    {
        $violations = [];

        //password must contain valid UTF-8 chars
        if(!mb_check_encoding($value, 'UTF-8')){
            return [
                self::violation(
                    "Password is not valid UTF-8 encoding",
                    $path,
                    self::INVALID_ENCODING
                )
            ];
        }

        $passwordLength = mb_strlen($value, 'UTF-8');
        //check minimum length
        if($passwordLength < $this->minLength) {
            $violations[] = self::violation(
                "Password too short",
                $path,
                self::TOO_SHORT,
                ['min' => $this->minLength]
            );
        }
        if($passwordLength > $this->maxLength) {
            $violations[] = self::violation(
                "Password too long",
                $path,
                self::TOO_LONG,
                ['max' => $this->maxLength]
            );
        }

        if($this->reqLower && !$this->containsLowerCase($value)) {
            $violations[] = self::violation(
                "Password must include at least one lowercase letter",
                $path,
                self::NO_LOWERCASE
            );
        }

        if($this->reqUpper && !$this->containsUpperCase($value)) {
            $violations[] = self::violation(
                "Password must include at least one uppercase letter",
                $path,
                self::NO_UPPERCASE
            );
        }

        if($this->reqNumber && !$this->containsNumber($value)) {
            $violations[] = self::violation(
                "Password must include at least one number",
                $path,
                self::NO_DIGIT
            );
        }

        if($this->reqSymbol && !$this->containsSymbol($value)) {
            $violations[] = self::violation(
                "Password must include at least one symbol",
                $path,
                self::NO_SYMBOL
            );
        }
        return $violations;
    }

    private function containsUpperCase(mixed $value): bool
    {
        return preg_match("/\p{Lu}/u", $value) === 1;
    }
    private function containsLowerCase(mixed $value): bool
    {
        return preg_match("/\p{Ll}/u", $value) === 1;
    }
    private function containsNumber(mixed $value): bool
    {
        return preg_match("/\p{Nd}/u", $value) === 1;
    }
    private function containsSymbol(mixed $value): bool
    {
        return preg_match("/[^\p{L}\p{N}]/u", $value) === 1;
    }

}