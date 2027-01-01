<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectProduct;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\WorkStationAdvisor;
use App\Industry\Application\WorkType;
use App\Industry\Application\WorkTypeAdvice;
use App\Industry\Application\WorkTypeClassifier;
use App\Industry\Domain\ActivityKind;

final readonly class ProjectWorkStations
{
    private const string BLUEPRINT_JOB_GROUP = 'blueprint';

    private const string REACTION_ACTIVITY_TYPE = 'reaction';

    public function __construct(
        private IndustryProjectService $projectService,
        private WorkStationAdvisor $advisor,
        private WorkTypeClassifier $classifier,
        private ProjectContainerFulfillment $containerFulfillment,
    ) {
    }

    /**
     * @return list<WorkTypeAdvice>
     */
    public function adviceOf(IndustryProject $project, PlannedProduction $planned): array
    {
        $owner = $project->getOwner();
        $fulfillments = $this->containerFulfillment->of($project);

        return $this->advisor->advise(
            $fulfillments->nettedProduction() ?? $planned,
            $this->projectService->structuresOf($owner),
            $this->projectService->favoriteSystemsOf($owner),
            $this->targetProductTypeIdsOf($project),
            array_map(static fn (array $choice): string => $choice['structureId'], $project->getWorkStations()),
            $this->hasBlueprintLines($project),
            $fulfillments->containerQuantitiesByTypeId(),
        );
    }

    /**
     * @param list<int> $targetProductTypeIds
     */
    public function workTypeOf(IndustryProjectBomLine $line, array $targetProductTypeIds): WorkType
    {
        if (self::BLUEPRINT_JOB_GROUP === $line->getJobGroup()) {
            return WorkType::Blueprints;
        }

        $activity = self::REACTION_ACTIVITY_TYPE === $line->getActivityType() ? ActivityKind::Reaction : ActivityKind::Manufacturing;

        return $this->classifier->classify($line->getTypeId(), $activity, $targetProductTypeIds);
    }

    private function hasBlueprintLines(IndustryProject $project): bool
    {
        return array_any(
            $project->getBomItems()->toArray(),
            static fn (IndustryProjectBomLine $line): bool => $line->isJob() && self::BLUEPRINT_JOB_GROUP === $line->getJobGroup(),
        );
    }

    /**
     * @return list<int>
     */
    public function targetProductTypeIdsOf(IndustryProject $project): array
    {
        return array_values(array_map(static fn (IndustryProjectProduct $item): int => $item->getTypeId(), $project->getItems()->toArray()));
    }
}
