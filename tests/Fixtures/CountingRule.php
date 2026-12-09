<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Attribute;
use Foamycastle\Validator\Rule;
use Foamycastle\Validator\Violation;

/** A rule that counts how many times it has been constructed, and fails on 'bad'. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final class CountingRule implements Rule
{
    public static int $constructed = 0;

    public function __construct()
    {
        self::$constructed++;
    }

    public function validate(mixed $value, string $path): array
    {
        return $value === 'bad' ? [new Violation('Bad value', $path, 'counting_bad')] : [];
    }
}
