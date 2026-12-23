<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Cost;

final class StructureCostMemory
{
    /** @var array<string, Cost> */
    private array $materialCosts = [];

    /** @var array<string, Cost> */
    private array $estimatedItemValues = [];

    /**
     * @param \Closure(): Cost $compute
     */
    public function materialCostOf(string $key, \Closure $compute): Cost
    {
        return $this->materialCosts[$key] ??= $compute();
    }

    /**
     * @param \Closure(): Cost $compute
     */
    public function estimatedItemValueOf(string $key, \Closure $compute): Cost
    {
        return $this->estimatedItemValues[$key] ??= $compute();
    }
}
