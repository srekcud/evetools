<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Isk;

interface JitaSellPrices
{
    /**
     * @param list<int> $typeIds
     *
     * @return array<int, Isk> a type without Jita sell price is absent
     */
    public function sellPricesOf(array $typeIds): array;
}
