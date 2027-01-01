<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\Isk;
use App\Industry\Domain\Job;

final readonly class SlotHourMeasure
{
    public function __construct(
        private SlotHourPricing $pricing,
        private BuildSlotHours $durations,
        private BlueprintCatalog $blueprints,
    ) {
    }

    /**
     * @param list<Job> $jobs
     */
    public function figureOf(array $jobs, ?ProductionStructure $builder): ?SlotHourFigure
    {
        $hours = 0.0;
        foreach ($jobs as $job) {
            $recipe = $this->blueprints->recipeFor($job->productTypeId);
            $jobHours = null === $recipe ? null : $this->durations->of($job, $recipe, $builder, $this->pricing->skills);
            if (null === $jobHours) {
                return null;
            }
            $hours += $jobHours;
        }

        return new SlotHourFigure($hours, new Isk($hours * $this->pricing->valuePerHour->amount));
    }
}
