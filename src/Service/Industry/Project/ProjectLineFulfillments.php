<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;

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
        private ?StockNettedLines $nettedLines = null,
    ) {
    }

    public static function none(): self
    {
        return new self(ContainerStockState::None);
    }

    public function requiredOf(IndustryProjectBomLine $line): int
    {
        return null === $this->nettedLines ? $line->getRequiredQuantity() : $this->nettedLines->requiredOf($line);
    }

    public function runsOf(IndustryProjectBomLine $line): ?int
    {
        return null === $this->nettedLines ? $line->getRuns() : $this->nettedLines->runsOf($line);
    }

    public function fulfilledOf(IndustryProjectBomLine $line): int
    {
        $containerQuantity = $this->containerQuantityOf($line);
        if (null === $containerQuantity) {
            return $line->getFulfilledQuantity();
        }

        $consumedQuantity = \array_key_exists($line->getTypeId(), $this->consumedQuantitiesByTypeId) ? $this->consumedQuantitiesByTypeId[$line->getTypeId()] : 0;

        return max($line->getFulfilledQuantity(), min($containerQuantity + $consumedQuantity, $this->requiredOf($line)));
    }

    public function missingPurchasedQuantityOf(IndustryProjectBomLine $line): ?int
    {
        $containerQuantity = $this->containerQuantityOf($line);
        if (null === $containerQuantity) {
            return null;
        }

        $purchasedQuantity = 0;
        foreach ($line->getPurchases() as $purchase) {
            if ($purchase->getQuantity() > 0) {
                $purchasedQuantity += $purchase->getQuantity();
            }
        }

        return max(0, $purchasedQuantity - $containerQuantity);
    }

    public function remainingOf(IndustryProjectBomLine $line): int
    {
        return max(0, $this->requiredOf($line) - $this->fulfilledOf($line));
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

        return \array_key_exists($line->getTypeId(), $this->containerQuantitiesByTypeId) ? $this->containerQuantitiesByTypeId[$line->getTypeId()] : 0;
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
