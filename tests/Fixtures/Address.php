<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Required;

final class Address
{
    public function __construct(
        #[Required]
        public ?string $zip = null,
        #[MinLength(2)]
        public ?string $city = 'x',
    ) {
    }
}
