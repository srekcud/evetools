<?php

declare(strict_types=1);

namespace App\Enum;

enum StartupRefreshPolicy: string
{
    case Never = 'never';
    case Daily = 'daily';
    case Always = 'always';
}
