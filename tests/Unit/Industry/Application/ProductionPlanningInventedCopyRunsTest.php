<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Plan;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductionPlanning::class)]
#[Group('issue-1752')]
final class ProductionPlanningInventedCopyRunsTest extends TestCase
{
    private const int INVENTED_HULL = 12_034;
    private const int PLAIN_HULL = 12_035;
    private const int TRITANIUM = 34;
    private const int SDE_MAX_PRODUCTION_LIMIT = 1;

    public function testInventedProductIsCappedAtTheRunsOfTheInventedCopyInsteadOfTheSdeLimit(): void
    {
        $plan = $this->planOf([self::target(self::INVENTED_HULL, 10)], [self::INVENTED_HULL => new Runs(10)]);

        self::assertSame([10], self::jobRunsOf($plan, self::INVENTED_HULL));
    }

    public function testInventedProductNeedingMoreRunsThanTheInventedCopySplitsIntoJobsWithinTheCopyRuns(): void
    {
        $plan = $this->planOf([self::target(self::INVENTED_HULL, 10)], [self::INVENTED_HULL => new Runs(4)]);

        $runs = self::jobRunsOf($plan, self::INVENTED_HULL);

        self::assertSame([10, 3], [array_sum($runs), \count($runs)]);
        self::assertLessThanOrEqual(4, max($runs));
    }

    public function testProductWithoutInventionKeepsTheSdeLimit(): void
    {
        $plan = $this->planOf([self::target(self::PLAIN_HULL, 3)], [self::INVENTED_HULL => new Runs(10)]);

        self::assertSame([1, 1, 1], self::jobRunsOf($plan, self::PLAIN_HULL));
    }

    #[Group('issue-2262')]
    public function testOwnedOriginalKeepsTheSdeLimitWhateverTheInventedCopyRuns(): void
    {
        $original = new OwnedBlueprintUse(new BlueprintEfficiency(new MaterialEfficiency(10), new TimeEfficiency(20)), true);

        $plan = $this->planOf([self::target(self::INVENTED_HULL, 10)], [self::INVENTED_HULL => new Runs(4)], [self::INVENTED_HULL => $original]);

        self::assertSame(array_fill(0, 10, 1), self::jobRunsOf($plan, self::INVENTED_HULL));
    }

    public function testOwnedCopyKeepsTheSdeLimitWhateverTheInventedCopyRuns(): void
    {
        $copy = new OwnedBlueprintUse(new BlueprintEfficiency(new MaterialEfficiency(10), new TimeEfficiency(20)), false);

        $plan = $this->planOf([self::target(self::INVENTED_HULL, 10)], [self::INVENTED_HULL => new Runs(4)], [self::INVENTED_HULL => $copy]);

        self::assertSame([1, 1, 1, 1, 1, 1, 1, 1, 1, 1], self::jobRunsOf($plan, self::INVENTED_HULL));
    }

    /**
     * @param list<PlanTarget>              $targets
     * @param array<int, Runs>              $inventedCopyRuns
     * @param array<int, OwnedBlueprintUse> $ownedBlueprints
     */
    private function planOf(array $targets, array $inventedCopyRuns, array $ownedBlueprints = []): Plan
    {
        $planning = new ProductionPlanning(self::catalog(), InMemorySystemCostIndices::none(), new InMemoryRigCategories());

        return $planning->planOf(new ProductionPlanRequest($targets, [], FavoriteSystems::none(), ownedBlueprints: $ownedBlueprints, inventedCopyRuns: $inventedCopyRuns));
    }

    /**
     * @return list<int>
     */
    private static function jobRunsOf(Plan $plan, int $productTypeId): array
    {
        return array_map(static fn (Job $job): int => $job->runs->value, $plan->jobsFor($productTypeId));
    }

    private static function target(int $productTypeId, int $runs): PlanTarget
    {
        return new PlanTarget($productTypeId, new Runs($runs), new BlueprintEfficiency(new MaterialEfficiency(0), new TimeEfficiency(0)));
    }

    private static function catalog(): InMemoryBlueprintCatalog
    {
        return new InMemoryBlueprintCatalog(
            self::recipe(self::INVENTED_HULL),
            self::recipe(self::PLAIN_HULL),
        );
    }

    private static function recipe(int $productTypeId): Recipe
    {
        return new Recipe($productTypeId, ActivityKind::Manufacturing, new OutputPerRun(1), [new RecipeMaterial(self::TRITANIUM, new Quantity(100))], new Runs(self::SDE_MAX_PRODUCTION_LIMIT), 3_600);
    }
}
