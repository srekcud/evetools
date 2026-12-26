<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Industry\Application\JumpDistances;
use App\Repository\Sde\MapSolarSystemJumpRepository;
use App\Service\Intel\ShortestJumps;
use Symfony\Contracts\Service\ResetInterface;

final class SdeJumpDistances implements JumpDistances, ResetInterface
{
    private const int JUMPS_WITHIN_A_SYSTEM = 0;

    /** @var array<int, array<int>>|null */
    private ?array $adjacencyList = null;

    /** @var array<int, array<int, int>> jumps to every reachable system, by origin system */
    private array $jumpsBySourceSystemId = [];

    public function __construct(private readonly MapSolarSystemJumpRepository $jumpRepository, private readonly SdeReadCache $sdeReads = new UncachedSdeReads())
    {
    }

    public function reset(): void
    {
        $this->adjacencyList = null;
        $this->jumpsBySourceSystemId = [];
    }

    public function jumpsBetween(int $fromSolarSystemId, int $toSolarSystemId): ?int
    {
        if ($fromSolarSystemId === $toSolarSystemId) {
            return self::JUMPS_WITHIN_A_SYSTEM;
        }

        return ($this->jumpsBySourceSystemId[$fromSolarSystemId] ??= $this->jumpsFrom($fromSolarSystemId))[$toSolarSystemId] ?? null;
    }

    /**
     * @return array<int, int>
     */
    private function jumpsFrom(int $fromSolarSystemId): array
    {
        $this->adjacencyList ??= $this->sdeReads->remember('jumps.adjacency', fn (): array => $this->jumpRepository->getAdjacencyList());
        if (!\array_key_exists($fromSolarSystemId, $this->adjacencyList)) {
            return [];
        }

        return ShortestJumps::from($this->adjacencyList, $fromSolarSystemId);
    }
}
