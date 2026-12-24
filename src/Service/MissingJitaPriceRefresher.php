<?php

declare(strict_types=1);

namespace App\Service;

use App\Message\RefreshJitaPrices;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MissingJitaPriceRefresher
{
    private const string REQUESTED_CACHE_PREFIX = 'jita_refresh_requested_';
    private const int REQUEST_WINDOW_SECONDS = 300;

    public function __construct(
        private MessageBusInterface $messageBus,
        #[Autowire(service: 'structure_market.cache')]
        private CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param list<int> $typeIds
     */
    public function request(array $typeIds): void
    {
        $notYetRequested = [];
        foreach ($typeIds as $typeId) {
            $requested = $this->cache->getItem(self::REQUESTED_CACHE_PREFIX . $typeId);
            if ($requested->isHit()) {
                continue;
            }

            $requested->set(true);
            $requested->expiresAfter(self::REQUEST_WINDOW_SECONDS);
            $this->cache->save($requested);
            $notYetRequested[] = $typeId;
        }

        if ([] !== $notYetRequested) {
            $this->messageBus->dispatch(new RefreshJitaPrices($notYetRequested));
        }
    }
}
