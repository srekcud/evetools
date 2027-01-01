<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\JobSplit;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\MaterialQuantity;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobSplit::class)]
#[CoversClass(MaterialQuantity::class)]
#[Group('issue-2214')]
final class JobSplitMaterialsTest extends TestCase
{
    private const int BLUEPRINT_MAX_RUNS = 544;

    public function testSplitOverFreeSlotsCurrentlyConsumesMoreMaterialsThanTheSingleJobOfTheBomIssue2214(): void
    {
        $baseQuantityPerRun = new Quantity(3);
        $materialEfficiency = new MaterialEfficiency(10);
        $runs = new Runs(10);

        $singleJobQuantity = MaterialQuantity::forManufacturingJob($baseQuantityPerRun, $runs, $materialEfficiency, Multiplier::one())->value;
        $splitQuantity = $this->quantityOfSplit(JobSplit::of($runs, new Runs(self::BLUEPRINT_MAX_RUNS), ['Alpha' => 10]), $baseQuantityPerRun, $materialEfficiency);

        self::assertSame(27, $singleJobQuantity);
        self::assertSame(30, $splitQuantity);
    }

    public function testOneUnitPerRunFloorKeepsTheSplitOfABaseQuantityOfOneAtTheSingleJobQuantity(): void
    {
        $baseQuantityPerRun = new Quantity(1);
        $materialEfficiency = new MaterialEfficiency(10);
        $runs = new Runs(10);

        $singleJobQuantity = MaterialQuantity::forManufacturingJob($baseQuantityPerRun, $runs, $materialEfficiency, Multiplier::one())->value;
        $splitQuantity = $this->quantityOfSplit(JobSplit::of($runs, new Runs(self::BLUEPRINT_MAX_RUNS), ['Alpha' => 10]), $baseQuantityPerRun, $materialEfficiency);

        self::assertSame(10, $singleJobQuantity);
        self::assertSame($singleJobQuantity, $splitQuantity);
    }

    public function testSplitUnderTheBlueprintCapOnlyConsumesWhatTheSingleJobRoundingGives(): void
    {
        $baseQuantityPerRun = new Quantity(3);
        $materialEfficiency = new MaterialEfficiency(10);
        $runs = new Runs(10);

        $splitQuantity = $this->quantityOfSplit(JobSplit::of($runs, new Runs(self::BLUEPRINT_MAX_RUNS), []), $baseQuantityPerRun, $materialEfficiency);

        self::assertSame(27, $splitQuantity);
    }

    public function testSplitOverFreeSlotsConsumesTheSameMaterialsWhenNothingIsRoundedUp(): void
    {
        $baseQuantityPerRun = new Quantity(10);
        $materialEfficiency = new MaterialEfficiency(0);
        $runs = new Runs(10);

        $singleJobQuantity = MaterialQuantity::forManufacturingJob($baseQuantityPerRun, $runs, $materialEfficiency, Multiplier::one())->value;
        $splitQuantity = $this->quantityOfSplit(JobSplit::of($runs, new Runs(self::BLUEPRINT_MAX_RUNS), ['Alpha' => 10]), $baseQuantityPerRun, $materialEfficiency);

        self::assertSame(100, $singleJobQuantity);
        self::assertSame($singleJobQuantity, $splitQuantity);
    }

    /**
     * @param list<LaunchJobGroup> $groups
     */
    private function quantityOfSplit(array $groups, Quantity $baseQuantityPerRun, MaterialEfficiency $materialEfficiency): int
    {
        $total = 0;
        foreach ($groups as $group) {
            $total += $group->count * MaterialQuantity::forManufacturingJob($baseQuantityPerRun, new Runs($group->runs), $materialEfficiency, Multiplier::one())->value;
        }

        return $total;
    }
}
