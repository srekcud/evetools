<?php

declare(strict_types=1);

namespace App\Service\Intel;

final class IntelLinks
{
    /**
     * @param array<int> $solarSystemIds
     * @param array<int, array<int>> $stargateAdjacencyList
     * @param array<int, array<int>> $gateAdjacencyList
     *
     * @return list<array{from: int, to: int, viaAnsiblex: bool}>
     */
    public static function between(array $solarSystemIds, array $stargateAdjacencyList, array $gateAdjacencyList): array
    {
        $onTheMap = array_flip($solarSystemIds);

        $pairs = [];
        foreach ($solarSystemIds as $solarSystemId) {
            foreach ([...($stargateAdjacencyList[$solarSystemId] ?? []), ...($gateAdjacencyList[$solarSystemId] ?? [])] as $neighborId) {
                if ($neighborId === $solarSystemId || !isset($onTheMap[$neighborId])) {
                    continue;
                }
                $pairs[min($solarSystemId, $neighborId).':'.max($solarSystemId, $neighborId)] = [min($solarSystemId, $neighborId), max($solarSystemId, $neighborId)];
            }
        }
        usort($pairs, static fn (array $first, array $second): int => $first <=> $second);

        return array_map(
            static fn (array $pair): array => [
                'from' => $pair[0],
                'to' => $pair[1],
                'viaAnsiblex' => !self::joined($stargateAdjacencyList, $pair[0], $pair[1]),
            ],
            $pairs,
        );
    }

    /**
     * @param array<int, array<int>> $adjacencyList
     */
    private static function joined(array $adjacencyList, int $fromId, int $toId): bool
    {
        return \in_array($toId, $adjacencyList[$fromId] ?? [], true) || \in_array($fromId, $adjacencyList[$toId] ?? [], true);
    }
}
