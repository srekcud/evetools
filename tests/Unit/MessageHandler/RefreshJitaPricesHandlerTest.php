<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Message\RefreshJitaPrices;
use App\MessageHandler\RefreshJitaPricesHandler;
use App\Service\JitaMarketService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(RefreshJitaPricesHandler::class)]
final class RefreshJitaPricesHandlerTest extends TestCase
{
    public function testRefreshesTheRequestedTypesInTheMainBook(): void
    {
        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->expects($this->once())->method('refreshPricesForTypes')->with([100, 101])
            ->willReturn(['success' => true, 'typeCount' => 2, 'duration' => 0.1]);

        (new RefreshJitaPricesHandler($jitaMarketService, new NullLogger()))(new RefreshJitaPrices([100, 101]));
    }

    public function testFailedRefreshIsRaisedSoThatMessengerRetriesIt(): void
    {
        $jitaMarketService = $this->createStub(JitaMarketService::class);
        $jitaMarketService->method('refreshPricesForTypes')
            ->willReturn(['success' => false, 'typeCount' => 0, 'duration' => 0.1, 'error' => 'ESI down']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ESI down');

        (new RefreshJitaPricesHandler($jitaMarketService, new NullLogger()))(new RefreshJitaPrices([100]));
    }
}
