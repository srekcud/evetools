<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface ReprocessableOres
{
    /**
     * @param list<int> $mineralTypeIds
     *
     * @return list<ReprocessableOre>
     */
    public function yieldingAnyOf(array $mineralTypeIds): array;
}
