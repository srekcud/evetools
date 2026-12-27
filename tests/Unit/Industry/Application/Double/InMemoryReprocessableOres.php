<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\ReprocessableOre;
use App\Industry\Application\ReprocessableOres;

final readonly class InMemoryReprocessableOres implements ReprocessableOres
{
    public function __construct(private array $ores)
    {
    }

    public function yieldingAnyOf(array $mineralTypeIds): array
    {
        return array_values(array_filter(
            $this->ores,
            static fn (ReprocessableOre $ore): bool => [] !== array_intersect($mineralTypeIds, array_keys($ore->mineralQuantitiesPerLot)),
        ));
    }
}
