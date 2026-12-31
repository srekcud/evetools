<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Industry\Application\PlannedProduction;

final readonly class ProjectLineFulfillments
{
    private const float FULL_PERCENT = 100.0;

    /**
     * @param array<int, int> $containerQuantitiesByTypeId
     * @param array<int, int> $consumedQuantitiesByTypeId
     */
    public function __construct(
        private ContainerStockState $state,
        private array $containerQuantitiesByTypeId = [],
        private array $consumedQuantitiesByTypeId = [],
        private StockNettedLines $nettedLines = new StockNettedLines(),
        private bool $consumptionUnknown = false,
    ) {
    }

    public static function ofUnknownConsumption(): self
    {
        return new self(ContainerStockState::Unknown, consumptionUnknown: true);
    }

    public static function none(): self
    {
        return new self(ContainerStockState::None);
    }

    public function nettedProduction(): ?PlannedProduction
    {
        return $this->nettedLines->nettedProduction();
    }

    /**
     * @return array<int, int>
     */
    public function containerQuantitiesByTypeId(): array
    {
        return ContainerStockState::Known === $this->state ? $this->containerQuantitiesByTypeId : [];
    }

    public function requiredOf(IndustryProjectBomLine $line): int
    {
        return $this->nettedLines->requiredOf($line);
    }

    public function runsOf(IndustryProjectBomLine $line): ?int
    {
        return $this->nettedLines->runsOf($line);
    }

    public function fulfilledOf(IndustryProjectBomLine $line): int
    {
        if (!$line->isPurchasable()) {
            return $line->getFulfilledQuantity();
        }

        $containerQuantity = $this->containerQuantityOf($line);
        $consumedQuantity = QuantitiesByTypeId::quantityOf($this->consumedQuantitiesByTypeId, $line->getTypeId());
        $stockQuantity = null === $containerQuantity ? $consumedQuantity : $containerQuantity + $consumedQuantity;

        return max($line->getFulfilledQuantity(), min($stockQuantity, $this->requiredOf($line)));
    }

    public function receivedQuantityOf(IndustryProjectBomLine $line): ?int
    {
        $containerQuantity = $this->containerQuantityOf($line);
        if (null === $containerQuantity) {
            return null;
        }

        return $containerQuantity + QuantitiesByTypeId::quantityOf($this->consumedQuantitiesByTypeId, $line->getTypeId());
    }

    public function missingPurchasedQuantityOf(IndustryProjectBomLine $line): ?int
    {
        $receivedQuantity = $this->receivedQuantityOf($line);
        if (null === $receivedQuantity) {
            return null;
        }

        $purchasedQuantity = 0;
        foreach ($line->getPurchases() as $purchase) {
            if ($purchase->getQuantity() > 0) {
                $purchasedQuantity += $purchase->getQuantity();
            }
        }

        return max(0, $purchasedQuantity - $receivedQuantity);
    }

    public function remainingOf(IndustryProjectBomLine $line): int
    {
        return max(0, $this->requiredOf($line) - $this->fulfilledOf($line));
    }

    public function sourceableQuantityOf(IndustryProjectBomLine $line): ?int
    {
        $remainingQuantity = $this->remainingOf($line);

        return $this->consumptionUnknown && !$line->isJob() && $remainingQuantity > 0 ? null : $remainingQuantity;
    }

    public function isConsumptionUnknown(): bool
    {
        return $this->consumptionUnknown;
    }

    public function percentOf(IndustryProjectBomLine $line): float
    {
        $requiredQuantity = $this->requiredOf($line);
        if ($requiredQuantity <= 0) {
            return self::FULL_PERCENT;
        }

        return min(self::FULL_PERCENT, ($this->fulfilledOf($line) / $requiredQuantity) * self::FULL_PERCENT);
    }

    public function isFulfilled(IndustryProjectBomLine $line): bool
    {
        return $this->fulfilledOf($line) >= $this->requiredOf($line);
    }

    public function containerQuantityOf(IndustryProjectBomLine $line): ?int
    {
        if (!$line->isPurchasable() || ContainerStockState::Known !== $this->state) {
            return null;
        }

        return QuantitiesByTypeId::quantityOf($this->containerQuantitiesByTypeId, $line->getTypeId());
    }

    public function state(): ContainerStockState
    {
        return $this->state;
    }

    public function isKnown(): bool
    {
        return ContainerStockState::Known === $this->state;
    }

    public function stateOf(IndustryProjectBomLine $line): ContainerStockState
    {
        return $line->isPurchasable() ? $this->state : ContainerStockState::None;
    }
}
