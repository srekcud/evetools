<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\JobDuration;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\SkillTimeModifier;

final readonly class BuildSlotHours
{
    private const float SECONDS_PER_HOUR = 3600.0;

    public function __construct(private RigCategories $rigCategories)
    {
    }

    public function of(Job $job, Recipe $recipe, ?ProductionStructure $builder, SlotHourSkills $skills): ?float
    {
        $structureModifier = null === $builder
            ? Multiplier::one()
            : $builder->jobTimeMultiplierFor($job->activity, $this->rigCategories->categoryOf($job->productTypeId, $job->activity));

        $duration = match ($job->activity) {
            ActivityKind::Manufacturing => null === $skills->industry || null === $skills->advancedIndustry
                ? null
                : JobDuration::forManufacturingJob(
                    $recipe->baseTimeSeconds,
                    $job->runs,
                    $job->timeEfficiency,
                    SkillTimeModifier::forManufacturing($skills->industry, $skills->advancedIndustry, [])->times($structureModifier),
                ),
            ActivityKind::Reaction => null === $skills->reactions
                ? null
                : JobDuration::forReactionJob(
                    $recipe->baseTimeSeconds,
                    $job->runs,
                    SkillTimeModifier::forReaction($skills->reactions)->times($structureModifier),
                ),
            default => null,
        };

        return null === $duration ? null : $duration->seconds / self::SECONDS_PER_HOUR;
    }
}
