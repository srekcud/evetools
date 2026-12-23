<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Dto\Intel\IntelRoutePlan;
use App\Dto\Intel\RoutePath;
use App\Entity\User;

final readonly class IntelRoutePlanner
{
    public function __construct(private UserJumpDistances $jumpDistances)
    {
    }

    /**
     * @param array<int> $avoid
     */
    public function plan(User $user, int $from, int $to, bool $useBridges, array $avoid): IntelRoutePlan
    {
        $stargates = $this->jumpDistances->adjacencyListFor($user, false);
        $withBridges = $useBridges ? $this->jumpDistances->adjacencyListFor($user, true) : null;

        return new IntelRoutePlan(
            $this->pathBetween($stargates, $withBridges, $from, $to, []),
            $this->pathBetween($stargates, $withBridges, $from, $to, $avoid),
        );
    }

    /**
     * @param array<int, array<int>> $stargates
     * @param array<int, array<int>>|null $withBridges
     * @param array<int> $avoid
     */
    private function pathBetween(array $stargates, ?array $withBridges, int $from, int $to, array $avoid): ?RoutePath
    {
        $stargatePath = ShortestJumps::pathBetween($stargates, $from, $to, $avoid);
        $bridgePath = null === $withBridges ? null : ShortestJumps::pathBetween($withBridges, $from, $to, $avoid);
        $systems = null !== $bridgePath && (null === $stargatePath || \count($bridgePath) < \count($stargatePath)) ? $bridgePath : $stargatePath;

        return null === $systems ? null : $this->describe($systems, $stargates);
    }

    /**
     * @param list<int> $systems
     * @param array<int, array<int>> $stargates
     */
    private function describe(array $systems, array $stargates): RoutePath
    {
        $viaAnsiblexFromPreviousIds = [];
        foreach ($systems as $position => $solarSystemId) {
            if (0 < $position && !\in_array($solarSystemId, $stargates[$systems[$position - 1]] ?? [], true)) {
                $viaAnsiblexFromPreviousIds[] = $solarSystemId;
            }
        }

        return new RoutePath(\count($systems) - 1, [] !== $viaAnsiblexFromPreviousIds, $systems, $viaAnsiblexFromPreviousIds);
    }
}
