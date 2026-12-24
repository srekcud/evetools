<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\ESI\EsiClient;

final readonly class IntelSystemStatsReader
{
    private const string KILLS_ENDPOINT = '/universe/system_kills/';
    private const string JUMPS_ENDPOINT = '/universe/system_jumps/';
    private const int FIGURE_OF_A_SYSTEM_ABSENT_FROM_THE_RESPONSE = 0;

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
        $killsBySystemId = $this->indexBySystemId($this->esiClient->getWithCache(self::KILLS_ENDPOINT), self::KILLS_ENDPOINT, ['ship_kills', 'pod_kills', 'npc_kills']);
        $jumpsBySystemId = $this->indexBySystemId($this->esiClient->getWithCache(self::JUMPS_ENDPOINT), self::JUMPS_ENDPOINT, ['ship_jumps']);

        $stats = [];
        foreach (array_values(array_unique($solarSystemIds)) as $solarSystemId) {
            $kills = $killsBySystemId[$solarSystemId] ?? null;
            $jumps = $jumpsBySystemId[$solarSystemId] ?? null;
            $stats[] = [
                'solarSystemId' => $solarSystemId,
                'shipKills' => null === $kills ? self::FIGURE_OF_A_SYSTEM_ABSENT_FROM_THE_RESPONSE : $kills['ship_kills'],
                'podKills' => null === $kills ? self::FIGURE_OF_A_SYSTEM_ABSENT_FROM_THE_RESPONSE : $kills['pod_kills'],
                'npcKills' => null === $kills ? self::FIGURE_OF_A_SYSTEM_ABSENT_FROM_THE_RESPONSE : $kills['npc_kills'],
                'jumps' => null === $jumps ? self::FIGURE_OF_A_SYSTEM_ABSENT_FROM_THE_RESPONSE : $jumps['ship_jumps'],
            ];
        }

        return $stats;
    }

    /**
     * @param array<mixed> $response
     * @param list<string> $figureFields
     *
     * @return array<int, array<string, int>>
     */
    private function indexBySystemId(array $response, string $endpoint, array $figureFields): array
    {
        $entriesBySystemId = [];
        foreach ($response as $entry) {
            if (!\is_array($entry)) {
                throw new \UnexpectedValueException(\sprintf('ESI %s returned an entry that is not an object', $endpoint));
            }
            $figures = [];
            foreach ([...$figureFields, 'system_id'] as $field) {
                if (!isset($entry[$field]) || !\is_int($entry[$field])) {
                    throw new \UnexpectedValueException(\sprintf('ESI %s returned an entry without an integer "%s"', $endpoint, $field));
                }
                $figures[$field] = $entry[$field];
            }
            $entriesBySystemId[$figures['system_id']] = $figures;
        }

        return $entriesBySystemId;
    }
}
