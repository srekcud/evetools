<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Market;

use App\Industry\Infrastructure\Market\JitaSellPriceReader;
use App\Service\JitaMarketService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JitaSellPriceReader::class)]
final class JitaSellPriceReaderTest extends TestCase
{
    private const int DATACORE_MECHANICAL_ENGINEERING = 20424;
    private const int DATACORE_MINMATAR_STARSHIP_ENGINEERING = 20172;
    private const int DATACORE_ELECTRONIC_ENGINEERING = 20418;

    #[Group('issue-8')]
    public function testSellPriceIsTheJitaSellPriceReadWithTheOnDemandFallbackInASingleRequest(): void
    {
        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->expects($this->once())
            ->method('getPricesWithFallback')
            ->with([self::DATACORE_MECHANICAL_ENGINEERING, self::DATACORE_MINMATAR_STARSHIP_ENGINEERING])
            ->willReturn([
                self::DATACORE_MECHANICAL_ENGINEERING => 41300.0,
                self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 67900.5,
            ]);

        $sellPrices = (new JitaSellPriceReader($jitaMarketService))->sellPricesOf([
            self::DATACORE_MECHANICAL_ENGINEERING,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING,
        ]);

        $this->assertSame([self::DATACORE_MECHANICAL_ENGINEERING, self::DATACORE_MINMATAR_STARSHIP_ENGINEERING], array_keys($sellPrices));
        $this->assertSame(41300.0, $sellPrices[self::DATACORE_MECHANICAL_ENGINEERING]->amount);
        $this->assertSame(67900.5, $sellPrices[self::DATACORE_MINMATAR_STARSHIP_ENGINEERING]->amount);
    }

    #[Group('issue-8')]
    public function testTypeWithoutJitaSellPriceIsAbsentFromTheMap(): void
    {
        $jitaMarketService = $this->createStub(JitaMarketService::class);
        $jitaMarketService->method('getPricesWithFallback')->willReturn([
            self::DATACORE_MECHANICAL_ENGINEERING => 41300.0,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => null,
        ]);

        $sellPrices = (new JitaSellPriceReader($jitaMarketService))->sellPricesOf([
            self::DATACORE_MECHANICAL_ENGINEERING,
            self::DATACORE_MINMATAR_STARSHIP_ENGINEERING,
            self::DATACORE_ELECTRONIC_ENGINEERING,
        ]);

        $this->assertSame([self::DATACORE_MECHANICAL_ENGINEERING], array_keys($sellPrices));
    }

    #[Group('issue-8')]
    public function testSellPriceOfZeroIsAKnownPrice(): void
    {
        $jitaMarketService = $this->createStub(JitaMarketService::class);
        $jitaMarketService->method('getPricesWithFallback')->willReturn([self::DATACORE_MINMATAR_STARSHIP_ENGINEERING => 0.0]);

        $sellPrices = (new JitaSellPriceReader($jitaMarketService))->sellPricesOf([self::DATACORE_MINMATAR_STARSHIP_ENGINEERING]);

        $this->assertSame([self::DATACORE_MINMATAR_STARSHIP_ENGINEERING], array_keys($sellPrices));
        $this->assertSame(0.0, $sellPrices[self::DATACORE_MINMATAR_STARSHIP_ENGINEERING]->amount);
    }
}
