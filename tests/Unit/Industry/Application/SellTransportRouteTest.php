<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\CourierHub;
use App\Industry\Application\JitaPurchase;
use App\Industry\Application\SellTransportRoute;
use App\Industry\Domain\Cost;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SellTransportRoute::class)]
#[Group('issue-2159')]
final class SellTransportRouteTest extends TestCase
{
    private const int HUB_SYSTEM_ID = 30000772;
    private const int WORKSHOP_SYSTEM_ID = 30002187;
    private const int OTHER_SYSTEM_ID = 30000001;
    private const float EXPORT_RATE = 600.0;
    private const float BRIDGE_RATE = 50.0;
    private const float CUBIC_METERS = 280_000.0;

    public function testProductsAtTheHubPayTheExportRateToJitaAndNothingToAStructureOfTheHub(): void
    {
        $route = new SellTransportRoute($this->hub(), self::HUB_SYSTEM_ID, self::HUB_SYSTEM_ID);

        self::assertSame(168_000_000.0, $this->amountOf($route->toJita(self::CUBIC_METERS)));
        self::assertSame(0.0, $this->amountOf($route->toSellStructure(self::CUBIC_METERS)));
    }

    public function testProductsAwayFromTheHubPayTheBridgeOnTopOfTheExportRateToJita(): void
    {
        $route = new SellTransportRoute($this->hub(), self::WORKSHOP_SYSTEM_ID, self::HUB_SYSTEM_ID);

        self::assertSame(self::CUBIC_METERS * (self::EXPORT_RATE + self::BRIDGE_RATE), $this->amountOf($route->toJita(self::CUBIC_METERS)));
        self::assertSame(self::CUBIC_METERS * self::BRIDGE_RATE, $this->amountOf($route->toSellStructure(self::CUBIC_METERS)));
    }

    public function testProductsAlreadyInJitaPayNothingToJita(): void
    {
        $route = new SellTransportRoute($this->hub(), JitaPurchase::JITA_SOLAR_SYSTEM_ID, self::OTHER_SYSTEM_ID);

        self::assertSame(0.0, $this->amountOf($route->toJita(self::CUBIC_METERS)));
        self::assertSame(self::CUBIC_METERS * self::BRIDGE_RATE, $this->amountOf($route->toSellStructure(self::CUBIC_METERS)));
    }

    public function testProductsInTheSystemOfTheSellStructureArePaidNothingToIt(): void
    {
        $route = new SellTransportRoute($this->hub(), self::WORKSHOP_SYSTEM_ID, self::WORKSHOP_SYSTEM_ID);

        self::assertSame(0.0, $this->amountOf($route->toSellStructure(self::CUBIC_METERS)));
    }

    public function testUnknownLocationOfTheProductsLeavesBothTransportsUnknown(): void
    {
        $route = new SellTransportRoute($this->hub(), null, self::HUB_SYSTEM_ID);

        self::assertFalse($route->toJita(self::CUBIC_METERS)->isKnown());
        self::assertFalse($route->toSellStructure(self::CUBIC_METERS)->isKnown());
    }

    public function testUnknownSystemOfTheSellStructureLeavesOnlyTheTransportToItUnknown(): void
    {
        $route = new SellTransportRoute($this->hub(), self::HUB_SYSTEM_ID, null);

        self::assertFalse($route->toSellStructure(self::CUBIC_METERS)->isKnown());
        self::assertTrue($route->toJita(self::CUBIC_METERS)->isKnown());
    }

    private function hub(): CourierHub
    {
        return new CourierHub(self::HUB_SYSTEM_ID, self::EXPORT_RATE, self::BRIDGE_RATE);
    }

    private function amountOf(Cost $cost): float
    {
        return $cost->amount()->amount;
    }
}
