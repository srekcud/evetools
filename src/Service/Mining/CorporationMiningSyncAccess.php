<?php

declare(strict_types=1);

namespace App\Service\Mining;

use App\Entity\CorporationMiningSyncState;
use App\Enum\CorporationMiningSyncFailure;

final readonly class CorporationMiningSyncAccess
{
    public function of(?CorporationMiningSyncState $state): string
    {
        if ($state === null) {
            return 'never_synced';
        }

        return match ($state->getLastFailure()) {
            null => 'ok',
            CorporationMiningSyncFailure::NoStationManagerToken => 'denied',
            CorporationMiningSyncFailure::ReconnectRequired => 'reconnect',
            CorporationMiningSyncFailure::EsiError => 'error',
        };
    }
}
