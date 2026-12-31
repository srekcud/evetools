<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Service\Industry\Project\DistributionResult;
use App\Service\Industry\Project\ForecastedProduct;
use App\Service\Industry\Project\SellForecast;
use App\Service\Industry\Project\SellStructure;
use App\Service\Industry\Project\ViewerProfitShare;
use App\Service\Industry\SellMarkets\SellMarketRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ViewerProfitShare::class)]
#[Group('issue-1801')]
final class ViewerProfitShareExpectedMarketTest extends TestCase
{
    private const float STRUCTURE_NET_REVENUE = 9_000_000.0;
    private const float JITA_NET_REVENUE = 4_000_000.0;
    private const float REMAINING_COST = 600_000.0;
    private const float ENGAGED_COST = 1_400_000.0;

    public function testForecastRestsOnJitaWhenTheSellStructureTakesMoreThanThreeTimesLonger(): void
    {
        $profit = ViewerProfitShare::forecastOf($this->distribution(), $this->forecastOf(450.0, 12.0, self::STRUCTURE_NET_REVENUE));

        self::assertSame(['amount' => 2_000_000.0, 'status' => 'forecast'], $profit);
    }

    public function testForecastRestsOnTheSellStructureWhenItSellsInReasonableTime(): void
    {
        $profit = ViewerProfitShare::forecastOf($this->distribution(), $this->forecastOf(30.0, 40.0, self::STRUCTURE_NET_REVENUE));

        self::assertSame(['amount' => 7_000_000.0, 'status' => 'forecast'], $profit);
    }

    public function testForecastAtExactlyThreeTimesJitaStaysOnTheSellStructure(): void
    {
        $profit = ViewerProfitShare::forecastOf($this->distribution(), $this->forecastOf(36.0, 12.0, self::STRUCTURE_NET_REVENUE));

        self::assertSame(['amount' => 7_000_000.0, 'status' => 'forecast'], $profit);
    }

    public function testForecastIsUnknownWhenTheRetainedSellStructureHasNoRevenueInsteadOfFallingBackOnJita(): void
    {
        $profit = ViewerProfitShare::forecastOf($this->distribution(), $this->forecastOf(30.0, 40.0, null));

        self::assertSame(['amount' => null, 'status' => 'awaiting_sales'], $profit);
    }

    public function testForecastOfAProjectWithoutSellStructureStaysOnJita(): void
    {
        $forecast = new SellForecast(null, [], null, self::JITA_NET_REVENUE, 0, 0, self::REMAINING_COST, jitaTransportCost: 0.0);

        self::assertSame(['amount' => 2_000_000.0, 'status' => 'forecast'], ViewerProfitShare::forecastOf($this->distribution(), $forecast));
    }

    private function distribution(): DistributionResult
    {
        return new DistributionResult(0.0, null, null, null, self::ENGAGED_COST, null, [], true);
    }

    private function forecastOf(float $structureDays, float $jitaDays, ?float $structureNetRevenue): SellForecast
    {
        $product = new ForecastedProduct(
            2185,
            'Hammerhead II',
            10,
            $this->rowOf('capital', $structureDays),
            $this->rowOf('jita', $jitaDays),
            0.0,
            0.0,
        );

        return new SellForecast(new SellStructure(1, 'Sell structure'), [$product], $structureNetRevenue, self::JITA_NET_REVENUE, 0, 0, self::REMAINING_COST, structureTransportCost: 0.0, jitaTransportCost: 0.0);
    }

    private function rowOf(string $key, float $days): SellMarketRow
    {
        return new SellMarketRow($key, $key, 1_000.0, 100.0, 10.0, 'daily', 0.05, 950.0, $days);
    }
}
