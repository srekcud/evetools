<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class PriceComparison
{
    /**
     * @param array<int, float|null> $jitaPrices
     * @param array<int, float|null> $structurePrices
     */
    public function __construct(
        public array $jitaPrices,
        public bool $jitaFromCache,
        public ?\DateTimeImmutable $jitaLastSync,
        public array $structurePrices,
        public int $structureId,
        public string $structureName,
        public bool $structureAccessible,
        public bool $structureFromCache,
        public ?\DateTimeImmutable $structureLastSync,
    ) {
    }
}
