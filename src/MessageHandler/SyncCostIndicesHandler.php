<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Industry\Application\CostIndicesSynchronizer;
use App\Message\SyncCostIndices;
use App\Service\Admin\SyncTracker;
use App\Service\Industry\CostIndexWatcher;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SyncCostIndicesHandler
{
    public function __construct(
        private CostIndicesSynchronizer $synchronizer,
        private LoggerInterface $logger,
        private SyncTracker $syncTracker,
        private CostIndexWatcher $costIndexWatcher,
    ) {
    }

    public function __invoke(SyncCostIndices $message): void
    {
        $this->syncTracker->start('cost-indices');
        $this->logger->info('Starting ESI system cost indices sync');

        try {
            $count = $this->synchronizer->sync();

            $this->logger->info('ESI system cost indices sync completed', [
                'count' => $count,
            ]);

            $this->syncTracker->complete('cost-indices', $count . ' systems');
        } catch (\Throwable $e) {
            $this->logger->error('ESI system cost indices sync failed', [
                'error' => $e->getMessage(),
            ]);
            $this->syncTracker->fail('cost-indices', $e->getMessage());

            throw $e;
        }

        $this->watchStructureSystems();
    }

    private function watchStructureSystems(): void
    {
        try {
            $alerts = $this->costIndexWatcher->recordAndAlert();

            $this->logger->info('Structure system cost indices recorded', ['alerts' => $alerts]);
        } catch (\Throwable $e) {
            $this->logger->error('Structure system cost index history failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
