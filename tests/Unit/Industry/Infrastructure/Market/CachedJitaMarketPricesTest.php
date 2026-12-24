<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Market;

use App\Industry\Infrastructure\Market\CachedJitaMarketPrices;
use App\Message\RefreshJitaPrices;
use App\Service\JitaMarketService;
use App\Service\MissingJitaPriceRefresher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(CachedJitaMarketPrices::class)]
final class CachedJitaMarketPricesTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int DECRYPTOR = 100;

    private RecordingMessageBus $bus;

    protected function setUp(): void
    {
        $this->bus = new RecordingMessageBus();
    }

    public function testTypesOfTheSyncedBookArePricedOnTheWholeUnitsAsWithTheOnDemandPort(): void
    {
        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->expects($this->once())->method('getWeightedSellPrices')
            ->with([self::TRITANIUM => 101, self::PYERITE => 1])
            ->willReturn([
                self::TRITANIUM => ['weightedPrice' => 5.0, 'coverage' => 1.0, 'ordersUsed' => 2],
                self::PYERITE => ['weightedPrice' => 10.0, 'coverage' => 0.5, 'ordersUsed' => 1],
            ]);

        $unitPrices = $this->prices($jitaMarketService)->unitPricesFor([self::TRITANIUM => 100.5, self::PYERITE => 0.25]);

        $this->assertSame(5.0, $unitPrices[self::TRITANIUM]->unitPrice->amount);
        $this->assertSame(10.0, $unitPrices[self::PYERITE]->unitPrice->amount);
        $this->assertTrue($unitPrices[self::PYERITE]->coverage->isPartial());
        $this->assertSame([], $this->bus->dispatched);
    }

    public function testTypeAbsentFromTheBookIsAbsentFromThePricesAndIsRequestedInTheBackgroundWithoutAnyEsiCall(): void
    {
        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->expects($this->never())->method('getWeightedSellPricesWithFallback');
        $jitaMarketService->method('getWeightedSellPrices')->willReturn([
            self::TRITANIUM => ['weightedPrice' => 5.0, 'coverage' => 1.0, 'ordersUsed' => 2],
            self::DECRYPTOR => null,
        ]);

        $unitPrices = $this->prices($jitaMarketService)->unitPricesFor([self::TRITANIUM => 10.0, self::DECRYPTOR => 1.0]);

        $this->assertSame([self::TRITANIUM], array_keys($unitPrices));
        $this->assertEquals([new RefreshJitaPrices([self::DECRYPTOR])], $this->bus->dispatched);
    }

    public function testPriceWithoutAnyServedUnitIsAbsentFromThePrices(): void
    {
        $jitaMarketService = $this->createStub(JitaMarketService::class);
        $jitaMarketService->method('getWeightedSellPrices')->willReturn([
            self::TRITANIUM => ['weightedPrice' => 5.0, 'coverage' => 0.0, 'ordersUsed' => 2],
        ]);

        $this->assertSame([], $this->prices($jitaMarketService)->unitPricesFor([self::TRITANIUM => 10.0]));
    }

    private function prices(JitaMarketService $jitaMarketService): CachedJitaMarketPrices
    {
        return new CachedJitaMarketPrices($jitaMarketService, new MissingJitaPriceRefresher($this->bus, new ArrayAdapter()));
    }
}

final class RecordingMessageBus implements MessageBusInterface
{
    /** @var list<object> */
    public array $dispatched = [];

    public function dispatch(object $message, array $stamps = []): Envelope
    {
        $this->dispatched[] = $message;

        return new Envelope($message);
    }
}
