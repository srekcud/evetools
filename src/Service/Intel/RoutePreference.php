<?php

declare(strict_types=1);

namespace App\Service\Intel;

enum RoutePreference: string
{
    case Shortest = 'shortest';
    case Safer = 'safer';
    case AvoidHighSec = 'avoidHighSec';
}
