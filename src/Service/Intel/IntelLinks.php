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
        return [];
    }
}
