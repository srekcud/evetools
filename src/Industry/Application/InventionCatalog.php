<?php

declare(strict_types=1);

namespace App\Industry\Application;

/**
 * Invention data of the SDE, by T2 product (spec R8). Implemented outside the Application.
 */
interface InventionCatalog
{
    /**
     * Null when the product is not invented (T1, reaction...).
     */
    public function inventionOf(int $t2ProductTypeId, ?int $sourceBlueprintTypeId = null): ?InventionRecipe;

    /**
     * Every relic the product is invented from, the default one (highest runs) first; empty when it is not invented from a relic.
     *
     * @return list<InventionRecipe>
     */
    public function relicsOf(int $t2ProductTypeId): array;

    /**
     * Reads the invention data of many products at once, so that the next questions about them cost no query.
     *
     * @param list<int> $t2ProductTypeIds
     */
    public function preload(array $t2ProductTypeIds): void;
}
