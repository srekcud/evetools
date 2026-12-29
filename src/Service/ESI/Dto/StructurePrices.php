<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class StructurePrices
{
    /**
     * @param array<int, float|null> $prices
     */
    public function __construct(
        public array $prices,
        public bool $accessible,
        public bool $fromCache,
    ) {
    }
}
