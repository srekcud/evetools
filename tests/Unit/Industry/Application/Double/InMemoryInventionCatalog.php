<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;

/**
 * Invention data of the SDE by T2 product typeId. A product absent from it is not invented (T1, reaction...).
 */
final readonly class InMemoryInventionCatalog implements InventionCatalog
{
    /**
     * @param array<int, InventionRecipe>       $inventionsByT2Product
     * @param array<int, list<InventionRecipe>> $relicsByT2Product     every relic of a product, the default one first
     */
    public function __construct(private array $inventionsByT2Product = [], private array $relicsByT2Product = [])
    {
    }

    public function inventionOf(int $t2ProductTypeId, ?int $sourceBlueprintTypeId = null): ?InventionRecipe
    {
        if (null === $sourceBlueprintTypeId) {
            return $this->inventionsByT2Product[$t2ProductTypeId] ?? ($this->relicsByT2Product[$t2ProductTypeId][0] ?? null);
        }

        foreach ($this->relicsByT2Product[$t2ProductTypeId] ?? [] as $relic) {
            if ($relic->t1BlueprintTypeId === $sourceBlueprintTypeId) {
                return $relic;
            }
        }

        throw new \InvalidArgumentException(\sprintf('Blueprint %d is not a relic of product %d.', $sourceBlueprintTypeId, $t2ProductTypeId));
    }

    public function relicsOf(int $t2ProductTypeId): array
    {
        return $this->relicsByT2Product[$t2ProductTypeId] ?? [];
    }

    public function preload(array $t2ProductTypeIds): void
    {
    }
}
