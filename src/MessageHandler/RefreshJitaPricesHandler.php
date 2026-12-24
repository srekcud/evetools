<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\RefreshJitaPrices;
use App\Service\JitaMarketService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class RefreshJitaPricesHandler
{
    public function __construct(
        private JitaMarketService $jitaMarketService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(RefreshJitaPrices $message): void
    {
        $result = $this->jitaMarketService->refreshPricesForTypes($message->typeIds);

        if (!$result['success']) {
            throw new \RuntimeException($result['error'] ?? 'Jita price refresh failed');
        }

        $this->logger->info('Jita prices refreshed for types missing from the synced book', [
            'typeCount' => $result['typeCount'],
            'duration' => $result['duration'],
        ]);
    }
}
