<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\JitaMarketService;
use App\Tests\Unit\Support\BuildsJitaMarketService;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use Symfony\Contracts\HttpClient\HttpClientInterface;

trait CreatesJitaMarketService
{
    use BuildsJitaMarketService;

    private function createJitaMarketService(
        HttpClientInterface $esiHttpClient,
        string $esiBaseUrl,
        CacheItemPoolInterface $marketCache,
    ): JitaMarketService {
        $esiClient = new EsiClient(
            $esiHttpClient,
            $this->createStub(CacheItemPoolInterface::class),
            $this->createStub(TokenManager::class),
            $esiBaseUrl,
            new NullLogger(),
        );

        return $this->buildJitaMarketService($esiClient, $marketCache, $this->createStub(Connection::class));
    }
}
