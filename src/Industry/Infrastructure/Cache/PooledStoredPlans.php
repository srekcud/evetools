<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Cache;

use App\Industry\Application\PlanFingerprint;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Application\StoredPlans;
use App\Industry\Application\SystemCostIndices;
use App\Repository\SdeBuildStateRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Marshaller\DefaultMarshaller;
use Symfony\Component\Cache\Marshaller\DeflateMarshaller;

final readonly class PooledStoredPlans implements StoredPlans
{
    private const string PLAN_VALUE_ID = 'plan';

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
        $importedBuild = $this->buildState->importedBuildNumber();
        $codeVersion = is_file($this->containerFile) ? filemtime($this->containerFile) : false;
        if (null === $importedBuild || false === $codeVersion) {
            return $compute();
        }

        $key = hash('xxh128', implode(':', [
            $projectId,
            $ownerId,
            $importedBuild,
            $codeVersion,
            PlanFingerprint::of($request, $this->costIndices),
        ]));
        if ($this->pool->hasItem($key)) {
            $stored = $this->readablePlanOf($this->pool->getItem($key)->get(), $projectId);
            if (null !== $stored) {
                return $stored;
            }
        }

        $planned = $compute();
        $this->pool->save($this->pool->getItem($key)->set($this->compressed($planned)));

        return $planned;
    }

    private function compressed(PlannedProduction $planned): string
    {
        $failedValueIds = [];
        $marshalled = $this->marshaller()->marshall([self::PLAN_VALUE_ID => $planned], $failedValueIds);

        return $marshalled[self::PLAN_VALUE_ID]
            ?? throw new \LogicException('The computed production plan cannot be serialized.');
    }

    private function readablePlanOf(mixed $compressed, string $projectId): ?PlannedProduction
    {
        try {
            $stored = \is_string($compressed) ? $this->marshaller()->unmarshall($compressed) : null;
        } catch (\Exception $e) {
            $this->logger->warning('The stored production plan is unreadable and is computed again.', ['projectId' => $projectId, 'exception' => $e]);

            return null;
        }
        if (!$stored instanceof PlannedProduction) {
            $this->logger->warning('The stored production plan is not a plan and is computed again.', ['projectId' => $projectId]);

            return null;
        }

        return $stored;
    }

    private function marshaller(): DeflateMarshaller
    {
        return new DeflateMarshaller(new DefaultMarshaller());
    }
}
