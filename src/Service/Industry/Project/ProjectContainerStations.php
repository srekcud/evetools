<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryStructureConfig;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryStructureConfigRepository;

final readonly class ProjectContainerStations
{
    private const int CONTAINER_NAME_MAXIMUM_LENGTH = 255;

    public function __construct(
        private IndustryStructureConfigRepository $structureConfigRepository,
        private IndustryProjectBomLineRepository $bomLineRepository,
    ) {
    }

    /**
     * @return list<ProjectContainerStation>
     */
    public function of(IndustryProject $project): array
    {
        $ownerStructuresById = [];
        foreach ($this->structureConfigRepository->findByUser($project->getOwner()) as $structure) {
            $ownerStructuresById[$structure->getId()->toRfc4122()] = $structure;
        }

        $containersByLocationId = [];
        foreach ($project->getContainers() as $container) {
            if (null !== $container->getLocationId()) {
                $containersByLocationId[$container->getLocationId()] = $container;
            }
        }
        $projectContainerNames = $project->getContainerNames();

        $stations = [];
        foreach ($this->planStructuresOf($project, $ownerStructuresById) as $structure) {
            $stationKey = $structure->getLocationId() ?? $structure->getId()->toRfc4122();
            if (isset($stations[$stationKey])) {
                continue;
            }

            $locationId = $structure->getLocationId();
            $container = null === $locationId ? null : ($containersByLocationId[$locationId] ?? null);
            $stations[$stationKey] = new ProjectContainerStation(
                $structure->getId()->toRfc4122(),
                $structure->getName(),
                $locationId,
                $structure->getSolarSystemId(),
                $container?->getId()->toRfc4122(),
                $container?->getName(),
                null === $locationId || null !== $container ? [] : $this->proposedNamesOf($project, $structure, $projectContainerNames),
            );
        }

        return array_values($stations);
    }

    /**
     * @param array<string, IndustryStructureConfig> $ownerStructuresById
     *
     * @return list<IndustryStructureConfig>
     */
    private function planStructuresOf(IndustryProject $project, array $ownerStructuresById): array
    {
        $structureIds = array_column($project->getWorkStations(), 'structureId');
        foreach ($this->bomLineRepository->findPlannedStructureIdsByProject($project) as $plannedStructureId) {
            $structureIds[] = $plannedStructureId;
        }

        $structures = [];
        foreach ($structureIds as $structureId) {
            if (isset($ownerStructuresById[$structureId])) {
                $structures[] = $ownerStructuresById[$structureId];
            }
        }

        return $structures;
    }

    /**
     * @param list<string> $projectContainerNames
     *
     * @return list<string>
     */
    private function proposedNamesOf(IndustryProject $project, IndustryStructureConfig $structure, array $projectContainerNames): array
    {
        if ([] !== $projectContainerNames) {
            return $projectContainerNames;
        }

        $projectName = trim($project->getName() ?? '');
        $proposedName = '' === $projectName ? $structure->getName() : $projectName.' '.$structure->getName();

        return [mb_substr($proposedName, 0, self::CONTAINER_NAME_MAXIMUM_LENGTH)];
    }
}
