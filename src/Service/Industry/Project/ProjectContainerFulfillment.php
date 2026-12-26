<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Service\Memory\ReadScopeMemory;

class ProjectContainerFulfillment
{
    private const array JOB_GROUPS_CONSUMING_MATERIALS = ['component', 'final'];
    private const string PROJECT_FULFILLMENTS = 'project-container-fulfillments';

    public function __construct(
        private readonly ProjectContainerService $containerService,
        private readonly StartedJobConsumptionReader $consumptionReader,
        private readonly ReadScopeMemory $memory,
        private readonly ProjectStockNetting $stockNetting,
    ) {
    }

    /**
     * @param array<IndustryProjectBomLine> $bomLines
     * @param array<string, array<int, int>>|null $jobMaterialNeeds
     */
    public function ofWithJobMaterialNeeds(IndustryProject $project, array $bomLines, ?array $jobMaterialNeeds): ProjectLineFulfillments
    {
        $jobLines = array_filter(
            $bomLines,
            static fn (IndustryProjectBomLine $line): bool => $line->isJob() && \in_array($line->getJobGroup(), self::JOB_GROUPS_CONSUMING_MATERIALS, true),
        );

        return $this->fulfillmentsOf($project, array_values($bomLines), static fn (): StartedJobConsumption => StartedJobConsumption::of($jobLines, $jobMaterialNeeds));
    }

    public function of(IndustryProject $project): ProjectLineFulfillments
    {
        return $this->memory->remember(
            self::PROJECT_FULFILLMENTS,
            $project->getId()->toRfc4122(),
            fn (): ProjectLineFulfillments => $this->fulfillmentsOf($project, array_values($project->getBomItems()->toArray()), fn (): StartedJobConsumption => $this->consumptionReader->of($project)),
        );
    }

    /**
     * @param list<IndustryProjectBomLine>       $bomLines
     * @param \Closure(): StartedJobConsumption $consumptionOfStartedJobs
     */
    private function fulfillmentsOf(IndustryProject $project, array $bomLines, \Closure $consumptionOfStartedJobs): ProjectLineFulfillments
    {
        $stock = $this->containerService->containerStockOf($project);

        $consumption = $consumptionOfStartedJobs();
        if ($consumption->isUnknown()) {
            return new ProjectLineFulfillments(ContainerStockState::Unknown);
        }

        $consumedQuantitiesByTypeId = $consumption->quantitiesByTypeId();

        if (null !== $stock->unknownReason) {
            return new ProjectLineFulfillments(
                ProjectContainerService::REASON_NO_CONTAINER_NAME === $stock->unknownReason ? ContainerStockState::None : ContainerStockState::Unknown,
                [],
                $consumedQuantitiesByTypeId,
            );
        }

        return new ProjectLineFulfillments(
            ContainerStockState::Known,
            $stock->quantitiesByTypeId,
            $consumedQuantitiesByTypeId,
            $this->stockNetting->of($project, $bomLines, $stock->quantitiesByTypeId, $consumedQuantitiesByTypeId),
        );
    }
}
