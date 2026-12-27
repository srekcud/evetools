<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class ReprocessableOre
{
    /**
     * @param array<int, int> $mineralQuantitiesPerLot minerals of one reprocessing lot at a yield of 1, by mineral typeId
     */
    public function __construct(
        public int $typeId,
        public string $typeName,
        public int $lotSize,
        public int $oreProcessingSkillTypeId,
        public array $mineralQuantitiesPerLot,
    ) {
    }
}
