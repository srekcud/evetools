<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class InventionSkills
{
    public function __construct(
        public int $firstScience = 0,
        public int $secondScience = 0,
        public int $encryption = 0,
    ) {
    }
}
