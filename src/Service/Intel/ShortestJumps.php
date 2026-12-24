<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class ShortestJumps
{
    private const int JUMPS_WITHIN_A_SYSTEM = 0;

    /**
     * @param array<int, array<int>> $adjacencyList
     *
     * @return array<int, int> jumps to every reachable system, the origin included
     */
    public static function from(array $adjacencyList, int $originSolarSystemId): array
    {
        return self::explore($adjacencyList, $originSolarSystemId, null);
    }

    /**
     * @param array<int, array<int>> $adjacencyList
     * @param array<int> $avoidedSolarSystemIds
     *
     * @return list<int>|null
     */
    public static function pathBetween(array $adjacencyList, int $fromSolarSystemId, int $toSolarSystemId, array $avoidedSolarSystemIds = []): ?array
    {
        $avoided = array_flip($avoidedSolarSystemIds);
        unset($avoided[$fromSolarSystemId], $avoided[$toSolarSystemId]);

        $previousSolarSystemId = [$fromSolarSystemId => null];
        $frontier = [$fromSolarSystemId];
        while ([] !== $frontier && !\array_key_exists($toSolarSystemId, $previousSolarSystemId)) {
            $nextFrontier = [];
            foreach ($frontier as $solarSystemId) {
                foreach ($adjacencyList[$solarSystemId] ?? [] as $neighborId) {
                    if (\array_key_exists($neighborId, $previousSolarSystemId) || isset($avoided[$neighborId])) {
                        continue;
                    }
                    $previousSolarSystemId[$neighborId] = $solarSystemId;
                    $nextFrontier[] = $neighborId;
                }
            }
            $frontier = $nextFrontier;
        }

        if (!\array_key_exists($toSolarSystemId, $previousSolarSystemId)) {
            return null;
        }

        $path = [];
        for ($solarSystemId = $toSolarSystemId; null !== $solarSystemId; $solarSystemId = $previousSolarSystemId[$solarSystemId]) {
            $path[] = $solarSystemId;
        }

        return array_reverse($path);
    }

    /**
     * @param array<int, array<int>> $adjacencyList
     *
     * @return array<int, int>
     */
    public static function within(array $adjacencyList, int $originSolarSystemId, int $range): array
    {
        return self::explore($adjacencyList, $originSolarSystemId, $range);
    }

    /**
     * @param array<int, array<int>> $adjacencyList
     *
     * @return array<int, int>
     */
    private static function explore(array $adjacencyList, int $originSolarSystemId, ?int $maximumJumps): array
    {
        $jumpsTo = [$originSolarSystemId => self::JUMPS_WITHIN_A_SYSTEM];
        $frontier = [$originSolarSystemId];
        while ([] !== $frontier) {
            $nextFrontier = [];
            foreach ($frontier as $solarSystemId) {
                if (null !== $maximumJumps && $jumpsTo[$solarSystemId] >= $maximumJumps) {
                    continue;
                }
                foreach ($adjacencyList[$solarSystemId] ?? [] as $neighborId) {
                    if (\array_key_exists($neighborId, $jumpsTo)) {
                        continue;
                    }
                    $jumpsTo[$neighborId] = $jumpsTo[$solarSystemId] + 1;
                    $nextFrontier[] = $neighborId;
                }
            }
            $frontier = $nextFrontier;
        }

        return $jumpsTo;
    }
}
