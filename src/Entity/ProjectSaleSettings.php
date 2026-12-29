<?php

declare(strict_types=1);

namespace App\Entity;

final class ProjectSaleSettings
{
    public const float MAXIMUM_PERCENT = 100.0;

    private function __construct()
    {
    }

    public static function unset(): self
    {
        return new self();
    }

    public function withFees(?float $brokerFeePercent, ?float $salesTaxPercent): self
    {
        return $this;
    }

    public function sellingAt(int $structureId, string $structureName): self
    {
        return $this;
    }

    public function sellingNowhere(): self
    {
        return $this;
    }

    public function getSellStructureId(): ?int
    {
        return null;
    }

    public function getSellStructureName(): ?string
    {
        return null;
    }

    public function getBrokerFeePercent(): ?float
    {
        return null;
    }

    public function getSalesTaxPercent(): ?float
    {
        return null;
    }
}
