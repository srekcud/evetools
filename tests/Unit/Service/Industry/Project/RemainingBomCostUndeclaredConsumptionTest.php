<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Service\Industry\Project\MaterialConsumers;
use App\Service\Industry\Project\RemainingBomCost;
use App\Service\Industry\Project\RemainingCost;
use App\Service\Industry\Project\UndeclaredConsumptionLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(RemainingBomCost::class)]
#[CoversClass(RemainingCost::class)]
#[CoversClass(MaterialConsumers::class)]
#[CoversClass(UndeclaredConsumptionLine::class)]
#[Group('issue-2161')]
final class RemainingBomCostUndeclaredConsumptionTest extends TestCase
{
    use BuildsChainBomLines;

    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int EOS_TYPE_ID = 22442;
    private const int HAMMERHEAD_TYPE_ID = 2185;
    private const int RUNS = 10;

    public function testMaterialWhoseEveryConsumingJobIsDeliveredLeavesTheCostAndIsReportedAsUndeclaredConsumption(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf($job, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(0.0, $cost->total);
        self::assertSame(0, $cost->unknownLineCount);
        self::assertEquals([new UndeclaredConsumptionLine(self::TRITANIUM_TYPE_ID, 'Material 34', 5, 500.0)], $cost->undeclaredConsumption);
        self::assertSame(500.0, $cost->undeclaredConsumptionValue());
    }

    public function testMaterialStillConsumedByAnOpenJobStaysInTheCostLeftToProduce(): void
    {
        $delivered = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $open = $this->jobLine(self::HAMMERHEAD_TYPE_ID, 'Open job', 'final', null, self::RUNS);
        $project = $this->projectOf($delivered, $open, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [
            self::lineId($delivered) => [self::TRITANIUM_TYPE_ID => 10],
            self::lineId($open) => [self::TRITANIUM_TYPE_ID => 10],
        ]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
        self::assertSame(0.0, $cost->undeclaredConsumptionValue());
    }

    public function testMaterialConsumedByAJobWithOnlySomeRunsDeliveredStaysInTheCostLeftToProduce(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS - 1);
        $project = $this->projectOf($job, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testMaterialNoJobConsumesStaysInTheCostLeftToProduce(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf($job, $this->materialOf(self::PYERITE_TYPE_ID, 4, 1, 1_000.0));

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(3_000.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testMaterialStaysInTheCostWhateverTheOrderOfAnOpenAndADeliveredConsumer(): void
    {
        $open = $this->jobLine(self::HAMMERHEAD_TYPE_ID, 'Open job', 'final', null, self::RUNS);
        $delivered = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf($open, $delivered, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [
            self::lineId($open) => [self::TRITANIUM_TYPE_ID => 10],
            self::lineId($delivered) => [self::TRITANIUM_TYPE_ID => 10],
        ]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testAJobLineOfAnotherGroupIsNotAConsumerOfTheMaterial(): void
    {
        $intermediate = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS, 'intermediate');
        $project = $this->projectOf($intermediate, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [self::lineId($intermediate) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testAJobLineWithoutRunsIsNeverDelivered(): void
    {
        $delivered = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $withoutRuns = $this->jobLine(self::HAMMERHEAD_TYPE_ID, 'Job without runs', 'final', null, 0);
        $project = $this->projectOf($delivered, $withoutRuns, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [
            self::lineId($delivered) => [self::TRITANIUM_TYPE_ID => 10],
            self::lineId($withoutRuns) => [self::TRITANIUM_TYPE_ID => 10],
        ]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testNothingLeavesTheCostWhenAnOpenJobLineHasNoKnownNeeds(): void
    {
        $delivered = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $openWithoutNeeds = $this->jobLine(self::HAMMERHEAD_TYPE_ID, 'Open job', 'final', null, self::RUNS);
        $project = $this->projectOf($delivered, $openWithoutNeeds, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = $this->costOf($project, [self::lineId($delivered) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testNothingLeavesTheCostWhenThePlanCannotBeComputed(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf($job, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));

        $cost = (new RemainingBomCost())->of($project, static fn (): ?array => null);

        self::assertSame(500.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testTheNeedsAreNotReadWhileNoJobLineIsDelivered(): void
    {
        $open = $this->jobLine(self::EOS_TYPE_ID, 'Open job', 'final', null, self::RUNS);
        $project = $this->projectOf($open, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0));
        $reads = 0;

        $cost = (new RemainingBomCost())->of($project, static function () use (&$reads): ?array {
            ++$reads;

            return [];
        });

        self::assertSame(0, $reads);
        self::assertSame(500.0, $cost->total);
    }

    public function testAnUnpricedUndeclaredMaterialHasAnUnknownValueAndNeverBlocksTheCost(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf(
            $job,
            $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, null),
            $this->materialOf(self::PYERITE_TYPE_ID, 4, 1, 1_000.0),
        );

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(3_000.0, $cost->total);
        self::assertSame(0, $cost->unknownLineCount);
        self::assertEquals([new UndeclaredConsumptionLine(self::TRITANIUM_TYPE_ID, 'Material 34', 5, null)], $cost->undeclaredConsumption);
        self::assertNull($cost->undeclaredConsumptionValue());
    }

    public function testAFulfilledMaterialIsNeitherCostNorUndeclaredConsumption(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf($job, $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 10, 100.0));

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10]]);

        self::assertSame(0.0, $cost->total);
        self::assertSame([], $cost->undeclaredConsumption);
    }

    public function testUndeclaredConsumptionValueSumsEveryLine(): void
    {
        $job = $this->deliveredJob(self::EOS_TYPE_ID, self::RUNS);
        $project = $this->projectOf(
            $job,
            $this->materialOf(self::TRITANIUM_TYPE_ID, 10, 5, 100.0),
            $this->materialOf(self::PYERITE_TYPE_ID, 4, 1, 1_000.0),
        );

        $cost = $this->costOf($project, [self::lineId($job) => [self::TRITANIUM_TYPE_ID => 10, self::PYERITE_TYPE_ID => 4]]);

        self::assertSame(0.0, $cost->total);
        self::assertSame(3_500.0, $cost->undeclaredConsumptionValue());
        self::assertCount(2, $cost->undeclaredConsumption);
    }

    /**
     * @param array<string, array<int, int>> $needsByLineId
     */
    private function costOf(IndustryProject $project, array $needsByLineId): RemainingCost
    {
        return (new RemainingBomCost())->of($project, static fn (): array => $needsByLineId);
    }

    private function deliveredJob(int $typeId, int $deliveredRuns, string $jobGroup = 'final'): IndustryProjectBomLine
    {
        $line = $this->jobLine($typeId, 'Job ' . $typeId, $jobGroup, null, self::RUNS);
        $line->addJobMatch(
            (new IndustryProjectJobMatch())
                ->setStatus(CachedIndustryJob::STATUS_DELIVERED)
                ->setRuns($deliveredRuns),
        );

        return $line;
    }

    private function materialOf(int $typeId, int $required, int $fulfilled, ?float $price): IndustryProjectBomLine
    {
        return $this->materialLine($typeId, 'Material ' . $typeId, $required, $fulfilled)->setEstimatedPrice($price);
    }

    private function projectOf(IndustryProjectBomLine ...$lines): IndustryProject
    {
        $project = new IndustryProject(new User());
        foreach ($lines as $line) {
            $project->addBomLine($line);
        }

        return $project;
    }
}
