<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final class ExpectedSaleMarket
{
    public const int SLOW_SALE_DAYS_THRESHOLD = 14;
    public const int SLOW_SALE_JITA_RATIO = 3;

    public static function sellsOnJita(SellForecast $forecast): bool
    {
        if (null === $forecast->sellStructure) {
            return true;
        }

        if (null === $forecast->jitaNetRevenue) {
            return false;
        }

        $structureDays = self::longestDaysToSell(array_map(static fn (ForecastedProduct $product): ?float => $product->structure?->daysToSell, $forecast->products));
        $jitaDays = self::longestDaysToSell(array_map(static fn (ForecastedProduct $product): ?float => $product->jita->daysToSell, $forecast->products));

        if (null === $structureDays || null === $jitaDays || $structureDays <= self::SLOW_SALE_DAYS_THRESHOLD) {
            return false;
        }

        return $structureDays > self::SLOW_SALE_JITA_RATIO * $jitaDays;
    }

    public static function netRevenueOf(SellForecast $forecast): ?float
    {
        $sellsOnJita = self::sellsOnJita($forecast);
        $netRevenue = $sellsOnJita ? $forecast->jitaNetRevenue : $forecast->structureNetRevenue;
        $transportCost = $sellsOnJita ? $forecast->jitaTransportCost : $forecast->structureTransportCost;

        return null === $netRevenue || null === $transportCost ? null : $netRevenue - $transportCost;
    }

    /**
     * @param list<?float> $days
     */
    private static function longestDaysToSell(array $days): ?float
    {
        $known = array_filter($days, static fn (?float $value): bool => null !== $value);

        return [] === $known ? null : max($known);
    }
}
