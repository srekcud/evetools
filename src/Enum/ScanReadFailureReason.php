<?php

declare(strict_types=1);

namespace App\Enum;

enum ScanReadFailureReason: string
{
    case EsiError = 'esi_error';
    case AuthRequired = 'auth_required';
    case UnexpectedError = 'unexpected_error';
}
