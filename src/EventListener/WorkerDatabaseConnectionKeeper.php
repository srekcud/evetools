<?php

declare(strict_types=1);

namespace App\EventListener;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionLost;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class WorkerDatabaseConnectionKeeper
{
    private const string RUNTIME_MODE_KEY = 'APP_RUNTIME_MODE';
    private const string WORKER_RUNTIME_MODE_FLAG = 'worker=1';
    private const string LIVENESS_QUERY = 'SELECT 1';
    private const int BEFORE_REQUEST_TIMING = 8192;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::BEFORE_REQUEST_TIMING)]
    public function check(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !str_contains((string) $event->getRequest()->server->get(self::RUNTIME_MODE_KEY), self::WORKER_RUNTIME_MODE_FLAG)) {
            return;
        }

        try {
            $this->connection->executeQuery(self::LIVENESS_QUERY);
        } catch (ConnectionLost $connectionLost) {
            $this->logger->warning('Database connection lost between two requests, reconnecting', ['exception' => $connectionLost]);
        }
    }
}
