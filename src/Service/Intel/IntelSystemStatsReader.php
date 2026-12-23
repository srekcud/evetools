<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\ESI\EsiClient;

final readonly class IntelSystemStatsReader
{
    public function __construct(private EsiClient $esiClient)
    {
    }

    /**
     * @param array<int> $solarSystemIds
     *
     * @return list<array{solarSystemId: int, shipKills: int, podKills: int, npcKills: int, jumps: int}>
     */
    public function read(array $solarSystemIds): array
    {
        return [];
    }
}
