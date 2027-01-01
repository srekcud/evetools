<?php

declare(strict_types=1);

namespace App\Service\Intel\Zkillboard;

final readonly class PilotKillmail
{
    /**
     * @param list<int> $highSlotTypeIds
     */
    public function __construct(
        public int $killedAt,
        public int $attackerCount,
        public ?int $shipTypeId,
        public array $highSlotTypeIds,
        public bool $solo,
        public int $solarSystemId,
    ) {
    }
}
