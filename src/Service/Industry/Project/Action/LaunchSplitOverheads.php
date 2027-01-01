<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\MaterialOverhead;
use App\Industry\Domain\Runs;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\LaunchedJobNeeds;

final readonly class LaunchSplitOverheads
{
    public function __construct(
        private BlueprintCatalog $blueprints,
        private LaunchedJobNeeds $jobNeeds,
        private InvTypeRepository $types,
    ) {
    }

    /**
     * @param list<LaunchJobGroup> $groups
     */
    public function of(IndustryProject $project, IndustryProjectBomLine $line, int $remainingRuns, array $groups): ?LaunchSplitOverhead
    {
        $jobCount = array_sum(array_map(static fn (LaunchJobGroup $group): int => $group->count, $groups));
        $recipe = $this->blueprints->recipeFor($line->getTypeId());
        if ($jobCount <= 1 || null === $recipe) {
            return null;
        }

        $bomJobRuns = Runs::splitUnderCap(new Runs($remainingRuns), $recipe->maxProductionLimit);
        if (\count($bomJobRuns) >= $jobCount) {
            return null;
        }

        $bomNeeds = $this->jobNeeds->ofJobs($project, $line, $bomJobRuns);
        $splitNeeds = $this->jobNeeds->ofJobs($project, $line, self::jobRunsOf($groups));
        if (null === $bomNeeds || null === $splitNeeds) {
            return null;
        }

        $overheads = MaterialOverhead::between($bomNeeds, $splitNeeds);
        if ([] === $overheads) {
            return null;
        }

        $typeNames = $this->types->findNamesByTypeIds(array_map(static fn (MaterialOverhead $overhead): int => $overhead->typeId, $overheads));

        return new LaunchSplitOverhead(
            $jobCount,
            \count($bomJobRuns),
            array_map(static fn (MaterialOverhead $overhead): array => [
                'typeId' => $overhead->typeId,
                'typeName' => $typeNames[$overhead->typeId] ?? null,
                'extraQuantity' => $overhead->extraQuantity,
                'bomQuantity' => $overhead->bomQuantity,
            ], $overheads),
        );
    }

    /**
     * @param list<LaunchJobGroup> $groups
     *
     * @return list<Runs>
     */
    private static function jobRunsOf(array $groups): array
    {
        $jobRuns = [];
        foreach ($groups as $group) {
            array_push($jobRuns, ...array_fill(0, $group->count, new Runs($group->runs)));
        }

        return $jobRuns;
    }
}
