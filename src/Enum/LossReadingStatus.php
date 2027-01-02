<?php

declare(strict_types=1);

namespace App\Enum;

enum LossReadingStatus: string
{
    case Read = 'read';
    case Partial = 'partial';
    case MissingScope = 'missing_scope';
    case Unavailable = 'unavailable';
}
