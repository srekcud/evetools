<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support;

final class LocatedQuantities
{
    /**
     * @param array<int, int> $quantitiesByTypeId
     *
     * @return array<int, array{total: int, locations: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>}>
     */
    public static function ofTotals(array $quantitiesByTypeId): array
    {
        return array_map(static fn (int $quantity): array => ['total' => $quantity, 'locations' => []], $quantitiesByTypeId);
    }
}
