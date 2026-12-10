<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

use Foamycastle\Validator\Rule\Required;
use Foamycastle\Validator\Rule\Valid;

/** A linked node, for building self-references and cycles. */
final class Node
{
    #[Required]
    public ?string $name = null;

    #[Valid]
    public ?Node $next = null;
}
