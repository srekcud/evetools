<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedAsset;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainer;
use App\Repository\CachedAssetRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;

final readonly class ProjectContainerReadings
{
    private const string REASON_CONTAINER_AT_ANOTHER_STATION = 'container_at_another_station';
    private const string REASON_STATION_UNRESOLVED = 'station_unresolved';

    public function __construct(
        private ProjectContainerService $containerService,
        private VisibleCorporationAssetsFinder $visibleAssetsFinder,
        private CachedAssetRepository $cachedAssetRepository,
        private ProjectContainerStations $containerStations,
    ) {
    }

    /**
     * @return list<ProjectContainerReading>
     */
    public function of(IndustryProject $project): array
    {
        return $this->readAvailable(
            $project,
            fn (ProjectContainerReadingContext $context): array => array_map(
                fn (IndustryProjectContainer $container): ProjectContainerReading => $this->readingOf($context, $container),
                $context->containers,
            ),
        );
    }

    /**
     * @return list<ProjectContainerReading>
     */
    public function byStation(IndustryProject $project): array
    {
        return $this->readAvailable($project, fn (ProjectContainerReadingContext $context): array => $this->byStationOf($context));
    }

    /**
     * @param \Closure(ProjectContainerReadingContext): list<ProjectContainerReading> $readAvailable
     *
     * @return list<ProjectContainerReading>
     */
    private function readAvailable(IndustryProject $project, \Closure $readAvailable): array
    {
        $containers = $project->getContainers()->toArray();
        if ($containers === []) {
            return [];
        }

        usort(
            $containers,
            static fn (IndustryProjectContainer $left, IndustryProjectContainer $right): int => IndustryProjectContainer::keyOf($left->getName()) <=> IndustryProjectContainer::keyOf($right->getName()),
        );

        $owner = $project->getOwner();
        $corporationId = $owner->getCorporationId();
        $assetsSyncedAt = null === $corporationId ? null : $this->cachedAssetRepository->lastCachedAtOfCorporationAssets($corporationId);

        $unavailabilityReason = $this->containerService->unavailabilityReasonOf($project);
        if (null !== $unavailabilityReason) {
            return array_map(
                static fn (IndustryProjectContainer $container): ProjectContainerReading => ProjectContainerReading::unknown(
                    $container->getId()->toRfc4122(),
                    $container->getName(),
                    $container->getLocationId(),
                    $unavailabilityReason,
                    $assetsSyncedAt,
                ),
                $containers,
            );
        }

        $visibleAssets = $this->visibleAssetsFinder->findVisibleNamedContainers(
            $corporationId ?? throw new \LogicException('An available project has an owner corporation.'),
            array_map(static fn (IndustryProjectContainer $container): string => $container->getName(), $containers),
            $owner,
        );
        $assetsByNameKey = [];
        foreach ($visibleAssets as $asset) {
            if (null !== $asset->getItemName()) {
                $assetsByNameKey[IndustryProjectContainer::keyOf($asset->getItemName())][] = $asset;
            }
        }

        return $readAvailable(new ProjectContainerReadingContext(
            $project,
            $containers,
            $visibleAssets,
            $assetsByNameKey,
            new AssetStations($visibleAssets, $this->cachedAssetRepository, $corporationId),
            $assetsSyncedAt,
        ));
    }

    /**
     * @return list<ProjectContainerReading>
     */
    private function byStationOf(ProjectContainerReadingContext $context): array
    {
        $readings = [];
        $unlocatedContainerShares = [];
        $foundUnlocated = null;
        foreach ($context->containers as $container) {
            if (null !== $container->getLocationId()) {
                $readings[] = $this->readingOf($context, $container);
                continue;
            }

            $namedAssets = $context->namedAssetsOf($container);
            if ([] === $namedAssets) {
                $reading = $this->readingOf($context, $container);
                if (ProjectContainerService::STATUS_CONTAINER_NOT_FOUND !== $reading->unknownReason) {
                    $readings[] = $reading;
                }
                continue;
            }

            $foundUnlocated ??= $container;
            $rootsByStation = [];
            $hasUnresolvedRoot = false;
            foreach ($namedAssets as $asset) {
                $station = $context->stations->of($asset);
                if (null === $station) {
                    $hasUnresolvedRoot = $hasUnresolvedRoot || [] !== $this->contentsOf($context->visibleAssets, [$asset]);
                } else {
                    $rootsByStation[$station][] = $asset;
                }
            }

            foreach ($rootsByStation as $station => $roots) {
                $unlocatedContainerShares[$station][] = ProjectContainerReading::known(
                    $container->getId()->toRfc4122(),
                    $container->getName(),
                    $station,
                    $this->contentsOf($context->visibleAssets, $roots),
                    $context->assetsSyncedAt,
                );
            }

            if ($hasUnresolvedRoot) {
                $readings[] = ProjectContainerReading::unknown($container->getId()->toRfc4122(), $container->getName(), null, self::REASON_STATION_UNRESOLVED, $context->assetsSyncedAt);
            }
        }

        return $this->withUnlocatedContainerShares($context, $readings, $unlocatedContainerShares, $foundUnlocated);
    }

    /**
     * @param list<ProjectContainerReading> $readings
     * @param array<int, list<ProjectContainerReading>> $unlocatedContainerShares
     *
     * @return list<ProjectContainerReading>
     */
    private function withUnlocatedContainerShares(
        ProjectContainerReadingContext $context,
        array $readings,
        array $unlocatedContainerShares,
        ?IndustryProjectContainer $foundUnlocated,
    ): array {
        $withoutLocation = [];
        $byLocation = [];
        foreach ($readings as $reading) {
            if (null !== $reading->locationId) {
                $byLocation[$reading->locationId] = $reading;
            } elseif ([] === $withoutLocation) {
                $withoutLocation[] = $reading;
            }
        }

        foreach ($unlocatedContainerShares as $locationId => $shares) {
            $merged = $byLocation[$locationId] ?? null;
            foreach ($shares as $share) {
                $merged = null === $merged ? $share : $this->mergedReading($merged, $share);
            }
            if (null !== $merged) {
                $byLocation[$locationId] = $merged;
            }
        }

        if ([] === $withoutLocation && null !== $foundUnlocated) {
            foreach ($this->containerStations->of($context->project) as $station) {
                $locationId = $station->locationId;
                if (null !== $locationId && !isset($byLocation[$locationId])) {
                    $byLocation[$locationId] = ProjectContainerReading::known($foundUnlocated->getId()->toRfc4122(), $foundUnlocated->getName(), $locationId, [], $context->assetsSyncedAt);
                }
            }
        }

        ksort($byLocation);

        return [...array_values($byLocation), ...$withoutLocation];
    }

    private function mergedReading(ProjectContainerReading $base, ProjectContainerReading $share): ProjectContainerReading
    {
        if (ProjectContainerReading::STATUS_KNOWN !== $base->status) {
            return $base;
        }

        $quantitiesByTypeId = [];
        $typeNamesByTypeId = [];
        foreach ([...($base->contents ?? []), ...($share->contents ?? [])] as $content) {
            $quantitiesByTypeId[$content->typeId] = ($quantitiesByTypeId[$content->typeId] ?? 0) + $content->quantity;
            $typeNamesByTypeId[$content->typeId] ??= $content->typeName;
        }
        ksort($quantitiesByTypeId);

        $contents = [];
        foreach ($quantitiesByTypeId as $typeId => $quantity) {
            $contents[] = new ProjectContainerContent($typeId, $typeNamesByTypeId[$typeId], $quantity);
        }

        return ProjectContainerReading::known($base->containerId, $base->containerName, $base->locationId, $contents, $base->assetsSyncedAt);
    }

    private function readingOf(ProjectContainerReadingContext $context, IndustryProjectContainer $container): ProjectContainerReading
    {
        $namedAssets = $context->namedAssetsOf($container);
        $assetsSyncedAt = $context->assetsSyncedAt;
        $containerId = $container->getId()->toRfc4122();
        $locationId = $container->getLocationId();

        if ([] === $namedAssets) {
            return ProjectContainerReading::unknown($containerId, $container->getName(), $locationId, $this->containerService->notFoundReasonOf($context->project, $container->getName()), $assetsSyncedAt);
        }

        $roots = $namedAssets;
        if (null !== $locationId) {
            $roots = [];
            $unresolved = false;
            foreach ($namedAssets as $asset) {
                $station = $context->stations->of($asset);
                if (null === $station) {
                    $unresolved = true;
                } elseif ($station === $locationId) {
                    $roots[] = $asset;
                }
            }

            if ([] === $roots) {
                return ProjectContainerReading::unknown(
                    $containerId,
                    $container->getName(),
                    $locationId,
                    $unresolved ? self::REASON_STATION_UNRESOLVED : self::REASON_CONTAINER_AT_ANOTHER_STATION,
                    $assetsSyncedAt,
                );
            }
        }

        return ProjectContainerReading::known(
            $containerId,
            $container->getName(),
            $locationId,
            $this->contentsOf($context->visibleAssets, $roots),
            $assetsSyncedAt,
        );
    }

    /**
     * @param CachedAsset[] $visibleAssets
     * @param list<CachedAsset> $roots
     *
     * @return list<ProjectContainerContent>
     */
    private function contentsOf(array $visibleAssets, array $roots): array
    {
        $contents = $this->containerService->contentsOfContainers(
            $visibleAssets,
            array_map(static fn (CachedAsset $root): int => $root->getItemId(), $roots),
        );

        $parentItemIds = [];
        foreach ($contents as $content) {
            $parentItemIds[$content->getLocationId()] = true;
        }

        $quantitiesByTypeId = [];
        $typeNamesByTypeId = [];
        foreach ($contents as $content) {
            if (isset($parentItemIds[$content->getItemId()])) {
                continue;
            }

            $typeId = $content->getTypeId();
            if (!isset($quantitiesByTypeId[$typeId])) {
                $quantitiesByTypeId[$typeId] = $content->getQuantity();
                $typeNamesByTypeId[$typeId] = $content->getTypeName();
                continue;
            }

            $quantitiesByTypeId[$typeId] += $content->getQuantity();
            if (null === $typeNamesByTypeId[$typeId]) {
                $typeNamesByTypeId[$typeId] = $content->getTypeName();
            }
        }

        ksort($quantitiesByTypeId);

        $articles = [];
        foreach ($quantitiesByTypeId as $typeId => $quantity) {
            $articles[] = new ProjectContainerContent($typeId, $typeNamesByTypeId[$typeId], $quantity);
        }

        return $articles;
    }
}
