<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\Required;

/** A parent class whose protected rule a child should inherit. */
abstract class ParentWithRules
{
    #[Required]
    protected ?string $inheritedProtected = null;
}
