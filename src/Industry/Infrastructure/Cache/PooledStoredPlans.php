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
    private const int MAX_PLANS_PER_PROJECT = 4;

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
        $applicationVersion = is_file($this->containerFile) ? filemtime($this->containerFile) : false;
        if (null === $importedBuild || false === $applicationVersion) {
            return $compute();
        }

        $projectKey = hash('xxh128', implode(':', [$projectId, $ownerId]));
        $plans = $this->pool->hasItem($projectKey) ? $this->plansOf($this->pool->getItem($projectKey)->get(), $projectId) : [];
        $planKey = hash('xxh128', implode(':', [
            $importedBuild,
            $applicationVersion,
            PlanFingerprint::of($request, $this->costIndices),
        ]));
        if (\array_key_exists($planKey, $plans)) {
            $stored = $this->readablePlanOf($plans[$planKey], $projectId);
            if (null !== $stored) {
                return $stored;
            }
        }

        $planned = $compute();
        unset($plans[$planKey]);
        $plans[$planKey] = $this->compressed($planned);
        $latestPlans = \array_slice($plans, -self::MAX_PLANS_PER_PROJECT, preserve_keys: true);
        $this->pool->save($this->pool->getItem($projectKey)->set($latestPlans));

        return $planned;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function plansOf(mixed $stored, string $projectId): array
    {
        if (!\is_array($stored)) {
            $this->logger->warning('The stored production plans are not a list of plans and are computed again.', ['projectId' => $projectId]);

            return [];
        }

        return $stored;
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
        } catch (\Throwable $e) {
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
