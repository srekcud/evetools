<?php

declare(strict_types=1);

namespace App\Industry\Application;

enum OreMixUnavailableReason: string
{
    case NoMineral = 'no_mineral';
    case NoKnownYield = 'no_known_yield';
    case NoUsableOre = 'no_usable_ore';
    case UncoveredMineral = 'uncovered_mineral';
}
