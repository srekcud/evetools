<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\Plan;
use App\Service\Memory\ReadScopeMemory;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class ProjectJobMaterialNeedsLoader
{
    private const string PROJECT_PLANS = 'project-plans';

    public function __construct(
        private IndustryProjectService $projectService,
        private ReadScopeMemory $memory,
        private LaunchedJobNeeds $launchedJobNeeds,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param array<IndustryProjectBomLine> $bomLines
     * @return array<string, array<int, int>>|null null when the plan of the owner cannot be computed
     */
    public function load(IndustryProject $project, array $bomLines): ?array
    {
        $plannedProduction = $this->planOf($project);

        return null === $plannedProduction ? null : $this->ofPlan($project, $bomLines, $plannedProduction->plan);
    }

    /**
     * @param array<IndustryProjectBomLine> $bomLines
     * @return array<string, array<int, int>>
     */
    public function ofPlan(IndustryProject $project, array $bomLines, Plan $plan): array
    {
        $launchedNeeds = $this->launchedJobNeeds->of($project, $bomLines);

        return array_replace(
            array_diff_key(JobMaterialNeedsMapper::map($bomLines, $plan), $launchedNeeds->materialTypeIdsByUnderivableLineId),
            $launchedNeeds->needsByLineId,
        );
    }

    public function planOf(IndustryProject $project): ?PlannedProduction
    {
        return $this->memory->remember(self::PROJECT_PLANS, $project->getId()->toRfc4122(), function () use ($project): ?PlannedProduction {
            try {
                return $this->projectService->planOf($project, $project->getOwner());
            } catch (\RuntimeException $exception) {
                $this->logger->warning('The plan of the project could not be computed, its flow is unknown.', [
                    'projectId' => $project->getId()->toRfc4122(),
                    'exception' => $exception,
                ]);

                return null;
            }
        });
    }
}
