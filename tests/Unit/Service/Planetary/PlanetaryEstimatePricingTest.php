<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Planetary;

use App\Service\Planetary\PlanetaryEstimatePricing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryEstimatePricing::class)]
#[Group('issue-1489')]
final class PlanetaryEstimatePricingTest extends TestCase
{
    private const int P2 = 9832;
    private const int P3 = 9848;
    private const float FEE_RATE = 0.075;

    public function testEveryUnitIsValuedAtItsPriceNetOfTheFeeRate(): void
    {
        $pricing = new PlanetaryEstimatePricing('hub', null, self::FEE_RATE, [self::P2 => 1_000.0, self::P3 => 20_000.0]);

        $this->assertEqualsWithDelta(10 * 925.0 + 2 * 18_500.0, $pricing->valueOf([self::P2 => 10.0, self::P3 => 2.0]), 0.001);
    }

    public function testWithoutAKnownFeeRateTheUnitsAreValuedAtTheirGrossPrice(): void
    {
        $pricing = new PlanetaryEstimatePricing('hub', null, null, [self::P2 => 1_000.0]);

        $this->assertEqualsWithDelta(10_000.0, $pricing->valueOf([self::P2 => 10.0]), 0.001);
    }

    public function testATypeWithoutPriceAddsNothingAndIsCounted(): void
    {
        $pricing = new PlanetaryEstimatePricing('hub', null, 0.0, [self::P2 => 1_000.0, self::P3 => null]);
        $quantities = [self::P2 => 10.0, self::P3 => 5.0];

        $this->assertEqualsWithDelta(10_000.0, $pricing->valueOf($quantities), 0.001);
        $this->assertSame(1, $pricing->unpricedTypeCount($quantities));
    }

    public function testATypeAbsentFromThePricesIsCountedAsUnpriced(): void
    {
        $pricing = new PlanetaryEstimatePricing('hub', null, 0.0, [self::P2 => 1_000.0]);

        $this->assertSame(1, $pricing->unpricedTypeCount([self::P2 => 10.0, self::P3 => 5.0]));
    }

    public function testAZeroQuantityIsNotCountedAsUnpriced(): void
    {
        $pricing = new PlanetaryEstimatePricing('hub', null, 0.0, [self::P2 => null]);

        $this->assertSame(0, $pricing->unpricedTypeCount([self::P2 => 0.0]));
    }
}
