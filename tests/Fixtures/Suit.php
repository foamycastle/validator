<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

/** A pure (unbacked) enum: it has no values to validate against. */
enum Suit
{
    case Hearts;
    case Spades;
}
