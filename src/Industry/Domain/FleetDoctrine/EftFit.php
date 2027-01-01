<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final readonly class EftFit
{
    /**
     * @param list<EftLine> $lines
     */
    public function __construct(
        public string $hullName,
        public string $name,
        public string $text,
        public array $lines,
    ) {
    }
}
