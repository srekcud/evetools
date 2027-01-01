<?php

declare(strict_types=1);

namespace App\Service\Sync;

final readonly class CorporationStructureSnapshot
{
    /**
     * @param list<string> $offlineServiceNames
     */
    public function __construct(
        public int $structureId,
        public ?string $name,
        public ?int $typeId,
        public ?int $systemId,
        public ?string $state,
        public ?\DateTimeImmutable $fuelExpiresAt,
        public array $offlineServiceNames,
    ) {
    }
}
