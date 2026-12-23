<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Dto\Intel\JumpRoute;
use App\Entity\User;
use App\Repository\AnsiblexJumpGateRepository;
use App\Repository\Sde\MapSolarSystemJumpRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\Service\ResetInterface;

final class UserJumpDistances implements ResetInterface
{
    private const int JUMPS_WITHIN_A_SYSTEM = 0;
    private const string GATE_FRESHNESS_LIMIT = '-7 days';

    /** @var array<int, array<int>>|null */
    private ?array $stargateAdjacencyList = null;

    /** @var array<int, array<int, array<int>>> stargates and gates, by alliance */
    private array $adjacencyListByAllianceId = [];

    /** @var array<int, array<int, int>> */
    private array $stargateJumpsByOriginId = [];

    /** @var array<string, array<int, int>> */
    private array $jumpsByAllianceAndOriginId = [];

    public function __construct(
        private readonly MapSolarSystemJumpRepository $stargateRepository,
        private readonly AnsiblexJumpGateRepository $gateRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    public function reset(): void
    {
        $this->stargateAdjacencyList = null;
        $this->adjacencyListByAllianceId = [];
        $this->stargateJumpsByOriginId = [];
        $this->jumpsByAllianceAndOriginId = [];
    }

    public function routeBetween(User $user, int $fromSolarSystemId, int $toSolarSystemId): ?JumpRoute
    {
        if ($fromSolarSystemId === $toSolarSystemId) {
            return new JumpRoute(self::JUMPS_WITHIN_A_SYSTEM, false);
        }

        $stargateJumps = $this->stargateJumpsFrom($fromSolarSystemId)[$toSolarSystemId] ?? null;
        $allianceId = $user->getMainCharacter()?->getAllianceId();
        if (null === $allianceId) {
            return null === $stargateJumps ? null : new JumpRoute($stargateJumps, false);
        }

        $jumpsWithGates = $this->jumpsWithGatesFrom($allianceId, $fromSolarSystemId)[$toSolarSystemId] ?? null;
        if (null === $jumpsWithGates) {
            return null;
        }

        return new JumpRoute($jumpsWithGates, null === $stargateJumps || $jumpsWithGates < $stargateJumps);
    }

    /**
     * @return array<int, array<int>>
     */
    public function adjacencyListFor(User $user, bool $withGates): array
    {
        $allianceId = $user->getMainCharacter()?->getAllianceId();
        if (!$withGates || null === $allianceId) {
            return $this->stargateAdjacencyList();
        }

        return $this->adjacencyListWithGates($allianceId);
    }

    /**
     * @return array<int, int>
     */
    private function stargateJumpsFrom(int $originSolarSystemId): array
    {
        return $this->stargateJumpsByOriginId[$originSolarSystemId] ??= ShortestJumps::from($this->stargateAdjacencyList(), $originSolarSystemId);
    }

    /**
     * @return array<int, int>
     */
    private function jumpsWithGatesFrom(int $allianceId, int $originSolarSystemId): array
    {
        return $this->jumpsByAllianceAndOriginId[$allianceId.':'.$originSolarSystemId] ??= ShortestJumps::from(
            $this->adjacencyListWithGates($allianceId),
            $originSolarSystemId,
        );
    }

    /**
     * @return array<int, array<int>>
     */
    private function adjacencyListWithGates(int $allianceId): array
    {
        if (isset($this->adjacencyListByAllianceId[$allianceId])) {
            return $this->adjacencyListByAllianceId[$allianceId];
        }

        $adjacencyList = $this->stargateAdjacencyList();
        $gateAdjacencyList = $this->gateRepository->getAdjacencyList($allianceId, $this->clock->now()->modify(self::GATE_FRESHNESS_LIMIT));
        foreach ($gateAdjacencyList as $solarSystemId => $gateNeighborIds) {
            $adjacencyList[$solarSystemId] = [...($adjacencyList[$solarSystemId] ?? []), ...$gateNeighborIds];
        }

        return $this->adjacencyListByAllianceId[$allianceId] = $adjacencyList;
    }

    /**
     * @return array<int, array<int>>
     */
    private function stargateAdjacencyList(): array
    {
        return $this->stargateAdjacencyList ??= $this->stargateRepository->getAdjacencyList();
    }
}
