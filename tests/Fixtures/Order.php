<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\Valid;

final class Order
{
    public function __construct(
        #[Valid]
        public ?Customer $customer = new Customer(),
    ) {
    }
}
