<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   16:08
*/


namespace Foamycastle\Validator;

use Exception;
use JsonSerializable;

final readonly class Violation
{
    /**
     * @param string $message
     * @param string $path
     * @param string $code
     * @param array{'actual'?:string,'expected'?:string} $params
     */
    public function __construct(
        public string $message,
        public string $path,
        public string $code='',
        public array  $params=[]
    )
    {
    }

    public function __toString(): string
    {
        return $this->message;
    }

    /**
     * Form an array of actual and expected params
     * @param string $actual
     * @param string $expected
     * @return array{'actual'?:string,'expected'?:string}
     */
    public static function ActualExpected(mixed $actual, mixed $expected): array
    {
        if(is_object($actual)) {
            $actual = get_debug_type($actual);
        }
        return [
            'actual' => (string)$actual,
            'expected' => (string)$expected
        ];
    }

}