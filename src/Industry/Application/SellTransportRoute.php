<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;

final readonly class SellTransportRoute
{
    public function __construct(
        private CourierHub $hub,
        private ?int $productsSolarSystemId,
        private ?int $sellStructureSolarSystemId,
    ) {
    }

    public function toSellStructure(float $cubicMeters): Cost
    {
        return $this->hub->bridgeCostOf($cubicMeters, $this->productsSolarSystemId, $this->sellStructureSolarSystemId);
    }

    public function toJita(float $cubicMeters): Cost
    {
        return $this->hub->transportCostOf($cubicMeters, $this->productsSolarSystemId);
    }
}
