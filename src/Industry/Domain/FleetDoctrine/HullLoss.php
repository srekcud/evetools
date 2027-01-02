<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final readonly class HullLoss
{
    /**
     * @param list<string> $doctrineNames
     */
    public function __construct(
        public int $hullTypeId,
        public int $losses,
        public array $doctrineNames,
    ) {
    }

    public function isInDoctrine(): bool
    {
        return [] !== $this->doctrineNames;
    }
}
