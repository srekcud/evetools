<?php

declare(strict_types=1);

namespace App\Tests\Unit\Support;

use App\Service\ESI\EsiClient;
use App\Service\JitaMarketService;
use App\Service\Market\AverageDailyVolume;
use App\Service\Market\JitaOrderBookSync;
use App\Service\Market\JitaPriceReader;
use App\Service\Market\MarketSyncTypeSelection;
use App\Service\Market\OrderBookPricing;
use App\Service\Market\OrderBookStore;
use App\Service\Market\RegionalVolumeService;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;

trait BuildsJitaMarketService
{
    private function buildJitaMarketService(
        EsiClient $esiClient,
        CacheItemPoolInterface $marketCache,
        Connection $connection,
    ): JitaMarketService {
        $logger = new NullLogger();
        $orderBookStore = new OrderBookStore($marketCache);
        $typeSelection = new MarketSyncTypeSelection($connection);
        $orderBookSync = new JitaOrderBookSync($esiClient, $orderBookStore, $typeSelection, $logger);
        $priceReader = new JitaPriceReader($orderBookStore, $orderBookSync, new OrderBookPricing(), $marketCache, $logger);
        $regionalVolumes = new RegionalVolumeService($esiClient, $marketCache, new AverageDailyVolume(), $logger);

        return new JitaMarketService($orderBookSync, $priceReader, $regionalVolumes, $orderBookStore);
    }
}
