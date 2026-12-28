<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\JobSplit;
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
     * @return array<string, list<array{characterName: string|null, runs: int, count: int}>> jobs of each line that has a known max runs per job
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
        $durationCaps = [] === $splittableLines ? [] : $this->runCaps->capsOf($project, $viewer, $splittableLines, $maxRunsByLineId, $freeSlots);

        $splits = [];
        foreach ($splittableLines as $line) {
            $lineId = $line->getId()->toRfc4122();
            $category = IndustryProjectBomLine::ACTIVITY_REACTION === $line->getActivityType() ? 'reaction' : 'manufacturing';
            $splits[$lineId] = JobSplit::of(
                new Runs($remainingRunsByLineId[$lineId]),
                new Runs($maxRunsByLineId[$lineId]),
                $freeSlots[$category],
                $durationCaps[$lineId] ?? null,
            );
        }

        return $splits;
    }
}
