<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\Required;

/** Top of a three-level hierarchy: its private rules are invisible to a child's getProperties(). */
abstract class GrandparentWithPrivateRules
{
    #[Required]
    private ?string $grandparentSecret = null;

    #[Required]
    private static ?string $grandparentStatic = null;
}
