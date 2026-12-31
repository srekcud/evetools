<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\BomLineKey;
use App\Industry\Application\BomReconciliation;
use App\Industry\Application\ExistingBomLine;
use App\Industry\Application\PlannedBomLine;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1933')]
final class BomReconciliationTest extends TestCase
{
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int NITROGEN_FUEL_BLOCK_TYPE_ID = 4312;

    public function testMaterialLineKeyIsTheTypeIdPrefixedByMaterial(): void
    {
        self::assertSame('material:34', BomLineKey::material(self::TRITANIUM_TYPE_ID));
    }

    public function testJobLineKeyJoinsTypeActivityJobGroupMaterialEfficiencyAndTimeEfficiency(): void
    {
        self::assertSame(
            'job:4312:manufacturing:main:10:20',
            BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20),
        );
    }

    public function testPlannedLineOfTheSameKeyUpdatesTheExistingMaterialLine(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 100)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 120)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame([], $plan->additions);
        self::assertSame([], $plan->removals);
    }

    public function testPlannedLinesWithoutExistingLineAreAddedInInputOrder(): void
    {
        $planned = [
            new PlannedBomLine(BomLineKey::material(self::PYERITE_TYPE_ID), 'Pyerite', 1, 70),
            new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 120),
        ];

        $plan = (new BomReconciliation())->decide([], $planned, false);

        self::assertSame([], $plan->updates);
        self::assertSame([0, 1], $plan->additions);
        self::assertSame([], $plan->removals);
    }

    public function testExistingLineWithoutPlannedLineIsRemovedWhateverTheFlag(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 100)];

        $withoutFlag = (new BomReconciliation())->decide($existing, [], false);
        $withFlag = (new BomReconciliation())->decide($existing, [], true);

        self::assertSame(['line-a'], $withoutFlag->removals);
        self::assertSame([], $withoutFlag->updates);
        self::assertSame(['line-a'], $withFlag->removals);
    }

    public function testExistingLineCarryingAContributionIsKeptUntouchedWhenTheFlagIsFalse(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 100, carriesContribution: true)];

        $plan = (new BomReconciliation())->decide($existing, [], false);

        self::assertSame([], $plan->removals);
        self::assertSame([], $plan->updates);
        self::assertSame([], $plan->additions);
    }

    public function testDroppingALineCarryingAContributionIsRefusedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70, carriesContribution: true)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Pyerite" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true);
    }

    public function testDroppingAJobLineWithRunsLinkedToEsiJobsIsRefusedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingJob('line-j', self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'Nitrogen Fuel Block', runs: 12, hasLinkedWork: true, linkedRuns: 5)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Nitrogen Fuel Block" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true);
    }

    public function testDroppingAMarkedJobLineIsRefusedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingJob('line-j', self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'Nitrogen Fuel Block', runs: 12, hasLinkedWork: true, markedRuns: 2)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Nitrogen Fuel Block" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true);
    }

    public function testDroppingAPurchasedMaterialLineIsRefusedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70, hasLinkedWork: true)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Pyerite" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true);
    }

    public function testMaterialLineAlreadyFulfilledAboveTheNewRequiredQuantityIsRefusedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 200, fulfilledQuantity: 150)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Tritanium" has already received 150, more than the 100 the plan now needs.');

        (new BomReconciliation())->decide($existing, $planned, true);
    }

    public function testMaterialLineAlreadyFulfilledAboveTheNewRequiredQuantityIsUpdatedWhenTheFlagIsFalse(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 200, fulfilledQuantity: 150)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame([], $plan->additions);
        self::assertSame([], $plan->removals);
    }

    public function testJobLineWithMoreRunsLinkedToEsiJobsThanPlannedIsRefusedWhenTheFlagIsTrue(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 40, 4000, 0, true, false, true, 28, null)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 10, 1000)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Nitrogen Fuel Block" has 28 runs linked to ESI jobs, more than the 10 the plan now needs.');

        (new BomReconciliation())->decide($existing, $planned, true);
    }

    public function testJobLineWithMoreMarkedRunsThanPlannedIsRefusedWhenTheFlagIsTrue(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 6, 600, 0, true, false, true, 0, 4)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 3, 300)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Nitrogen Fuel Block" has 4 runs marked, more than the 3 the plan now needs.');

        (new BomReconciliation())->decide($existing, $planned, true);
    }

    public function testJobLineCutBelowItsLinkedAndMarkedRunsIsUpdatedWhenTheFlagIsFalse(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 40, 4000, 0, true, false, true, 28, 4)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 3, 300)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-j', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame([], $plan->removals);
    }

    public function testJobLineWithMoreRunsLinkedAndMarkedThanPlannedReportsTheLinkedRunsFirst(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 40, 4000, 0, true, false, true, 28, 12)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 10, 1000)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('has 28 runs linked to ESI jobs, more than the 10');

        (new BomReconciliation())->decide($existing, $planned, true);
    }

    public function testPlannedLineUpdatesTheExistingLineOfTheHighestRunsAndTheOtherOneIsRemoved(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [
            new ExistingBomLine('line-3-runs', $key, 'Nitrogen Fuel Block', 3, 300, 0, true, false, false, 0, null),
            new ExistingBomLine('line-5-runs', $key, 'Nitrogen Fuel Block', 5, 500, 0, true, false, false, 0, null),
        ];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 4, 400)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-5-runs', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame([], $plan->additions);
        self::assertSame(['line-3-runs'], $plan->removals);
    }

    public function testPlannedLineUpdatesTheContributedLineAmongExistingLinesOfTheSameRuns(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [
            new ExistingBomLine('line-a', $key, 'Nitrogen Fuel Block', 3, 300, 0, true, false, false, 0, null),
            new ExistingBomLine('line-b', $key, 'Nitrogen Fuel Block', 3, 300, 0, true, true, false, 0, null),
        ];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 3, 300)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-b', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame(['line-a'], $plan->removals);
    }

    public function testExistingLinesOfTheSameRunsAndWithoutContributionAreRankedByIncreasingId(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [
            new ExistingBomLine('line-b', $key, 'Nitrogen Fuel Block', 3, 300, 0, true, false, false, 0, null),
            new ExistingBomLine('line-a', $key, 'Nitrogen Fuel Block', 3, 300, 0, true, false, false, 0, null),
        ];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 3, 300)];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
        self::assertSame(['line-b'], $plan->removals);
    }

    public function testPlannedLinesOfTheSameKeyAreRankedByDecreasingRunsAndTheSurplusOneIsAdded(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-a', $key, 'Nitrogen Fuel Block', 8, 800, 0, true, false, false, 0, null)];
        $planned = [
            new PlannedBomLine($key, 'Nitrogen Fuel Block', 2, 200),
            new PlannedBomLine($key, 'Nitrogen Fuel Block', 9, 900),
        ];

        $plan = (new BomReconciliation())->decide($existing, $planned, false);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 1]], $plan->updates);
        self::assertSame([0], $plan->additions);
        self::assertSame([], $plan->removals);
    }

    public function testMaterialLineFulfilledExactlyToTheNewRequiredQuantityIsUpdatedWhenTheFlagIsTrue(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 200, fulfilledQuantity: 100)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
    }

    public function testJobLineFulfilledAboveTheNewRequiredQuantityIsNotRefusedForItsFulfilledQuantity(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 10, 1000, 900, true, false, false, 0, null)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 10, 100)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true);

        self::assertSame([['existingId' => 'line-j', 'plannedIndex' => 0]], $plan->updates);
    }

    public function testJobLineLinkedAndMarkedExactlyOnItsPlannedRunsIsUpdatedWhenTheFlagIsTrue(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 10, 1000, 0, true, false, true, 10, 10)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 10, 1000)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true);

        self::assertSame([['existingId' => 'line-j', 'plannedIndex' => 0]], $plan->updates);
    }

    public function testMaterialLineIgnoresTheLinkedAndMarkedRunsWhenTheFlagIsTrue(): void
    {
        $existing = [new ExistingBomLine('line-a', BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100, 0, false, false, false, 28, 28)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
    }

    public function testJobLineWithoutMarkIsNotRefusedForMarkedRuns(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $existing = [new ExistingBomLine('line-j', $key, 'Nitrogen Fuel Block', 10, 1000, 0, true, false, false, 0, null)];
        $planned = [new PlannedBomLine($key, 'Nitrogen Fuel Block', 0, 0)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true);

        self::assertSame([['existingId' => 'line-j', 'plannedIndex' => 0]], $plan->updates);
    }

    public function testSeveralPlannedLinesOfTheSameKeyWithoutExistingLineAreAllAddedByDecreasingRuns(): void
    {
        $key = BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20);
        $planned = [
            new PlannedBomLine($key, 'Nitrogen Fuel Block', 3, 300),
            new PlannedBomLine($key, 'Nitrogen Fuel Block', 8, 800),
            new PlannedBomLine($key, 'Nitrogen Fuel Block', 5, 500),
        ];

        $plan = (new BomReconciliation())->decide([], $planned, false);

        self::assertSame([1, 2, 0], $plan->additions);
        self::assertSame([], $plan->updates);
    }

    #[Group('issue-2163')]
    public function testMaterialLineCarryingAContributionAndLeftOutOfThePlanIsReleasedInsteadOfRefusedWhenContributedLinesAreReleased(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70, fulfilledQuantity: 70, carriesContribution: true)];

        $plan = (new BomReconciliation())->decide($existing, [], true, true);

        self::assertSame(['line-a'], $plan->releases);
        self::assertSame([], $plan->removals);
        self::assertSame([], $plan->updates);
    }

    #[Group('issue-2163')]
    public function testMaterialLineWithoutContributionAndLeftOutOfThePlanIsRemovedNotReleasedWhenContributedLinesAreReleased(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70)];

        $plan = (new BomReconciliation())->decide($existing, [], true, true);

        self::assertSame(['line-a'], $plan->removals);
        self::assertSame([], $plan->releases);
    }

    #[Group('issue-2163')]
    public function testPurchasedMaterialLineCarryingAContributionIsStillRefusedWhenContributedLinesAreReleased(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70, carriesContribution: true, hasLinkedWork: true)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Pyerite" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true, true);
    }

    #[Group('issue-2163')]
    public function testJobLineCarryingAContributionIsStillRefusedWhenContributedLinesAreReleased(): void
    {
        $existing = [new ExistingBomLine('line-j', BomLineKey::job(self::NITROGEN_FUEL_BLOCK_TYPE_ID, 'manufacturing', 'main', 10, 20), 'Nitrogen Fuel Block', 4, 400, 0, true, true, false, 0, null)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Nitrogen Fuel Block" carries a linked job, a purchase or a contribution and cannot be removed from the plan.');

        (new BomReconciliation())->decide($existing, [], true, true);
    }

    #[Group('issue-2163')]
    public function testContributedMaterialLineFulfilledAboveTheNewRequiredQuantityIsUpdatedWhenContributedLinesAreReleased(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 200, fulfilledQuantity: 150, carriesContribution: true)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $plan = (new BomReconciliation())->decide($existing, $planned, true, true);

        self::assertSame([['existingId' => 'line-a', 'plannedIndex' => 0]], $plan->updates);
    }

    #[Group('issue-2163')]
    public function testMaterialLineWithoutContributionFulfilledAboveTheNewRequiredQuantityIsStillRefusedWhenContributedLinesAreReleased(): void
    {
        $existing = [$this->existingMaterial('line-a', self::TRITANIUM_TYPE_ID, 'Tritanium', requiredQuantity: 200, fulfilledQuantity: 150)];
        $planned = [new PlannedBomLine(BomLineKey::material(self::TRITANIUM_TYPE_ID), 'Tritanium', 1, 100)];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The line "Tritanium" has already received 150, more than the 100 the plan now needs.');

        (new BomReconciliation())->decide($existing, $planned, true, true);
    }

    #[Group('issue-2163')]
    public function testContributedMaterialLineLeftOutOfThePlanIsKeptUntouchedWhenTheFlagIsFalseWhateverTheReleaseFlag(): void
    {
        $existing = [$this->existingMaterial('line-a', self::PYERITE_TYPE_ID, 'Pyerite', requiredQuantity: 70, carriesContribution: true)];

        $plan = (new BomReconciliation())->decide($existing, [], false, true);

        self::assertSame([], $plan->releases);
        self::assertSame([], $plan->removals);
    }

    private function existingMaterial(
        string $id,
        int $typeId,
        string $typeName,
        int $requiredQuantity,
        int $fulfilledQuantity = 0,
        bool $carriesContribution = false,
        bool $hasLinkedWork = false,
    ): ExistingBomLine {
        return new ExistingBomLine(
            $id,
            BomLineKey::material($typeId),
            $typeName,
            1,
            $requiredQuantity,
            $fulfilledQuantity,
            false,
            $carriesContribution,
            $hasLinkedWork,
            0,
            null,
        );
    }

    private function existingJob(
        string $id,
        int $typeId,
        string $typeName,
        int $runs,
        bool $hasLinkedWork = false,
        int $linkedRuns = 0,
        ?int $markedRuns = null,
    ): ExistingBomLine {
        return new ExistingBomLine(
            $id,
            BomLineKey::job($typeId, 'manufacturing', 'main', 10, 20),
            $typeName,
            $runs,
            $runs * 100,
            0,
            true,
            false,
            $hasLinkedWork,
            $linkedRuns,
            $markedRuns,
        );
    }
}
