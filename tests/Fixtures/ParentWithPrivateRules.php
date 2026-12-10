<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\MinLength;
use Foamycastle\Validator\Rule\Required;

/** Middle of a three-level hierarchy. */
class ParentWithPrivateRules extends GrandparentWithPrivateRules
{
    #[Required]
    private ?string $parentSecret = null;

    /** ChildRedeclaringRules has its own private property with this name. */
    #[MinLength(3)]
    private ?string $shadowed = 'p';

    /** ChildRedeclaringRules redeclares this without the rule. */
    #[Required]
    protected ?string $redeclared = null;
}
