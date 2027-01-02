<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class CharacterFittingItem
{
    public function __construct(
        public int $typeId,
        public string $flag,
        public int $quantity,
    ) {
    }
}
