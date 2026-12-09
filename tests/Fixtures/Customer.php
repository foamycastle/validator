<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Email;
use Foamycastle\Validator\Valid;

final class Customer
{
    public function __construct(
        #[Email]
        public ?string $email = 'bad',
        #[Valid]
        public ?Address $address = new Address(),
    ) {
    }
}
