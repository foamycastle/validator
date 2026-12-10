<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/09/26
 *  Time:   20:38
*/


namespace Foamycastle\Validator\Rule;

use Attribute;
use Foamycastle\Validator\StringRule;
use ValueError;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Username extends StringRule
{
    public const string KEY = 'username';
    public const string TOO_SHORT = 'too_short';
    public const string TOO_LONG = 'too_long';
    public const string INVALID_CHARS = 'invalid_chars';
    public const string INVALID_START = 'invalid_start';
    public const string INVALID_END = 'invalid_end';
    public const string CONSECUTIVE_SEPARATORS = 'consecutive_separators';
    public const string RESERVED_NAME = 'reserved_name';

    /**
     * Validates a username string
     * @param int $minLength username minimum length of characters
     * @param int $maxLength username maximum length of characters
     * @param string $separators characters that are allowed as separators within the username
     * @param bool $startWithAlpha if TRUE, username will be required to start with a letter
     * @param array $reserved a list of reserved words that are not allowed as usernames
     */
    public function __construct(
        private int $minLength = 3,
        private int $maxLength = 16,
        private string $separators = '-_.',
        private bool $startWithAlpha = true,
        private array $reserved = ['admin','administrator','root','system','support','null','api','www']
    )
    {
        if($minLength < 1){
            throw new ValueError("Minimum length must be a positive integer");
        }
        if($maxLength < $minLength){
            throw new ValueError("Maximum length must be a positive integer and greater than $minLength");
        }
        if(preg_match("/^[[:punct:]]*\z/",$separators)!==1){
            throw new ValueError("Separators must be ASCII punctuation characters");
        }
    }

    protected function validateThis(string $value, string $path): array
    {
        $violations = [];
        $usernameLength = strlen($value);
        $noSeparators = $this->separators=='';

        //matches invalid characters
        $invalidChars = preg_match(
            '/[^A-Za-z0-9'.preg_quote($this->separators,'/').']/',
            $value,
            $invalidCharMatches
        );

        //matches an alpha character at position 0
        $invalidStart = preg_match('/^[A-Za-z]/',$value);

        //matches a separator at the final position
        if(!$noSeparators) {
            $invalidEnd = preg_match(
                '/[' . preg_quote($this->separators, "/") . ']\z/',
                $value
            );
        }else{
            $invalidEnd = 0;
        }

        //matches 2 or more consecutive separators
        if(!$noSeparators) {
            $separatorsSXS = preg_match(
                '/[' . preg_quote($this->separators, '/') . ']{2,}/',
                $value
            );
        }else{
            $separatorsSXS = 0;
        }

        //finds a reserved word
        $isReserved = array_filter($this->reserved,fn($item)=>strcasecmp($item,$value)==0)!==[];


        //check the minimum length
        if($usernameLength < $this->minLength){
            $violations[] = self::violation(
                "Username must be at least {$this->minLength} characters long",
                $path,
                self::TOO_SHORT,
                ['min' => $this->minLength]
            );
        }

        //check the maximum length
        if($usernameLength > $this->maxLength){
            $violations[] = self::violation(
                "Username must be at most {$this->maxLength} characters long",
                $path,
                self::TOO_LONG,
                ['max' => $this->maxLength]
            );
        }

        //invalid characters are present
        if($invalidChars==1){
            $violations[] = self::violation(
                "Username contains invalid characters",
                $path,
                self::INVALID_CHARS
            );
        }

        //invalid character detected at the start of the username
        if($this->startWithAlpha && $invalidStart!=1){
            $violations[] = self::violation(
                "Username must start with a letter",
                $path,
                self::INVALID_START
            );
        }

        //invalid character detected at the end of the username
        if(!$noSeparators && $invalidEnd==1){
            $violations[] = self::violation(
                "Username must not end with a separator",
                $path,
                self::INVALID_END
            );
        }

        //consecutive separators detected
        if(!$noSeparators && $separatorsSXS==1){
            $violations[] = self::violation(
                "Username must not contain consecutive separators",
                $path,
                self::CONSECUTIVE_SEPARATORS
            );
        }

        //reserved name detected
        if($isReserved){
            $violations[] = self::violation(
                "Username is reserved",
                $path,
                self::RESERVED_NAME
            );
        }

        return $violations;
    }
}