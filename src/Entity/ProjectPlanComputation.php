<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PlanStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectPlanComputation
{
    /**
     * @param array{requestId: string, workStations: array<string, string|null>, blacklistTypeIds: int[]|null, markets: array<int|string, string>}|null $pendingPlan
     */
    private function __construct(
        #[ORM\Column(type: 'string', length: 20, enumType: PlanStatus::class, options: ['default' => PlanStatus::Ready->value])]
        private PlanStatus $planStatus,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $planError,
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $pendingPlan,
    ) {
    }

    public static function ready(): self
    {
        return new self(PlanStatus::Ready, null, null);
    }

    /**
     * @param array<string, string|null> $workStations
     * @param int[]|null $blacklistTypeIds
     * @param array<int|string, string> $markets
     */
    public function requestedWith(string $requestId, array $workStations, ?array $blacklistTypeIds, array $markets): self
    {
        return new self(PlanStatus::Computing, null, [
            'requestId' => $requestId,
            'workStations' => array_replace($this->getPendingWorkStations(), $workStations),
            'blacklistTypeIds' => $blacklistTypeIds ?? $this->getPendingBlacklistTypeIds(),
            'markets' => array_replace($this->getPendingMarkets(), $markets),
        ]);
    }

    public function failed(?string $error): self
    {
        return new self(PlanStatus::Failed, $error, null);
    }

    public function isComputing(): bool
    {
        return PlanStatus::Computing === $this->planStatus;
    }

    public function isAwaiting(string $requestId): bool
    {
        return $this->isComputing() && ($this->pendingPlan['requestId'] ?? null) === $requestId;
    }

    public function getStatus(): PlanStatus
    {
        return $this->planStatus;
    }

    public function getError(): ?string
    {
        return $this->planError;
    }

    /**
     * @return array<string, string|null>
     */
    public function getPendingWorkStations(): array
    {
        return $this->pendingPlan['workStations'] ?? [];
    }

    /**
     * @return int[]|null
     */
    public function getPendingBlacklistTypeIds(): ?array
    {
        return $this->pendingPlan['blacklistTypeIds'] ?? null;
    }

    /**
     * @return array<int|string, string>
     */
    public function getPendingMarkets(): array
    {
        return $this->pendingPlan['markets'] ?? [];
    }
}
