<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Exception\EsiApiException;
use App\Industry\Application\CostIndicesSynchronizer;
use App\Message\SyncCostIndices;
use App\MessageHandler\SyncCostIndicesHandler;
use App\Service\Admin\SyncTracker;
use App\Service\Industry\CostIndexWatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SyncCostIndicesHandler::class)]
final class SyncCostIndicesHandlerTest extends TestCase
{
    public function testFailedCostIndicesSyncIsMarkedFailedLoggedAndRethrownForRetry(): void
    {
        $esiFailure = new EsiApiException('ESI cost indices unavailable', 503, '/industry/systems/');
        $synchronizer = $this->createStub(CostIndicesSynchronizer::class);
        $synchronizer->method('sync')->willThrowException($esiFailure);

        $syncTracker = $this->createMock(SyncTracker::class);
        $syncTracker->expects($this->once())->method('fail')->with('cost-indices', 'ESI cost indices unavailable');
        $syncTracker->expects($this->never())->method('complete');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $handler = new SyncCostIndicesHandler($synchronizer, $logger, $syncTracker, $this->createStub(CostIndexWatcher::class));

        $this->expectExceptionObject($esiFailure);

        $handler(new SyncCostIndices());
    }

    public function testSuccessfulCostIndicesSyncIsCompletedWithSystemCount(): void
    {
        $synchronizer = $this->createStub(CostIndicesSynchronizer::class);
        $synchronizer->method('sync')->willReturn(1234);

        $syncTracker = $this->createMock(SyncTracker::class);
        $syncTracker->expects($this->once())->method('complete')->with('cost-indices', '1234 systems');
        $syncTracker->expects($this->never())->method('fail');

        $handler = new SyncCostIndicesHandler($synchronizer, $this->createStub(LoggerInterface::class), $syncTracker, $this->createStub(CostIndexWatcher::class));

        $handler(new SyncCostIndices());
    }

    public function testTheStructureSystemsAreWatchedOnceAfterASuccessfulSync(): void
    {
        $synchronizer = $this->createStub(CostIndicesSynchronizer::class);
        $synchronizer->method('sync')->willReturn(10);
        $costIndexWatcher = $this->createMock(CostIndexWatcher::class);
        $costIndexWatcher->expects($this->once())->method('recordAndAlert')->willReturn(2);

        $handler = new SyncCostIndicesHandler($synchronizer, $this->createStub(LoggerInterface::class), $this->createStub(SyncTracker::class), $costIndexWatcher);

        $handler(new SyncCostIndices());
    }

    public function testTheStructureSystemsAreNotWatchedWhenTheSyncFails(): void
    {
        $synchronizer = $this->createStub(CostIndicesSynchronizer::class);
        $synchronizer->method('sync')->willThrowException(new EsiApiException('ESI cost indices unavailable', 503, '/industry/systems/'));
        $costIndexWatcher = $this->createMock(CostIndexWatcher::class);
        $costIndexWatcher->expects($this->never())->method('recordAndAlert');

        $handler = new SyncCostIndicesHandler($synchronizer, $this->createStub(LoggerInterface::class), $this->createStub(SyncTracker::class), $costIndexWatcher);

        $this->expectException(EsiApiException::class);

        $handler(new SyncCostIndices());
    }

    public function testAFailingHistoryKeepsTheSyncCompletedAndIsLogged(): void
    {
        $synchronizer = $this->createStub(CostIndicesSynchronizer::class);
        $synchronizer->method('sync')->willReturn(10);
        $costIndexWatcher = $this->createStub(CostIndexWatcher::class);
        $costIndexWatcher->method('recordAndAlert')->willThrowException(new \RuntimeException('database unavailable'));
        $syncTracker = $this->createMock(SyncTracker::class);
        $syncTracker->expects($this->once())->method('complete')->with('cost-indices', '10 systems');
        $syncTracker->expects($this->never())->method('fail');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with('Structure system cost index history failed', ['error' => 'database unavailable']);

        $handler = new SyncCostIndicesHandler($synchronizer, $logger, $syncTracker, $costIndexWatcher);

        $handler(new SyncCostIndices());
    }
}
