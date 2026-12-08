<?php
declare(strict_types=1);
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/07/26
 *  Time:   16:08
*/


namespace Foamycastle\Validator;

/**
 * One failed rule on one piece of data.
 */
final readonly class Violation
{
    /**
     * @param string $message Human-readable description of the failure
     * @param string $path Where in the data the failure happened, e.g. "user.address.zip"
     * @param string $code Stable key for the failure, e.g. "min_length_chars"
     * @param array<string, int|string> $params Measurements that explain the failure. Never the raw input.
     */
    public function __construct(
        public string $message,
        public string $path,
        public string $code = '',
        public array $params = [],
    ) {
    }

    public function __toString(): string
    {
        return $this->message;
    }

    /**
     * Build the common "actual vs expected" params.
     *
     * Pass a measurement (a length, a count, a type name), not the value
     * being validated, so error reports never echo user input.
     *
     * @return array{actual: int|string, expected: int|string}
     */
    public static function actualExpected(int|string $actual, int|string $expected): array
    {
        return [
            'actual' => $actual,
            'expected' => $expected,
        ];
    }
}
