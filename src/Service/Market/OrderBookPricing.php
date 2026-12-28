<?php

declare(strict_types=1);

namespace App\Service\Market;

final readonly class OrderBookPricing
{
    public const float CHEAPEST_PERCENTILE = 0.05;

    /**
     * @param list<array{price: float, volume: int}> $orders sorted by price (best first)
     * @return array{weightedPrice: float, coverage: float, ordersUsed: int}|null
     */
    public function weightedPrice(array $orders, int $quantity): ?array
    {
        return null;
    }

    /**
     * @param list<array{price: float, volume: int}> $orders sorted by price ascending (cheapest first)
     */
    public function percentilePrice(array $orders, float $percentile): ?float
    {
        return null;
    }
}
