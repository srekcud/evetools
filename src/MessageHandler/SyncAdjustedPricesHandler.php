<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Industry\Application\AdjustedPricesSynchronizer;
use App\Message\SyncAdjustedPrices;
use App\Service\Admin\SyncTracker;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SyncAdjustedPricesHandler
{
    public function __construct(
        private AdjustedPricesSynchronizer $synchronizer,
        private LoggerInterface $logger,
        private SyncTracker $syncTracker,
    ) {
    }

    public function __invoke(SyncAdjustedPrices $message): void
    {
        $this->syncTracker->start('adjusted-prices');
        $this->logger->info('Starting ESI adjusted prices sync');

        try {
            $count = $this->synchronizer->sync();

            $this->logger->info('ESI adjusted prices sync completed', [
                'count' => $count,
            ]);

            $this->syncTracker->complete('adjusted-prices', $count . ' types');
        } catch (\Throwable $e) {
            $this->logger->error('ESI adjusted prices sync failed', [
                'error' => $e->getMessage(),
            ]);
            $this->syncTracker->fail('adjusted-prices', $e->getMessage());

            throw $e;
        }
    }
}
