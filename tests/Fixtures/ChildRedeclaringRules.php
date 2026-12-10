<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\MinLength;

/** Bottom of a three-level hierarchy. */
final class ChildRedeclaringRules extends ParentWithPrivateRules
{
    /** A separate property from the parent's private $shadowed. */
    #[MinLength(3)]
    private ?string $shadowed = 'c';

    /** Redeclared without #[Required], so the parent's rule no longer applies. */
    protected ?string $redeclared = null;
}
