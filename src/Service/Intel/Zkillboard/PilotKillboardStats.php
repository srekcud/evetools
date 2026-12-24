<?php

declare(strict_types=1);

namespace App\Service\Intel\Zkillboard;

final readonly class PilotKillboardStats
{
    /**
     * @param list<array{shipTypeId: int, shipName: string, groupId: int, groupName: string, kills: int}> $topShips
     */
    public function __construct(
        public int $shipsDestroyed,
        public int $shipsLost,
        public int $recentKills,
        public array $topShips,
        public int $stargateKills,
        public int $locationKills,
    ) {
    }
}
