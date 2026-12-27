<?php

declare(strict_types=1);

namespace App\Industry\Domain\OreMix;

final class OreMixSolver
{
    private const float LOT_ROUNDING_EPSILON = 1e-6;
    private const int MAX_REPAIR_LOTS = 1000;

    /**
     * @param list<OreLot>      $ores
     * @param list<MineralNeed> $needs
     */
    public function solve(array $ores, array $needs): ?OreMix
    {
        $quantityByMineral = [];
        $directCostByMineral = [];
        foreach ($needs as $need) {
            if ($need->quantity <= 0) {
                continue;
            }
            $quantityByMineral[$need->typeId] = $need->quantity;
            $directCostByMineral[$need->typeId] = $need->directUnitCost;
        }

        if ([] === $quantityByMineral) {
            return new OreMix([], [], [], 0.0);
        }

        $relaxedLots = $this->relaxedLots($ores, $quantityByMineral, $directCostByMineral);
        if (null === $relaxedLots) {
            return null;
        }

        $lots = [];
        foreach ($ores as $index => $ore) {
            $rounded = (int) ceil($relaxedLots[$index] - self::LOT_ROUNDING_EPSILON);
            if ($rounded > 0) {
                $lots[$index] = $rounded;
            }
        }

        $direct = [];
        foreach ($quantityByMineral as $mineralId => $quantity) {
            $shortfall = $quantity - $this->mineralOutput($ores, $lots, $mineralId);
            if ($shortfall <= 0) {
                continue;
            }
            if (null !== $directCostByMineral[$mineralId]) {
                $direct[$mineralId] = $shortfall;
                continue;
            }
            if (!$this->coverWithOres($ores, $lots, $mineralId, $quantity)) {
                return null;
            }
        }

        return $this->buildMix($ores, $lots, $direct, $quantityByMineral, $directCostByMineral);
    }

    /**
     * @param list<OreLot>          $ores
     * @param array<int, int>       $quantityByMineral
     * @param array<int, ?float>    $directCostByMineral
     *
     * @return array<int, float>|null
     */
    private function relaxedLots(array $ores, array $quantityByMineral, array $directCostByMineral): ?array
    {
        $mineralIds = array_keys($quantityByMineral);
        $objective = array_map(static fn (int $mineralId): float => (float) $quantityByMineral[$mineralId], $mineralIds);

        $constraints = [];
        $limits = [];
        foreach ($ores as $ore) {
            $row = [];
            foreach ($mineralIds as $mineralId) {
                $row[] = array_key_exists($mineralId, $ore->mineralsPerLot) ? $ore->mineralsPerLot[$mineralId] : 0.0;
            }
            $constraints[] = $row;
            $limits[] = $ore->costPerLot;
        }

        foreach ($mineralIds as $position => $mineralId) {
            $directCost = $directCostByMineral[$mineralId];
            if (null === $directCost) {
                continue;
            }
            $row = array_fill(0, count($mineralIds), 0.0);
            $row[$position] = 1.0;
            $constraints[] = $row;
            $limits[] = $directCost;
        }

        $multipliers = (new DenseSimplex())->maximize($objective, $constraints, $limits);
        if (null === $multipliers) {
            return null;
        }

        $lots = [];
        foreach (array_keys($ores) as $index) {
            $lots[$index] = $multipliers[$index];
        }

        return $lots;
    }

    /**
     * @param list<OreLot>    $ores
     * @param array<int, int> $lots
     */
    private function mineralOutput(array $ores, array $lots, int $mineralId): int
    {
        $output = 0;
        foreach ($lots as $index => $lotCount) {
            $perLot = $ores[$index]->mineralsPerLot;
            if (array_key_exists($mineralId, $perLot)) {
                $output += (int) floor($lotCount * $perLot[$mineralId]);
            }
        }

        return $output;
    }

    /**
     * @param list<OreLot>    $ores
     * @param array<int, int> $lots
     */
    private function coverWithOres(array $ores, array &$lots, int $mineralId, int $quantity): bool
    {
        $cheapest = $this->cheapestOreIndexFor($ores, $mineralId);
        if (null === $cheapest) {
            return false;
        }

        for ($added = 0; $added < self::MAX_REPAIR_LOTS; ++$added) {
            if ($this->mineralOutput($ores, $lots, $mineralId) >= $quantity) {
                return true;
            }
            $lots[$cheapest] = ($lots[$cheapest] ?? 0) + 1;
        }

        return $this->mineralOutput($ores, $lots, $mineralId) >= $quantity;
    }

    /**
     * @param list<OreLot> $ores
     */
    private function cheapestOreIndexFor(array $ores, int $mineralId): ?int
    {
        $cheapest = null;
        $cheapestUnitCost = 0.0;
        foreach ($ores as $index => $ore) {
            if (!array_key_exists($mineralId, $ore->mineralsPerLot) || $ore->mineralsPerLot[$mineralId] <= 0.0) {
                continue;
            }
            $unitCost = $ore->costPerLot / $ore->mineralsPerLot[$mineralId];
            if (null === $cheapest || $unitCost < $cheapestUnitCost) {
                $cheapest = $index;
                $cheapestUnitCost = $unitCost;
            }
        }

        return $cheapest;
    }

    /**
     * @param list<OreLot>       $ores
     * @param array<int, int>    $lots
     * @param array<int, int>    $direct
     * @param array<int, int>    $quantityByMineral
     * @param array<int, ?float> $directCostByMineral
     */
    private function buildMix(array $ores, array $lots, array $direct, array $quantityByMineral, array $directCostByMineral): OreMix
    {
        $lotsByOreTypeId = [];
        $totalCost = 0.0;
        foreach ($lots as $index => $lotCount) {
            $lotsByOreTypeId[$ores[$index]->oreTypeId] = $lotCount;
            $totalCost += $lotCount * $ores[$index]->costPerLot;
        }

        $surplus = [];
        foreach ($quantityByMineral as $mineralId => $quantity) {
            $directQuantity = array_key_exists($mineralId, $direct) ? $direct[$mineralId] : 0;
            $excess = $this->mineralOutput($ores, $lots, $mineralId) + $directQuantity - $quantity;
            if ($excess < 0) {
                throw new \LogicException(sprintf('Mineral %d is not covered by the rounded mix.', $mineralId));
            }
            if ($excess > 0) {
                $surplus[$mineralId] = $excess;
            }
            if ($directQuantity > 0) {
                $directCost = $directCostByMineral[$mineralId];
                if (null === $directCost) {
                    throw new \LogicException(sprintf('Mineral %d has no direct purchase price.', $mineralId));
                }
                $totalCost += $directQuantity * $directCost;
            }
        }

        return new OreMix($lotsByOreTypeId, $direct, $surplus, $totalCost);
    }
}
