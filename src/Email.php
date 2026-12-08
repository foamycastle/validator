<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/08/26
 *  Time:   9:29
*/


namespace Foamycastle\Validator;

use Attribute;
use Foamycastle\Validator\Rule;
use Stringable;
use Throwable;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Email extends StringRule
{
    public const string KEY = 'email';
    public const string KEY_EMAIL_MALFORMED = 'malformed';
    public const string KEY_EMAIL_BLANK = 'blank';

    public function __construct(public readonly bool $allowUnicode = false)
    {
    }

    /**
     * @inheritDoc
     */
    public function validateThis(mixed $value, string $path): array
    {
        //if email string is blank
        if ($value==''){
            return [
                self::violation(
                    'Email cannot be blank',
                    $path,
                    self::KEY_EMAIL_BLANK
                )
            ];
        }

        //use php's method of validating an email address
        $result = filter_var($value, FILTER_VALIDATE_EMAIL, $this->allowUnicode ? FILTER_FLAG_EMAIL_UNICODE : 0);

        //php's method failed
        if (!$result) {
            return [
                self::violation(
                    'Invalid email address',
                    $path,
                    self::KEY_EMAIL_MALFORMED
                )
            ];
        }
        return [];
    }
}