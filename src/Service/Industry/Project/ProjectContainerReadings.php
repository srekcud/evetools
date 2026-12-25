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
    public function byStation(IndustryProject $project): array
    {
        return $this->read($project, true);
    }

    /**
     * @return list<ProjectContainerReading>
     */
    public function of(IndustryProject $project): array
    {
        return $this->read($project, false);
    }

    /**
     * @return list<ProjectContainerReading>
     */
    private function read(IndustryProject $project, bool $byStation): array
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

        $visibleAssets = $this->visibleAssetsFinder->findVisibleAssets($corporationId ?? throw new \LogicException('An available project has an owner corporation.'), null, $owner);
        $assetsByNameKey = [];
        foreach ($visibleAssets as $asset) {
            if (null !== $asset->getItemName()) {
                $assetsByNameKey[IndustryProjectContainer::keyOf($asset->getItemName())][] = $asset;
            }
        }

        $stations = new AssetStations($visibleAssets, $this->cachedAssetRepository, $corporationId);

        $readings = [];
        $unlocatedParts = [];
        $foundUnlocated = null;
        foreach ($containers as $container) {
            $namedAssets = $assetsByNameKey[IndustryProjectContainer::keyOf($container->getName())] ?? [];
            if (!$byStation || null !== $container->getLocationId()) {
                $readings[] = $this->readingOf($project, $container, $namedAssets, $visibleAssets, $stations, $assetsSyncedAt);
                continue;
            }

            if ([] === $namedAssets) {
                $reading = $this->readingOf($project, $container, $namedAssets, $visibleAssets, $stations, $assetsSyncedAt);
                if (ProjectContainerService::STATUS_CONTAINER_NOT_FOUND !== $reading->unknownReason) {
                    $readings[] = $reading;
                }
                continue;
            }

            $foundUnlocated ??= $container;
            $rootsByStation = [];
            $unresolvedRoots = [];
            foreach ($namedAssets as $asset) {
                $station = $stations->of($asset);
                if (null === $station) {
                    $unresolvedRoots[] = $asset;
                } else {
                    $rootsByStation[$station][] = $asset;
                }
            }

            foreach ($rootsByStation as $station => $roots) {
                $unlocatedParts[$station][] = ProjectContainerReading::known(
                    $container->getId()->toRfc4122(),
                    $container->getName(),
                    $station,
                    $this->contentsOf($visibleAssets, $roots),
                    $assetsSyncedAt,
                );
            }

            if ([] !== $unresolvedRoots) {
                $readings[] = ProjectContainerReading::unknown($container->getId()->toRfc4122(), $container->getName(), null, self::REASON_STATION_UNRESOLVED, $assetsSyncedAt);
            }
        }

        if (!$byStation || null === $foundUnlocated) {
            return $readings;
        }

        return $this->withStationParts($project, $readings, $unlocatedParts, $foundUnlocated, $assetsSyncedAt);
    }

    /**
     * @param list<ProjectContainerReading> $readings
     * @param array<int, list<ProjectContainerReading>> $unlocatedParts
     *
     * @return list<ProjectContainerReading>
     */
    private function withStationParts(
        IndustryProject $project,
        array $readings,
        array $unlocatedParts,
        IndustryProjectContainer $foundUnlocated,
        ?\DateTimeImmutable $assetsSyncedAt,
    ): array {
        $withoutLocation = [];
        $byLocation = [];
        foreach ($readings as $reading) {
            if (null === $reading->locationId) {
                $withoutLocation[] = $reading;
            } else {
                $byLocation[$reading->locationId] = $reading;
            }
        }

        foreach ($unlocatedParts as $locationId => $parts) {
            $merged = $byLocation[$locationId] ?? null;
            foreach ($parts as $part) {
                $merged = null === $merged ? $part : $this->added($merged, $part);
            }
            if (null !== $merged) {
                $byLocation[$locationId] = $merged;
            }
        }

        if ([] === $withoutLocation) {
            foreach ($this->containerStations->of($project) as $station) {
                $locationId = $station->locationId;
                if (null !== $locationId && !isset($byLocation[$locationId])) {
                    $byLocation[$locationId] = ProjectContainerReading::known($foundUnlocated->getId()->toRfc4122(), $foundUnlocated->getName(), $locationId, [], $assetsSyncedAt);
                }
            }
        }

        ksort($byLocation);

        return [...array_values($byLocation), ...$withoutLocation];
    }

    private function added(ProjectContainerReading $base, ProjectContainerReading $share): ProjectContainerReading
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

    /**
     * @param list<CachedAsset> $namedAssets
     * @param CachedAsset[] $visibleAssets
     */
    private function readingOf(
        IndustryProject $project,
        IndustryProjectContainer $container,
        array $namedAssets,
        array $visibleAssets,
        AssetStations $stations,
        ?\DateTimeImmutable $assetsSyncedAt,
    ): ProjectContainerReading {
        $containerId = $container->getId()->toRfc4122();
        $locationId = $container->getLocationId();

        if ([] === $namedAssets) {
            return ProjectContainerReading::unknown($containerId, $container->getName(), $locationId, $this->containerService->notFoundReasonOf($project, $container->getName()), $assetsSyncedAt);
        }

        $roots = $namedAssets;
        if (null !== $locationId) {
            $roots = [];
            $unresolved = false;
            foreach ($namedAssets as $asset) {
                $station = $stations->of($asset);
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
            $this->contentsOf($visibleAssets, $roots),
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
