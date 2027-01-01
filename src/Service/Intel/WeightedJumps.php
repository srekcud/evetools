<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class WeightedJumps
{
    private const int COST_OF_A_JUMP = 1;
    private const int COST_OF_A_PENALIZED_SYSTEM = 1000;

    /**
     * @param array<int, array<int>> $adjacencyList
     * @param array<int> $avoidedSolarSystemIds
     * @param callable(int): bool $isPenalized
     *
     * @return array{systems: list<int>, cost: int}|null
     */
    public static function pathBetween(array $adjacencyList, int $fromSolarSystemId, int $toSolarSystemId, array $avoidedSolarSystemIds, callable $isPenalized): ?array
    {
        $avoided = array_flip($avoidedSolarSystemIds);
        unset($avoided[$fromSolarSystemId], $avoided[$toSolarSystemId]);

        $costTo = [$fromSolarSystemId => 0];
        $previousSolarSystemId = [$fromSolarSystemId => null];
        $settled = [];
        $queue = new \SplPriorityQueue();
        $insertionOrder = 0;
        $queue->insert($fromSolarSystemId, [0, 0]);
        while (!$queue->isEmpty()) {
            $solarSystemId = $queue->extract();
            if (isset($settled[$solarSystemId])) {
                continue;
            }
            $settled[$solarSystemId] = true;
            if ($solarSystemId === $toSolarSystemId) {
                break;
            }
            foreach ($adjacencyList[$solarSystemId] ?? [] as $neighborId) {
                if (isset($avoided[$neighborId]) || isset($settled[$neighborId])) {
                    continue;
                }
                $neighborCost = $costTo[$solarSystemId] + self::COST_OF_A_JUMP + ($isPenalized($neighborId) ? self::COST_OF_A_PENALIZED_SYSTEM : 0);
                if (\array_key_exists($neighborId, $costTo) && $costTo[$neighborId] <= $neighborCost) {
                    continue;
                }
                $costTo[$neighborId] = $neighborCost;
                $previousSolarSystemId[$neighborId] = $solarSystemId;
                $queue->insert($neighborId, [-$neighborCost, -(++$insertionOrder)]);
            }
        }

        if (!isset($settled[$toSolarSystemId])) {
            return null;
        }

        $systems = [];
        for ($solarSystemId = $toSolarSystemId; null !== $solarSystemId; $solarSystemId = $previousSolarSystemId[$solarSystemId]) {
            $systems[] = $solarSystemId;
        }

        return ['systems' => array_reverse($systems), 'cost' => $costTo[$toSolarSystemId]];
    }
}
