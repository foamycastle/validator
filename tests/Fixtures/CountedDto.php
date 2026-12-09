<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

/** Two properties with one CountingRule each. */
final class CountedDto
{
    public function __construct(
        #[CountingRule]
        public ?string $first = null,
        #[CountingRule]
        public ?string $second = null,
    ) {
    }
}
