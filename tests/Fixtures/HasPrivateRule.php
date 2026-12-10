<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\Required;

trait HasPrivateRule
{
    #[Required]
    private ?string $fromTrait = null;
}
