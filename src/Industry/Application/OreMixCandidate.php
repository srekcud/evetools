<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;

final readonly class OreMixCandidate
{
    /**
     * @param array<int, float> $mineralsPerLot minerals of one reprocessing lot, yield applied, by mineral typeId
     */
    public function __construct(
        public ReprocessableOre $ore,
        public array $mineralsPerLot,
        public ActivityKind $consumedBy,
        public int $probeLots,
    ) {
    }
}
