<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\RawMaterialSafetyMargin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProjectBomLine::class)]
#[CoversClass(IndustryProject::class)]
#[Group('issue-2245')]
final class IndustryProjectBomLineSafetyMarginTest extends TestCase
{
    public function testTheMarginIsAddedToTheRequiredQuantityOfARawMaterial(): void
    {
        $line = $this->rawMaterial(27)->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10));

        self::assertSame([30, 3], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAChangedMarginStartsFromTheExactQuantity(): void
    {
        $line = $this->rawMaterial(27)
            ->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10))
            ->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(20));

        self::assertSame([33, 6], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAMarginBackToZeroRestoresTheExactQuantity(): void
    {
        $line = $this->rawMaterial(27)
            ->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10))
            ->applyRawMaterialSafetyMargin(RawMaterialSafetyMargin::none());

        self::assertSame([27, 0], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testTheMarginIsToSourceALineCoveredAtTheExactQuantityGoesBackToSource(): void
    {
        $line = $this->rawMaterial(27)->setFulfilledQuantity(27)->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10));

        self::assertSame([false, 3], [$line->isFulfilled(), $line->getRemainingQuantity()]);
    }

    public function testAJobLineKeepsItsExactQuantity(): void
    {
        $line = (new IndustryProjectBomLine())->setIsJob(true)->setActivityType('manufacturing')->setRuns(27)->setRequiredQuantity(27)
            ->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10));

        self::assertSame([27, 0], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAReleasedLineDropsItsMarginWithItsRequirement(): void
    {
        $line = $this->rawMaterial(27)->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10))->releaseRequirement();

        self::assertSame([0, 0], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAnUpdatedLineTakesTheRequirementAndTheMarginOfThePlannedLine(): void
    {
        $planned = $this->rawMaterial(40)->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10));
        $line = $this->rawMaterial(27)->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10))->takeRequirementFrom($planned);

        self::assertSame([44, 4], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testTheProjectAppliesTheMarginToEachRawMaterialOnly(): void
    {
        $project = new IndustryProject(new User());
        $project->addBomLine($this->rawMaterial(1_250));
        $project->addBomLine((new IndustryProjectBomLine())->setTypeId(2)->setTypeName('Job')->setIsJob(true)->setActivityType('manufacturing')->setRuns(5)->setRequiredQuantity(5));

        $project->applyRawMaterialSafetyMargin(new RawMaterialSafetyMargin(10));

        self::assertSame([1_375, 5], array_map(static fn (IndustryProjectBomLine $line): int => $line->getRequiredQuantity(), $project->getBomItems()->toArray()));
    }

    private function rawMaterial(int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium')->setIsJob(false)->setRequiredQuantity($requiredQuantity);
    }
}
