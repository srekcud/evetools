<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Service\Mercure\MercurePublisherService;
use Psr\Log\LoggerInterface;

class SyncRunFactory
{
    public function __construct(
        private readonly MercurePublisherService $mercurePublisher,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function startForUser(?string $userId, string $syncType, string $message): SyncRun
    {
        return $this->startForRecipients($userId === null ? [] : [$userId], $syncType, $message);
    }

    /**
     * @param list<string> $recipientUserIds
     */
    public function startForRecipients(array $recipientUserIds, string $syncType, string $message): SyncRun
    {
        $run = new SyncRun($this->mercurePublisher, $this->logger, $recipientUserIds, $syncType);

        foreach ($recipientUserIds as $userId) {
            $this->mercurePublisher->syncStarted($userId, $syncType, $message);
        }

        return $run;
    }
}
