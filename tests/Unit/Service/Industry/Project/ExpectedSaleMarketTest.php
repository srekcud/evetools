<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Service\Industry\Project\ExpectedSaleMarket;
use App\Service\Industry\Project\ForecastedProduct;
use App\Service\Industry\Project\SellForecast;
use App\Service\Industry\Project\SellStructure;
use App\Service\Industry\SellMarkets\SellMarketRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExpectedSaleMarket::class)]
#[Group('issue-1801')]
final class ExpectedSaleMarketTest extends TestCase
{
    private const float STRUCTURE_NET_REVENUE = 19_880_000_000.0;
    private const float JITA_NET_REVENUE = 19_330_000_000.0;
    private const string FRONT_RULE_FILE = __DIR__.'/../../../../../frontend/src/components/group-industry/projectIskBand.ts';

    public function testTheFloorAndTheRatioAreTheOnesOfTheFrontRule(): void
    {
        $front = (string) file_get_contents(self::FRONT_RULE_FILE);

        self::assertSame(1, preg_match('/export const SLOW_SALE_DAYS_THRESHOLD = (\d+)/', $front, $floor));
        self::assertSame(1, preg_match('/export const SLOW_SALE_JITA_RATIO = (\d+)/', $front, $ratio));
        self::assertSame(ExpectedSaleMarket::SLOW_SALE_DAYS_THRESHOLD, (int) $floor[1]);
        self::assertSame(ExpectedSaleMarket::SLOW_SALE_JITA_RATIO, (int) $ratio[1]);
        self::assertSame(14, ExpectedSaleMarket::SLOW_SALE_DAYS_THRESHOLD);
        self::assertSame(3, ExpectedSaleMarket::SLOW_SALE_JITA_RATIO);
    }

    /**
     * @return iterable<string, array{0: list<array{0: ?float, 1: ?float}>, 1: ?float, 2: bool}>
     */
    public static function marketChoices(): iterable
    {
        yield 'structure 450 days, Jita 12 days' => [[[450.0, 12.0]], self::JITA_NET_REVENUE, true];
        yield 'structure 40 days, Jita 12 days' => [[[40.0, 12.0]], self::JITA_NET_REVENUE, true];
        yield 'structure exactly 3 times Jita' => [[[36.0, 12.0]], self::JITA_NET_REVENUE, false];
        yield 'structure faster than Jita' => [[[30.0, 40.0]], self::JITA_NET_REVENUE, false];
        yield 'structure under the 14 days floor' => [[[6.0, 1.0]], self::JITA_NET_REVENUE, false];
        yield 'structure exactly at the floor' => [[[14.0, 1.0]], self::JITA_NET_REVENUE, false];
        yield 'Jita days unknown' => [[[450.0, null]], self::JITA_NET_REVENUE, false];
        yield 'structure days unknown' => [[[null, 12.0]], self::JITA_NET_REVENUE, false];
        yield 'Jita net revenue unknown' => [[[450.0, 12.0]], null, false];
        yield 'the longest delay of each market decides' => [[[5.0, 2.0], [450.0, 12.0]], self::JITA_NET_REVENUE, true];
        yield 'an unknown delay is ignored when another is known' => [[[null, null], [450.0, 12.0]], self::JITA_NET_REVENUE, true];
    }

    #[Group('issue-2159')]
    public function testNetRevenueOfTheJitaMarketIsAfterItsTransport(): void
    {
        $forecast = $this->forecastWithTransport([[450.0, 12.0]], structureTransportCost: 1_000_000.0, jitaTransportCost: 168_000_000.0);

        self::assertSame(self::JITA_NET_REVENUE - 168_000_000.0, ExpectedSaleMarket::netRevenueOf($forecast));
    }

    #[Group('issue-2159')]
    public function testNetRevenueOfTheStructureMarketIsAfterItsTransport(): void
    {
        $forecast = $this->forecastWithTransport([[30.0, 40.0]], structureTransportCost: 1_000_000.0, jitaTransportCost: 168_000_000.0);

        self::assertSame(self::STRUCTURE_NET_REVENUE - 1_000_000.0, ExpectedSaleMarket::netRevenueOf($forecast));
    }

