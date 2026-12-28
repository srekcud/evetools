<?php

declare(strict_types=1);

namespace App\Enum;

enum PlanStatus: string
{
    case Ready = 'ready';
    case Computing = 'computing';
    case Failed = 'failed';
}
