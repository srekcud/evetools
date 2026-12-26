<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectBomLineMark;
use App\Entity\IndustryProjectJobMatch;
use App\Enum\BomLineMarkState;
use App\Service\Industry\Project\StockNettedLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StockNettedLines::class)]
#[Group('issue-1709')]
final class StockNettedLinesTest extends TestCase
{
    use BuildsStockNettingPlans;

    private const int SYLRAMIC_FIBERS = 16_678;
    private const int SYLRAMIC_FIBERS_PER_RUN = 100;
    private const int HAFNIUM = 16_648;
    private const int ZIRCONIUM = 16_651;
    private const int TITANIUM_CARBIDE = 16_671;

    public function testReductionIsTakenFromTheLineWithTheFewestRunsFirstAndTheStockGoesOnTheLineWithTheMostNetRuns(): void
    {
        $fewestRuns = $this->componentLine(self::SYLRAMIC_FIBERS, 3, 300);
        $mostRuns = $this->componentLine(self::SYLRAMIC_FIBERS, 6, 600);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(900, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 6), self::reactionJobOf(self::SYLRAMIC_FIBERS, 3)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(900, 350, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 6)])], []);

        $nettedLines = StockNettedLines::of([$fewestRuns, $mostRuns], $grossPlan, $nettedPlan);

        self::assertSame(
            [[0, 0], [6, 950]],
            [[$nettedLines->runsOf($fewestRuns), $nettedLines->requiredOf($fewestRuns)], [$nettedLines->runsOf($mostRuns), $nettedLines->requiredOf($mostRuns)]],
        );
    }

    public function testLaunchedRunsOfALineAreAFloorAndTheRestOfTheReductionGoesToTheNextLine(): void
    {
        $fewestRuns = $this->componentLine(self::SYLRAMIC_FIBERS, 3, 300);
        $fewestRuns->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_101)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(2));
        $fewestRuns->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_102)->setStatus(CachedIndustryJob::STATUS_CANCELLED)->setRuns(1));
        $mostRuns = $this->componentLine(self::SYLRAMIC_FIBERS, 6, 600);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(900, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 6), self::reactionJobOf(self::SYLRAMIC_FIBERS, 3)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(900, 400, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 5)])], []);

        $nettedLines = StockNettedLines::of([$fewestRuns, $mostRuns], $grossPlan, $nettedPlan);

        self::assertSame(
            [[2, 200], [3, 700]],
            [[$nettedLines->runsOf($fewestRuns), $nettedLines->requiredOf($fewestRuns)], [$nettedLines->runsOf($mostRuns), $nettedLines->requiredOf($mostRuns)]],
        );
    }

    public function testMarkedRunsAreNoFloor(): void
    {
        $line = $this->componentLine(self::SYLRAMIC_FIBERS, 4, 400);
        $line->setMark(new IndustryProjectBomLineMark(BomLineMarkState::Launched, 4, new \DateTimeImmutable('2026-12-24T21:00:00+00:00')));
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 4)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 400, self::SYLRAMIC_FIBERS_PER_RUN, [])], []);

        $nettedLines = StockNettedLines::of([$line], $grossPlan, $nettedPlan);

        self::assertSame([0, 400], [$nettedLines->runsOf($line), $nettedLines->requiredOf($line)]);
    }

    public function testMaterialLineLosesTheReductionOfItsLeafAndNeverGoesBelowZero(): void
    {
        $hafnium = $this->materialLine(self::HAFNIUM, 900);
        $zirconium = $this->materialLine(self::ZIRCONIUM, 300);
        $titaniumCarbide = $this->materialLine(self::TITANIUM_CARBIDE, 2_500);
        $grossPlan = self::planOf([], [self::HAFNIUM => 900, self::ZIRCONIUM => 900, self::TITANIUM_CARBIDE => 2_500]);
        $nettedPlan = self::planOf([], [self::HAFNIUM => 400, self::ZIRCONIUM => 100, self::TITANIUM_CARBIDE => 2_500]);

        $nettedLines = StockNettedLines::of([$hafnium, $zirconium, $titaniumCarbide], $grossPlan, $nettedPlan);

        self::assertSame(
            [400, 0, 2_500],
            [$nettedLines->requiredOf($hafnium), $nettedLines->requiredOf($zirconium), $nettedLines->requiredOf($titaniumCarbide)],
        );
    }

    public function testLeafAbsentFromTheNetPlanIsFullyReduced(): void
    {
        $hafnium = $this->materialLine(self::HAFNIUM, 700);
        $grossPlan = self::planOf([], [self::HAFNIUM => 700]);
        $nettedPlan = self::planOf([], []);

        self::assertSame(0, StockNettedLines::of([$hafnium], $grossPlan, $nettedPlan)->requiredOf($hafnium));
    }

    public function testInventionAndFinalLinesOfAReducedTypeKeepTheirRunsAndRequiredQuantity(): void
    {
        $component = $this->componentLine(self::SYLRAMIC_FIBERS, 4, 400);
        $invention = (new IndustryProjectBomLine())->setTypeId(self::SYLRAMIC_FIBERS)->setTypeName('Sylramic Fibers')->setIsJob(true)->setJobGroup('blueprint')->setActivityType('invention')->setRuns(7)->setRequiredQuantity(7);
        $final = (new IndustryProjectBomLine())->setTypeId(self::SYLRAMIC_FIBERS)->setTypeName('Sylramic Fibers')->setIsJob(true)->setJobGroup('final')->setActivityType('reaction')->setRuns(2)->setRequiredQuantity(200);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 4)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 250, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 2)])], []);

        $nettedLines = StockNettedLines::of([$component, $invention, $final], $grossPlan, $nettedPlan);

        self::assertSame(
            [[2, 450], [7, 7], [2, 200]],
            [
                [$nettedLines->runsOf($component), $nettedLines->requiredOf($component)],
                [$nettedLines->runsOf($invention), $nettedLines->requiredOf($invention)],
                [$nettedLines->runsOf($final), $nettedLines->requiredOf($final)],
            ],
        );
    }

    public function testReductionIsRemovedFromThePersistedRunsNotReplacedByTheNetPlan(): void
    {
        $line = $this->componentLine(self::SYLRAMIC_FIBERS, 8, 800);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 5)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 200, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 3)])], []);

        $nettedLines = StockNettedLines::of([$line], $grossPlan, $nettedPlan);

        self::assertSame([6, 800], [$nettedLines->runsOf($line), $nettedLines->requiredOf($line)]);
    }

    public function testNoReductionKeepsThePersistedRunsAndRequiredQuantities(): void
    {
        $line = $this->componentLine(self::SYLRAMIC_FIBERS, 8, 800);
        $hafnium = $this->materialLine(self::HAFNIUM, 900);

        self::assertSame(
            [8, 800, 900],
            [StockNettedLines::none()->runsOf($line), StockNettedLines::none()->requiredOf($line), StockNettedLines::none()->requiredOf($hafnium)],
        );
    }

    public function testEqualRunsLinesTakeTheReductionOnTheLowestId(): void
    {
        [$lowestId, $highestId] = $this->twoComponentLinesOrderedById(4, 4);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(800, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 8)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(800, 250, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 6)])], []);

        $nettedLines = StockNettedLines::of([$highestId, $lowestId], $grossPlan, $nettedPlan);

        self::assertSame(
            [[2, 200], [4, 650]],
            [[$nettedLines->runsOf($lowestId), $nettedLines->requiredOf($lowestId)], [$nettedLines->runsOf($highestId), $nettedLines->requiredOf($highestId)]],
        );
    }

    public function testConsumedStockGoesToTheFirstOfTheLinesWithTheMostNetRuns(): void
    {
        [$lowestId, $highestId] = $this->twoComponentLinesOrderedById(4, 4);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(800, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 8)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(800, 150, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 8)])], []);

        $nettedLines = StockNettedLines::of([$highestId, $lowestId], $grossPlan, $nettedPlan);

        self::assertSame(
            [[4, 550], [4, 400]],
            [[$nettedLines->runsOf($lowestId), $nettedLines->requiredOf($lowestId)], [$nettedLines->runsOf($highestId), $nettedLines->requiredOf($highestId)]],
        );
    }

    public function testLaunchedRunsAboveThePersistedRunsNeverRaiseTheNetRuns(): void
    {
        $line = $this->componentLine(self::SYLRAMIC_FIBERS, 5, 500);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_103)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setRuns(7));
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 5)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 200, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 3)])], []);

        $nettedLines = StockNettedLines::of([$line], $grossPlan, $nettedPlan);

        self::assertSame([5, 700], [$nettedLines->runsOf($line), $nettedLines->requiredOf($line)]);
    }

    public function testComponentLineOfATypeAbsentFromTheGrossPlanAndMaterialLineOfALeafAbsentFromIt(): void
    {
        $component = $this->componentLine(self::SYLRAMIC_FIBERS, 4, 400);
        $hafnium = $this->materialLine(self::HAFNIUM, 900);
        $grossPlan = self::planOf([], [self::ZIRCONIUM => 900]);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 400, self::SYLRAMIC_FIBERS_PER_RUN, [])], [self::HAFNIUM => 100, self::ZIRCONIUM => 100]);

        $nettedLines = StockNettedLines::of([$component, $hafnium], $grossPlan, $nettedPlan);

        self::assertSame([4, 400, 900], [$nettedLines->runsOf($component), $nettedLines->requiredOf($component), $nettedLines->requiredOf($hafnium)]);
    }

    public function testNettedFiguresAreFoundOnAnotherInstanceOfTheSameLines(): void
    {
        $component = $this->componentLine(self::SYLRAMIC_FIBERS, 8, 800);
        $hafnium = $this->materialLine(self::HAFNIUM, 900);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 5)])], [self::HAFNIUM => 900]);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(500, 200, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 3)])], [self::HAFNIUM => 400]);

        $nettedLines = StockNettedLines::of([$component, $hafnium], $grossPlan, $nettedPlan);

        self::assertSame(
            [6, 800, 400],
            [$nettedLines->runsOf(clone $component), $nettedLines->requiredOf(clone $component), $nettedLines->requiredOf(clone $hafnium)],
        );
    }

    public function testComponentLineWithoutRunsKeepsItsPersistedFiguresInsteadOfFailingTheRead(): void
    {
        $line = $this->componentLine(self::SYLRAMIC_FIBERS, 4, 400)->setRuns(null);
        $grossPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 0, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 4)])], []);
        $nettedPlan = self::planOf([self::SYLRAMIC_FIBERS => self::intermediateOf(400, 200, self::SYLRAMIC_FIBERS_PER_RUN, [self::reactionJobOf(self::SYLRAMIC_FIBERS, 2)])], []);

        $nettedLines = StockNettedLines::of([$line], $grossPlan, $nettedPlan);

        self::assertSame([null, 400], [$nettedLines->runsOf($line), $nettedLines->requiredOf($line)]);
    }

    private function componentLine(int $typeId, int $runs, int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName('Sylramic Fibers')
            ->setIsJob(true)
            ->setJobGroup('component')
            ->setActivityType('reaction')
            ->setRuns($runs)
            ->setRequiredQuantity($requiredQuantity);
    }

    private function materialLine(int $typeId, int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName('Material '.$typeId)
            ->setIsJob(false)
            ->setRequiredQuantity($requiredQuantity);
    }

    private function twoComponentLinesOrderedById(int $firstRuns, int $secondRuns): array
    {
        $lines = [$this->componentLine(self::SYLRAMIC_FIBERS, $firstRuns, $firstRuns * self::SYLRAMIC_FIBERS_PER_RUN), $this->componentLine(self::SYLRAMIC_FIBERS, $secondRuns, $secondRuns * self::SYLRAMIC_FIBERS_PER_RUN)];
        usort($lines, static fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => $left->getId()->toRfc4122() <=> $right->getId()->toRfc4122());

        return [$lines[0], $lines[1]];
    }
}
