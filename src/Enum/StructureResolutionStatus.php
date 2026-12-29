<?php

declare(strict_types=1);

namespace App\Enum;

enum StructureResolutionStatus: string
{
    case Resolved = 'resolved';
    case Unnamed = 'unnamed';
    case NoAccess = 'no_access';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case Unavailable = 'unavailable';
}
