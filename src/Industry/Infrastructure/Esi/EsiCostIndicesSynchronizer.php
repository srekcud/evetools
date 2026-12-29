<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\CostIndicesSynchronizer;
use App\Service\ESI\EsiClient;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class EsiCostIndicesSynchronizer implements CostIndicesSynchronizer
{
    public function __construct(
        private EsiClient $esiClient,
        #[Autowire(service: 'esi_cost_index.cache')]
        private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    public function sync(): int
    {
        return -1;
    }
}
