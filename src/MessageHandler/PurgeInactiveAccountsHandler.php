<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\PurgeInactiveAccounts;
use App\Service\Account\InactiveAccountPurger;
use App\Service\Admin\SyncTracker;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class PurgeInactiveAccountsHandler
{
    private const string SYNC_KEY = 'inactive-accounts-purge';

    public function __construct(
        private InactiveAccountPurger $inactiveAccountPurger,
        private LoggerInterface $logger,
        private SyncTracker $syncTracker,
    ) {
    }

    public function __invoke(PurgeInactiveAccounts $message): void
    {
        $this->syncTracker->start(self::SYNC_KEY);

        try {
            $report = $this->inactiveAccountPurger->purge(false);
            $this->syncTracker->complete(self::SYNC_KEY, $report->summary());
        } catch (\Throwable $e) {
            $this->logger->error('Inactive account purge failed', [
                'error' => $e->getMessage(),
            ]);
            $this->syncTracker->fail(self::SYNC_KEY, $e->getMessage());
        }
    }
}
