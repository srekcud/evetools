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
        if (empty($orders) || $quantity <= 0) {
            return null;
        }

        $totalCost = 0.0;
        $coveredQuantity = 0;
        $ordersUsed = 0;

        foreach ($orders as $order) {
            $remaining = $quantity - $coveredQuantity;

            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, $order['volume']);
            $totalCost += $take * $order['price'];
            $coveredQuantity += $take;
            $ordersUsed++;
        }

        if ($coveredQuantity === 0) {
            return null;
        }

        return [
            'weightedPrice' => $totalCost / $coveredQuantity,
            'coverage' => min(1.0, (float) $coveredQuantity / (float) $quantity),
            'ordersUsed' => $ordersUsed,
        ];
    }

    /**
     * @param list<array{price: float, volume: int}> $orders sorted by price ascending (cheapest first)
     */
    public function percentilePrice(array $orders, float $percentile): ?float
    {
        if (empty($orders) || $percentile <= 0.0) {
            return null;
        }

        $totalVolume = 0;
        foreach ($orders as $order) {
            $totalVolume += $order['volume'];
        }

        if ($totalVolume === 0) {
            return null;
        }

        $targetVolume = $totalVolume * min($percentile, 1.0);

        if ($targetVolume < 1.0) {
            return $orders[0]['price'];
        }

        $accumulatedVolume = 0.0;
        $weightedCost = 0.0;

        foreach ($orders as $order) {
            $remaining = $targetVolume - $accumulatedVolume;

            if ($remaining <= 0.0) {
                break;
            }

            $take = min($remaining, (float) $order['volume']);
            $weightedCost += $take * $order['price'];
            $accumulatedVolume += $take;
        }

        if ($accumulatedVolume <= 0.0) {
            return null;
        }

        return $weightedCost / $accumulatedVolume;
    }
}
