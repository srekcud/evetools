<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Exception\EsiApiException;
use App\Industry\Application\AdjustedPricesSynchronizer;
use App\Message\SyncAdjustedPrices;
use App\MessageHandler\SyncAdjustedPricesHandler;
use App\Service\Admin\SyncTracker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SyncAdjustedPricesHandler::class)]
final class SyncAdjustedPricesHandlerTest extends TestCase
{
    public function testFailedAdjustedPricesSyncIsMarkedFailedLoggedAndRethrownForRetry(): void
    {
        $esiFailure = new EsiApiException('ESI adjusted prices unavailable', 503, '/markets/prices/');
        $synchronizer = $this->createStub(AdjustedPricesSynchronizer::class);
        $synchronizer->method('sync')->willThrowException($esiFailure);

        $syncTracker = $this->createMock(SyncTracker::class);
        $syncTracker->expects($this->once())->method('fail')->with('adjusted-prices', 'ESI adjusted prices unavailable');
        $syncTracker->expects($this->never())->method('complete');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $handler = new SyncAdjustedPricesHandler($synchronizer, $logger, $syncTracker);

        $this->expectExceptionObject($esiFailure);

        $handler(new SyncAdjustedPrices());
    }

    public function testSuccessfulAdjustedPricesSyncIsCompletedWithTypeCount(): void
    {
        $synchronizer = $this->createStub(AdjustedPricesSynchronizer::class);
        $synchronizer->method('sync')->willReturn(14000);

        $syncTracker = $this->createMock(SyncTracker::class);
        $syncTracker->expects($this->once())->method('complete')->with('adjusted-prices', '14000 types');
        $syncTracker->expects($this->never())->method('fail');

        $handler = new SyncAdjustedPricesHandler($synchronizer, $this->createStub(LoggerInterface::class), $syncTracker);

        $handler(new SyncAdjustedPrices());
    }
}
