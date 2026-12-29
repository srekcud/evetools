<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PlanStatus;

final class ProjectPlanComputation
{
    private function __construct()
    {
    }

    public static function ready(): self
    {
        return new self();
    }

    /**
     * @param array<string, string|null> $workStations
     * @param int[]|null $blacklistTypeIds
     * @param array<int|string, string> $markets
     */
    public function requestedWith(string $requestId, array $workStations, ?array $blacklistTypeIds, array $markets): self
    {
        return $this;
    }

    public function failed(?string $error): self
    {
        return $this;
    }

    public function isComputing(): bool
    {
        return false;
    }

    public function isAwaiting(string $requestId): bool
    {
        return false;
    }

    public function getStatus(): PlanStatus
    {
        return PlanStatus::Ready;
    }

    public function getError(): ?string
    {
        return null;
    }

    /**
     * @return array<string, string|null>
     */
    public function getPendingWorkStations(): array
    {
        return [];
    }

    /**
     * @return int[]|null
     */
    public function getPendingBlacklistTypeIds(): ?array
    {
        return null;
    }

    /**
     * @return array<int|string, string>
     */
    public function getPendingMarkets(): array
    {
        return [];
    }
}
