<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class CharacterFitting
{
    /**
     * @param list<CharacterFittingItem> $items
     */
    public function __construct(
        public int $fittingId,
        public string $name,
        public int $shipTypeId,
        public array $items,
    ) {
    }
}
