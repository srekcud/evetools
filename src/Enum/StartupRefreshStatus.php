<?php

declare(strict_types=1);

namespace App\Enum;

enum StartupRefreshStatus: string
{
    case Started = 'started';
    case UpToDate = 'up_to_date';
    case Unavailable = 'unavailable';
}
