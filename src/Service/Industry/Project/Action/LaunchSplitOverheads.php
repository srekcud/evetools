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
    private const int NO_SAFETY_MARGIN = 0;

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
        if (null === $recipe) {
            return null;
        }

        $bomJobRuns = Runs::splitUnderCap(new Runs($remainingRuns), $recipe->maxProductionLimit);
        if (\count($bomJobRuns) >= $jobCount) {
            return null;
        }

        $needs = $this->jobNeeds->ofJobLists($project, $line, [$bomJobRuns, self::jobRunsOf($groups)]);
        if (null === $needs) {
            return null;
        }

        $overheads = MaterialOverhead::between($needs[0], $needs[1]);
        if ([] === $overheads) {
            return null;
        }

        $safetyMargins = self::safetyMarginQuantitiesOf($project);
        $typeNames = $this->types->findNamesByTypeIds(array_map(static fn (MaterialOverhead $overhead): int => $overhead->typeId, $overheads));

        return new LaunchSplitOverhead(
            $jobCount,
            \count($bomJobRuns),
            array_map(static fn (MaterialOverhead $overhead): array => [
                'typeId' => $overhead->typeId,
                'typeName' => $typeNames[$overhead->typeId] ?? null,
                'extraQuantity' => $overhead->extraQuantity,
                'bomQuantity' => $overhead->bomQuantity,
                'coveredBySafetyMargin' => $overhead->extraQuantity <= ($safetyMargins[$overhead->typeId] ?? self::NO_SAFETY_MARGIN),
            ], $overheads),
        );
    }

    /**
     * @return array<int, int>
     */
    private static function safetyMarginQuantitiesOf(IndustryProject $project): array
    {
        $safetyMargins = [];
        foreach ($project->getBomItems() as $bomLine) {
            if (!$bomLine->isJob()) {
                $safetyMargins[$bomLine->getTypeId()] = ($safetyMargins[$bomLine->getTypeId()] ?? self::NO_SAFETY_MARGIN) + $bomLine->getSafetyMarginQuantity();
            }
        }

        return $safetyMargins;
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
            array_push($jobRuns, ...array_pad([], $group->count, new Runs($group->runs)));
        }

        return $jobRuns;
    }
}
