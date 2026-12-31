<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Cache;

use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Application\StoredPlans;
use App\Industry\Application\SystemCostIndices;
use App\Repository\SdeBuildStateRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

final readonly class PooledStoredPlans implements StoredPlans
{
    public function __construct(
        private CacheItemPoolInterface $pool,
        private SdeBuildStateRepository $buildState,
        private SystemCostIndices $costIndices,
        private LoggerInterface $logger,
        private string $containerFile,
    ) {
    }

    public function remember(string $projectId, string $ownerId, ProductionPlanRequest $request, \Closure $compute): PlannedProduction
    {
        return $compute();
    }
}