    #[Group('issue-2159')]
    public function testNetRevenueIsUnknownWhenTheTransportOfTheRetainedMarketIsUnknown(): void
    {
        $forecast = $this->forecastWithTransport([[450.0, 12.0]], structureTransportCost: 0.0, jitaTransportCost: null);

        self::assertNull(ExpectedSaleMarket::netRevenueOf($forecast));
    }

    /**
     * @param list<array{0: ?float, 1: ?float}> $daysByProduct
     */
    #[DataProvider('marketChoices')]
    public function testAStructureMoreThanThreeTimesSlowerThanJitaGivesWayToJita(array $daysByProduct, ?float $jitaNetRevenue, bool $expectedOnJita): void
    {
        $forecast = $this->forecastWithStructure($daysByProduct, $jitaNetRevenue);

        self::assertSame($expectedOnJita, ExpectedSaleMarket::sellsOnJita($forecast));
    }

    public function testNetRevenueIsTheJitaOneWhenTheStructureIsTooSlow(): void
    {
        $forecast = $this->forecastWithStructure([[450.0, 12.0]], self::JITA_NET_REVENUE);

        self::assertSame(self::JITA_NET_REVENUE, ExpectedSaleMarket::netRevenueOf($forecast));
    }

    public function testNetRevenueIsTheStructureOneWhenItSellsInReasonableTime(): void
    {
        $forecast = $this->forecastWithStructure([[30.0, 40.0]], self::JITA_NET_REVENUE);

        self::assertSame(self::STRUCTURE_NET_REVENUE, ExpectedSaleMarket::netRevenueOf($forecast));
    }

    public function testNetRevenueIsUnknownWhenTheRetainedStructureHasNoRevenueAndNeverFallsBackOnJita(): void
    {
        $forecast = $this->forecastWithStructure([[30.0, 40.0]], self::JITA_NET_REVENUE, null);

        self::assertNull(ExpectedSaleMarket::netRevenueOf($forecast));
    }

    public function testAProjectWithoutSellStructureSellsOnJita(): void
    {
        $forecast = new SellForecast(null, [$this->productOf(null, 12.0, false)], null, self::JITA_NET_REVENUE, 0, 0, jitaTransportCost: 0.0);

        self::assertTrue(ExpectedSaleMarket::sellsOnJita($forecast));
        self::assertSame(self::JITA_NET_REVENUE, ExpectedSaleMarket::netRevenueOf($forecast));
    }

    /**
     * @param list<array{0: ?float, 1: ?float}> $daysByProduct
     */
    private function forecastWithStructure(array $daysByProduct, ?float $jitaNetRevenue, ?float $structureNetRevenue = self::STRUCTURE_NET_REVENUE): SellForecast
    {
        $products = array_map(
            fn (array $days): ForecastedProduct => $this->productOf($days[0], $days[1]),
            $daysByProduct,
        );

        return new SellForecast(new SellStructure(1, 'Sell structure'), $products, $structureNetRevenue, $jitaNetRevenue, 0, 0, structureTransportCost: 0.0, jitaTransportCost: 0.0);
    }

    /**
     * @param list<array{0: ?float, 1: ?float}> $daysByProduct
     */
    private function forecastWithTransport(array $daysByProduct, ?float $structureTransportCost, ?float $jitaTransportCost): SellForecast
    {
        $products = array_map(fn (array $days): ForecastedProduct => $this->productOf($days[0], $days[1]), $daysByProduct);

        return new SellForecast(new SellStructure(1, 'Sell structure'), $products, self::STRUCTURE_NET_REVENUE, self::JITA_NET_REVENUE, 0, 0, structureTransportCost: $structureTransportCost, jitaTransportCost: $jitaTransportCost);
    }

    private function productOf(?float $structureDays, ?float $jitaDays, bool $withStructure = true): ForecastedProduct
    {
        return new ForecastedProduct(
            2185,
            'Hammerhead II',
            10,
            $withStructure ? $this->rowOf('capital', $structureDays) : null,
            $this->rowOf('jita', $jitaDays),
            0.0,
            0.0,
        );
    }

    private function rowOf(string $key, ?float $days): SellMarketRow
    {
        return new SellMarketRow($key, $key, 1_000.0, 100.0, 10.0, 'daily', 0.05, 950.0, $days);
    }
}
