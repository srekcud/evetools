<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainer;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class ProjectContainerLocator
{
    public function __construct(
        private readonly IndustryProjectRepository $projectRepository,
        private readonly ProjectContainerStations $stations,
        private readonly ProjectContainerPlacer $placer,
        private readonly ProjectContainerService $containerService,
        private readonly VisibleCorporationAssetsFinder $visibleAssetsFinder,
        private readonly CachedAssetRepository $cachedAssetRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function locateOpenProjectsOfCorporation(int $corporationId): int
    {
        $located = 0;
        foreach ($this->projectRepository->findOpenOwnedByCorporation($corporationId) as $project) {
            try {
                $located += $this->locateProject($project, $corporationId);
            } catch (\Throwable $exception) {
                $this->logger->error('Project container location failed', [
                    'projectId' => $project->getId()->toRfc4122(),
                    'exception' => $exception,
                ]);
            }
        }

        return $located;
    }

    private function locateProject(IndustryProject $project, int $corporationId): int
    {
        $containerNames = $project->getContainerNames();
        if ([] === $containerNames) {
            return 0;
        }

        $stationsWithoutContainer = array_filter(
            $this->stations->of($project),
            static fn (ProjectContainerStation $station): bool => null !== $station->locationId && null === $station->containerId,
        );
        if ([] === $stationsWithoutContainer || null !== $this->containerService->unavailabilityReasonOf($project)) {
            return 0;
        }

        $nameKeysByLocationId = $this->nameKeysByLocationId($project, $corporationId, $containerNames);

        $located = 0;
        foreach ($stationsWithoutContainer as $station) {
            $locationId = $station->locationId ?? throw new \LogicException('A station to locate a container at has a location.');
            $containerName = array_find(
                $containerNames,
                fn (string $name): bool => isset($nameKeysByLocationId[$locationId][IndustryProjectContainer::keyOf($name)])
                    && !$this->placer->isNamedLikeAPersonalStockContainer($project, $name),
            );
            if (null === $containerName) {
                continue;
            }

            $this->placer->place($project, $locationId, $containerName);
            ++$located;
        }

        $this->entityManager->flush();

        return $located;
    }

    /**
     * @param list<string> $containerNames
     *
     * @return array<int, array<string, true>>
     */
    private function nameKeysByLocationId(IndustryProject $project, int $corporationId, array $containerNames): array
    {
        $visibleAssets = $this->visibleAssetsFinder->findVisibleNamedContainers($corporationId, $containerNames, $project->getOwner());
        $assetStations = new AssetStations($visibleAssets, $this->cachedAssetRepository, $corporationId);

        $nameKeysByLocationId = [];
        foreach ($visibleAssets as $asset) {
            $itemName = $asset->getItemName();
            if (null === $itemName) {
                continue;
            }
            $locationId = $assetStations->of($asset);
            if (null !== $locationId) {
                $nameKeysByLocationId[$locationId][IndustryProjectContainer::keyOf($itemName)] = true;
            }
        }

        return $nameKeysByLocationId;
    }
}
