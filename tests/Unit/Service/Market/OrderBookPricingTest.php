<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Service\JitaMarketService;
use App\Service\Market\OrderBookPricing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderBookPricing::class)]
final class OrderBookPricingTest extends TestCase
{
    private OrderBookPricing $pricing;

    protected function setUp(): void
    {
        $this->pricing = new OrderBookPricing();
    }

    public function testCheapestPercentileIsFivePercentAndStaysReadableThroughTheFacade(): void
    {
        $this->assertSame(0.05, OrderBookPricing::CHEAPEST_PERCENTILE);
        $this->assertSame(OrderBookPricing::CHEAPEST_PERCENTILE, JitaMarketService::CHEAPEST_PERCENTILE);
    }

    public function testWeightedPriceStacksTheCheapestOrdersUntilTheQuantityIsCovered(): void
    {
        $weighted = $this->pricing->weightedPrice([$this->order(100.0, 5), $this->order(110.0, 5)], 8);

        $this->assertSame(['weightedPrice' => 103.75, 'coverage' => 1.0, 'ordersUsed' => 2], $weighted);
    }

    public function testCoverageIsTheShareOfTheQuantityTheOrderBookCanSupply(): void
    {
        $weighted = $this->pricing->weightedPrice([$this->order(100.0, 5)], 8);

        $this->assertSame(['weightedPrice' => 100.0, 'coverage' => 0.625, 'ordersUsed' => 1], $weighted);
    }

    public function testCoverageOfAQuantityFarBeyondTheOrderBookStaysFractional(): void
    {
        $weighted = $this->pricing->weightedPrice([$this->order(100.0, 5), $this->order(110.0, 5)], 100);

        $this->assertSame(['weightedPrice' => 105.0, 'coverage' => 0.1, 'ordersUsed' => 2], $weighted);
    }

    public function testWeightedPriceOfAnEmptyOrderBookIsNull(): void
    {
        $this->assertNull($this->pricing->weightedPrice([], 8));
    }

    public function testWeightedPriceOfAZeroQuantityIsNull(): void
    {
        $this->assertNull($this->pricing->weightedPrice([$this->order(100.0, 5)], 0));
    }

    public function testWeightedPriceOfANegativeQuantityIsNull(): void
    {
        $this->assertNull($this->pricing->weightedPrice([$this->order(100.0, 5)], -3));
    }

    public function testWeightedPriceOfOrdersWithoutVolumeIsNull(): void
    {
        $this->assertNull($this->pricing->weightedPrice([$this->order(100.0, 0), $this->order(110.0, 0)], 8));
    }

    public function testWeightedPriceStopsAtTheOrderThatCompletesTheQuantity(): void
    {
        $orders = [$this->order(100.0, 5), $this->order(110.0, 5), $this->order(120.0, 5)];

        $this->assertSame(['weightedPrice' => 100.0, 'coverage' => 1.0, 'ordersUsed' => 1], $this->pricing->weightedPrice($orders, 5));
        $this->assertSame(['weightedPrice' => 105.0, 'coverage' => 1.0, 'ordersUsed' => 2], $this->pricing->weightedPrice($orders, 10));
    }

    public function testWeightedPriceTakesOnlyTheRemainingVolumeOfTheLastOrder(): void
    {
        $orders = [$this->order(100.0, 5), $this->order(110.0, 5)];

        $this->assertSame(['weightedPrice' => 101.66666666666667, 'coverage' => 1.0, 'ordersUsed' => 2], $this->pricing->weightedPrice($orders, 6));
        $this->assertSame(['weightedPrice' => 102.85714285714286, 'coverage' => 1.0, 'ordersUsed' => 2], $this->pricing->weightedPrice($orders, 7));
    }

    public function testWeightedPriceSpansEveryOrderWhenTheQuantityNeedsThem(): void
    {
        $orders = [$this->order(10.0, 4), $this->order(20.0, 4), $this->order(40.0, 4)];

        $weighted = $this->pricing->weightedPrice($orders, 9);

        $this->assertSame(['weightedPrice' => 17.77777777777778, 'coverage' => 1.0, 'ordersUsed' => 3], $weighted);
    }

    public function testWeightedPriceKeepsTheOrderOfTheOrderBookInsteadOfSortingIt(): void
    {
        $weighted = $this->pricing->weightedPrice([$this->order(110.0, 5), $this->order(100.0, 5)], 5);

        $this->assertSame(['weightedPrice' => 110.0, 'coverage' => 1.0, 'ordersUsed' => 1], $weighted);
    }

