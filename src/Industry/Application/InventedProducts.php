<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface InventedProducts
{
    /**
     * @param list<int> $productTypeIds
     *
     * @return array<int, true> the products invented from a blueprint copy or a relic
     */
    public function among(array $productTypeIds): array;

    public function contains(int $productTypeId): bool;
}
