<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Industry\Project\Transfer\InTransitByStation;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\StationTransferReading;
use App\Service\Industry\Project\Transfer\TransferLegState;
use App\Service\Memory\ReadScopeMemory;

final readonly class ProjectStationQuantities implements StationQuantitiesSource
{
    public function __construct(
        private ProjectJobMaterialNeedsLoader $needsLoader,
        private ProjectContainerReadings $readings,
        private ProjectContainerStations $stations,
        private IndustryStructureConfigRepository $structureConfigRepository,
        private StationQuantityCalculator $calculator,
        private ProjectStationTransfers $transfers,
        private ReadScopeMemory $memory,
    ) {
    }

    /**
     * @return list<TypeStationQuantities>
     */
    public function of(IndustryProject $project): array
    {
        return $this->memory->remember('project-station-quantities', $project->getId()->toRfc4122(), fn (): array => $this->compute($project));
    }

    /**
     * @return list<TypeStationQuantities>
     */
    private function compute(IndustryProject $project): array
    {
        $bomLines = array_values($project->getBomItems()->toArray());

        $locationIdByStructureId = [];
        foreach ($this->structureConfigRepository->findByUser($project->getOwner()) as $structure) {
            $locationIdByStructureId[$structure->getId()->toRfc4122()] = $structure->getLocationId();
        }

        $stationNameByLocationId = [];
        foreach ($this->stations->of($project) as $station) {
            if (null !== $station->locationId) {
                $stationNameByLocationId[$station->locationId] = $station->structureName;
            }
        }

        $readings = $this->readings->byStation($project);

        return $this->calculator->compute(
            $bomLines,
            $this->needsLoader->load($project, array_values(array_filter($bomLines, static fn (IndustryProjectBomLine $line): bool => $line->isJob()))),
            $readings,
            $locationIdByStructureId,
            $stationNameByLocationId,
            InTransitByStation::of(array_map(
                static fn (StationTransferReading $reading): TransferLegState => $reading->state,
                $this->transfers->of($project, $readings),
            )),
            $project->inventionDecryptorsByProductTypeId(),
            $project->inventionSourcesByProductTypeId(),
            $project->declaredRunsByProductTypeId(),
        );
    }
}
