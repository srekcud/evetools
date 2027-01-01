<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class MaterialOverhead
{
    public function __construct(
        public int $typeId,
        public int $extraQuantity,
        public int $bomQuantity,
    ) {
    }

    /**
     * @param array<int, int> $bomQuantities
     * @param array<int, int> $splitQuantities
     *
     * @return list<self>
     */
    public static function between(array $bomQuantities, array $splitQuantities): array
    {
        return [];
    }
}
