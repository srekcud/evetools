<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Dto\Intel\IntelRoutePlan;
use App\Dto\Intel\RoutePath;
use App\Entity\User;
use App\Repository\Sde\MapSolarSystemRepository;

final readonly class IntelRoutePlanner
{
    public function __construct(
        private UserJumpDistances $jumpDistances,
        private MapSolarSystemRepository $solarSystemRepository,
    )
    {
    }

    /**
     * @param array<int> $avoid
     */
    public function plan(User $user, int $from, int $to, bool $useBridges, array $avoid, RoutePreference $preference = RoutePreference::Shortest): IntelRoutePlan
    {
        $stargates = $this->jumpDistances->adjacencyListFor($user, false);
        $withBridges = $useBridges ? $this->jumpDistances->adjacencyListFor($user, true) : null;

        return new IntelRoutePlan(
            $this->pathBetween($stargates, $withBridges, $from, $to, []),
            $this->preferredPath($stargates, $withBridges, $from, $to, $avoid, $preference),
        );
    }

    /**
     * @param array<int, array<int>> $stargates
     * @param array<int, array<int>>|null $withBridges
     * @param array<int> $avoid
     */
    private function preferredPath(array $stargates, ?array $withBridges, int $from, int $to, array $avoid, RoutePreference $preference): ?RoutePath
    {
        if (RoutePreference::Shortest === $preference) {
            return $this->pathBetween($stargates, $withBridges, $from, $to, $avoid);
        }

        $highSecurity = array_flip($this->solarSystemRepository->findHighSecuritySolarSystemIds());
        $isPenalized = RoutePreference::Safer === $preference
            ? static fn (int $solarSystemId): bool => !isset($highSecurity[$solarSystemId])
            : static fn (int $solarSystemId): bool => isset($highSecurity[$solarSystemId]);

        $stargatePath = WeightedJumps::pathBetween($stargates, $from, $to, $avoid, $isPenalized);
        $bridgePath = null === $withBridges ? null : WeightedJumps::pathBetween($withBridges, $from, $to, $avoid, $isPenalized);
        $best = null !== $bridgePath && (null === $stargatePath || $bridgePath['cost'] < $stargatePath['cost']) ? $bridgePath : $stargatePath;

        return null === $best ? null : $this->describe($best['systems'], $stargates);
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
