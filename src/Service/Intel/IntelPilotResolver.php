<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\ESI\EsiClient;
use Symfony\Contracts\Cache\CacheInterface;

final readonly class IntelPilotResolver
{
    public function __construct(
        private EsiClient $esiClient,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @param array<string> $names
     *
     * @return list<array{name: string, characterId: int, corporationId: int, corporationName: string, allianceId: int|null, allianceName: string|null}>
     */
    public function resolve(array $names): array
    {
        return [];
    }
}
