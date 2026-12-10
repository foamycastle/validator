<?php

declare(strict_types=1);

namespace Foamycastle\Validator\Tests\Fixtures;

enum Priority: int
{
    case Low = 1;
    case High = 2;
    case Paused = -1;
}