    #[Group('issue-1932')]
    public function testWeightedPriceCountsAnOrderWithoutVolumeAsUsedCurrentlyIssue1932(): void
    {
        $weighted = $this->pricing->weightedPrice([$this->order(100.0, 0), $this->order(110.0, 5)], 3);

        $this->assertSame(['weightedPrice' => 110.0, 'coverage' => 1.0, 'ordersUsed' => 2], $weighted);
    }

    public function testPercentilePriceOfAnEmptyOrderBookIsNull(): void
    {
        $this->assertNull($this->pricing->percentilePrice([], 0.05));
    }

    public function testPercentilePriceOfAZeroPercentileIsNull(): void
    {
        $this->assertNull($this->pricing->percentilePrice([$this->order(10.0, 100)], 0.0));
    }

    public function testPercentilePriceOfANegativePercentileIsNull(): void
    {
        $this->assertNull($this->pricing->percentilePrice([$this->order(10.0, 100)], -0.1));
    }

    public function testPercentilePriceOfOrdersWithoutVolumeIsNull(): void
    {
        $this->assertNull($this->pricing->percentilePrice([$this->order(10.0, 0), $this->order(20.0, 0)], 0.05));
    }

    public function testPercentilePriceOfASingleOrderIsItsPrice(): void
    {
        $this->assertSame(10.0, $this->pricing->percentilePrice([$this->order(10.0, 100)], 0.05));
    }

    public function testPercentilePriceStaysOnTheCheapestOrderWhileItCoversTheTarget(): void
    {
        $orders = [$this->order(10.0, 100), $this->order(20.0, 200), $this->order(30.0, 700)];

        $this->assertSame(10.0, $this->pricing->percentilePrice($orders, 0.05));
        $this->assertSame(15.0, $this->pricing->percentilePrice($orders, 0.2));
        $this->assertSame(22.0, $this->pricing->percentilePrice($orders, 0.5));
    }

    public function testPercentilePriceFillsTheLastOrderPartially(): void
    {
        $orders = [$this->order(10.0, 10), $this->order(20.0, 10)];

        $this->assertSame(13.333333333333334, $this->pricing->percentilePrice($orders, 0.75));
        $this->assertSame(11.666666666666666, $this->pricing->percentilePrice($orders, 0.6));
        $this->assertSame(10.0, $this->pricing->percentilePrice($orders, 0.5));
    }

    public function testPercentilePriceOfThreeOrdersWeightsEachByItsTakenVolume(): void
    {
        $orders = [$this->order(10.0, 5), $this->order(20.0, 5), $this->order(40.0, 5)];

        $this->assertSame(21.48148148148148, $this->pricing->percentilePrice($orders, 0.9));
    }

    public function testPercentilePriceSkipsAnOrderWithoutVolumeInTheMiddle(): void
    {
        $orders = [$this->order(10.0, 5), $this->order(12.0, 0), $this->order(14.0, 5)];

        $this->assertSame(11.5, $this->pricing->percentilePrice($orders, 0.8));
    }

    public function testPercentileOfOneAndAboveCoversTheWholeOrderBook(): void
    {
        $orders = [$this->order(10.0, 10), $this->order(20.0, 10)];

        $this->assertSame(15.0, $this->pricing->percentilePrice($orders, 1.0));
        $this->assertSame(15.0, $this->pricing->percentilePrice($orders, 2.0));
    }

    public function testTargetBelowOneUnitPricesAtTheCheapestOrder(): void
    {
        $orders = [$this->order(10.0, 10), $this->order(20.0, 9)];

        $this->assertSame(10.0, $this->pricing->percentilePrice($orders, 0.05));
        $this->assertSame(10.0, $this->pricing->percentilePrice([$this->order(10.0, 100)], 1.0E-9));
    }

    public function testTargetOfExactlyOneUnitIsStackedFromTheOrdersWithVolume(): void
    {
        $orders = [$this->order(10.0, 0), $this->order(20.0, 20)];

        $this->assertSame(20.0, $this->pricing->percentilePrice($orders, 0.05));
    }

    #[Group('issue-1932')]
    public function testTargetBelowOneUnitPricesAtTheFirstOrderEvenWithoutVolumeCurrentlyIssue1932(): void
    {
        $orders = [$this->order(10.0, 0), $this->order(20.0, 19)];

        $this->assertSame(10.0, $this->pricing->percentilePrice($orders, 0.05));
    }

    private function order(float $price, int $volume): array
    {
        return ['price' => $price, 'volume' => $volume];
    }
}
