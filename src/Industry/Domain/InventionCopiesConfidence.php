<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class InventionCopiesConfidence
{
    public function __construct(
        public int $neededCopies,
        public float $chance,
        public int $attemptsForEightyPercent,
        public int $attemptsForNinetyPercent,
    ) {
    }
}
