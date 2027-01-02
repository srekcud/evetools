<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProjectBomLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProjectBomLine::class)]
#[Group('issue-2245')]
final class IndustryProjectBomLineSafetyMarginTest extends TestCase
{
    public function testTheMarginIsAddedToTheRequiredQuantityOfARawMaterial(): void
    {
        $line = $this->rawMaterial(27)->changeSafetyMarginQuantity(3);

        self::assertSame([30, 3, 27], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity(), $line->getExactRequiredQuantity()]);
    }

    public function testAChangedMarginReplacesThePreviousOne(): void
    {
        $line = $this->rawMaterial(27)->changeSafetyMarginQuantity(3)->changeSafetyMarginQuantity(6);

        self::assertSame([33, 6], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAMarginBackToZeroRestoresTheExactQuantity(): void
    {
        $line = $this->rawMaterial(27)->changeSafetyMarginQuantity(3)->changeSafetyMarginQuantity(0);

        self::assertSame([27, 0], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testTheMarginIsToSourceALineCoveredAtTheExactQuantityGoesBackToSource(): void
    {
        $line = $this->rawMaterial(27)->setFulfilledQuantity(27)->changeSafetyMarginQuantity(3);

        self::assertSame([false, 3], [$line->isFulfilled(), $line->getRemainingQuantity()]);
    }

    public function testAJobLineRefusesAMargin(): void
    {
        $line = (new IndustryProjectBomLine())->setIsJob(true)->setActivityType('manufacturing')->setRuns(27)->setRequiredQuantity(27);

        $this->expectException(\LogicException::class);

        $line->changeSafetyMarginQuantity(3);
    }

    public function testANegativeMarginIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->rawMaterial(27)->changeSafetyMarginQuantity(-1);
    }

    public function testAReleasedLineDropsItsMarginWithItsRequirement(): void
    {
        $line = $this->rawMaterial(27)->changeSafetyMarginQuantity(3)->releaseRequirement();

        self::assertSame([0, 0], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    public function testAnUpdatedLineTakesTheRequirementAndTheMarginOfThePlannedLine(): void
    {
        $planned = $this->rawMaterial(40)->changeSafetyMarginQuantity(4);
        $line = $this->rawMaterial(27)->changeSafetyMarginQuantity(3)->takeRequirementFrom($planned);

        self::assertSame([44, 4], [$line->getRequiredQuantity(), $line->getSafetyMarginQuantity()]);
    }

    private function rawMaterial(int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium')->setIsJob(false)->setRequiredQuantity($requiredQuantity);
    }
}
