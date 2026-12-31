<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\JobSplit;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\Runs;
use App\Repository\Sde\IndustryBlueprintRepository;

final readonly class LaunchJobSplitter
{
    public function __construct(
        private IndustryBlueprintRepository $blueprints,
        private FreeJobSlots $freeSlots = new NoFreeJobSlots(),
        private JobRunCaps $runCaps = new NoJobRunCaps(),
    ) {
    }

    /**
     * @param array<string, int> $remainingRunsByLineId
     *
     * @return array<string, list<LaunchJobGroup>> jobs of each line that has a known max runs per job
     */
    public function splitsOf(IndustryProject $project, User $viewer, array $remainingRunsByLineId): array
    {
        $maxRunsByProduct = $this->blueprints->maxProductionLimitsByProduct(array_values(array_unique(array_map(
            static fn (IndustryProjectBomLine $line): int => $line->getTypeId(),
            array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => $line->isJob()),
        ))));

        $lines = [];
        foreach ($project->getBomItems() as $line) {
            if (isset($remainingRunsByLineId[$line->getId()->toRfc4122()]) && $line->isManufacturingOrReactionJob()) {
                $lines[] = $line;
            }
        }
        if ([] === $lines) {
            return [];
        }

        $freeSlots = $this->freeSlots->of($project, $viewer);

        $maxRunsByLineId = [];
        foreach ($lines as $line) {
            $lineId = $line->getId()->toRfc4122();
            if (isset($maxRunsByProduct[$line->getTypeId()]) && $remainingRunsByLineId[$lineId] > 0) {
                $maxRunsByLineId[$lineId] = $maxRunsByProduct[$line->getTypeId()];
            }
        }
        $splittableLines = array_values(array_filter($lines, static fn (IndustryProjectBomLine $line): bool => isset($maxRunsByLineId[$line->getId()->toRfc4122()])));
        $resizableLines = array_values(array_filter($splittableLines, static fn (IndustryProjectBomLine $line): bool => !self::keepsItsRuns($project, $line)));
        $durationCaps = [] === $resizableLines ? [] : $this->runCaps->capsOf($project, $viewer, $resizableLines, $maxRunsByLineId, $freeSlots);

        $splits = [];
        foreach ($splittableLines as $line) {
            $lineId = $line->getId()->toRfc4122();
            $splits[$lineId] = JobSplit::of(
                new Runs($remainingRunsByLineId[$lineId]),
                new Runs($maxRunsByLineId[$lineId]),
                $freeSlots->of(IndustryProjectBomLine::ACTIVITY_REACTION === $line->getActivityType()),
                $durationCaps[$lineId] ?? null,
                !self::keepsItsRuns($project, $line),
            );
        }

        return $splits;
    }

    private static function keepsItsRuns(IndustryProject $project, IndustryProjectBomLine $line): bool
    {
        return $project->isFixedRuns() && $line->isFinalProductJob();
    }
}
