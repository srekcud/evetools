<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class PlannedBomLine
{
    public function __construct(
        public string $key,
        public string $typeName,
        public int $runs,
        public int $requiredQuantity,
    ) {
    }
}
