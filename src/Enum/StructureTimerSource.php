<?php

declare(strict_types=1);

namespace App\Enum;

enum StructureTimerSource: string
{
    case Notification = 'notification';
    case Manual = 'manual';
}
