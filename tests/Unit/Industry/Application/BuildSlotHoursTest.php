<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\BuildSlotHours;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\SlotHourSkills;
use App\Industry\Application\StructureType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\TimeEfficiency;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BuildSlotHours::class)]
final class BuildSlotHoursTest extends TestCase
{
    private const int PRODUCT = 11538;
    private const int BASE_TIME_SECONDS = 3600;

    public function testAManufacturingJobWithoutSkillsNorStructureTakesItsBaseTimePerRun(): void
    {
        $hours = $this->hoursOf($this->job(ActivityKind::Manufacturing, 10, 0), null, new SlotHourSkills(0, 0, null));

        self::assertSame(10.0, $hours);
    }

    public function testTheTimeEfficiencyTheIndustrySkillsAndTheStructureAllShortenAManufacturingJob(): void
    {
        $structure = $this->structureWithTimeBonus(0.75);

        $hours = $this->hoursOf($this->job(ActivityKind::Manufacturing, 10, 20), $structure, new SlotHourSkills(5, 5, null));

        self::assertEqualsWithDelta(10 * 0.8 * 0.85 * 0.8 * 0.75, $hours, 0.001);
    }

    public function testAReactionJobIgnoresTheTimeEfficiencyAndUsesTheReactionsSkill(): void
    {
        $hours = $this->hoursOf($this->job(ActivityKind::Reaction, 4, 20), null, new SlotHourSkills(null, null, 3));

        self::assertEqualsWithDelta(4 * 0.88, $hours, 0.001);
    }

    public function testAnUnknownSkillLevelGivesUnknownHoursNeverTheBaseTime(): void
    {
        self::assertNull($this->hoursOf($this->job(ActivityKind::Manufacturing, 10, 0), null, new SlotHourSkills(5, null, 5)));
        self::assertNull($this->hoursOf($this->job(ActivityKind::Reaction, 4, 0), null, new SlotHourSkills(5, 5, null)));
    }

    public function testAnActivityOtherThanManufacturingOrReactionHasNoSlotHours(): void
    {
        self::assertNull($this->hoursOf($this->job(ActivityKind::Copying, 3, 0), null, new SlotHourSkills(5, 5, 5)));
    }

    private function hoursOf(Job $job, ?ProductionStructure $builder, SlotHourSkills $skills): ?float
    {
        $recipe = new Recipe(self::PRODUCT, $job->activity, new OutputPerRun(1), [], new Runs(300), self::BASE_TIME_SECONDS);

        return (new BuildSlotHours(new InMemoryRigCategories()))->of($job, $recipe, $builder, $skills);
    }

    private function job(ActivityKind $activity, int $runs, int $timeEfficiency): Job
    {
        return new Job(self::PRODUCT, $activity, new Runs($runs), new MaterialEfficiency(0), new TimeEfficiency($timeEfficiency), []);
    }

    private function structureWithTimeBonus(float $timeRoleBonus): ProductionStructure
    {
        return new ProductionStructure(
            'S1',
            StructureType::EngineeringComplex,
            SecurityClass::NullSec,
            null,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new Multiplier(1.0),
            [],
            new Multiplier(1.0),
            0.0,
            new Multiplier($timeRoleBonus),
        );
    }
}
