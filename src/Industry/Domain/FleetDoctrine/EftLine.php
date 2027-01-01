<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final readonly class EftLine
{
    public function __construct(
        public string $name,
        public EftLineKind $kind,
        public int $quantity = 1,
    ) {
    }
}
