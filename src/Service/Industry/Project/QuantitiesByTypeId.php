<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final class QuantitiesByTypeId
{
    private const int NO_QUANTITY = 0;

    /**
     * @param array<int, int> $quantitiesByTypeId
     */
    public static function quantityOf(array $quantitiesByTypeId, int $typeId): int
    {
        return \array_key_exists($typeId, $quantitiesByTypeId) ? $quantitiesByTypeId[$typeId] : self::NO_QUANTITY;
    }
}
