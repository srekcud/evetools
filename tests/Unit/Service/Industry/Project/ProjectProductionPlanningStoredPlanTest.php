<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureChoiceStatus;
use App\Industry\Application\StructureTotalCostComparator;
use App\Industry\Application\UserProductionStructures;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\TimeEfficiency;
use App\Industry\Infrastructure\Cache\PooledStoredPlans;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\SdeBuildStateRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\ProjectProductionPlanning;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryJumpDistances;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(ProjectProductionPlanning::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2187')]
final class ProjectProductionPlanningStoredPlanTest extends TestCase
{
    use BuildsProjectServiceOnGoldenSde;

    private const int BUILD = 3_100_000;
    private const int REFINERY_SYSTEM = 30002187;

    private ArrayAdapter $pool;
    private string $containerFile;
    private ProjectProductionPlanning $planning;
    private int $computations = 0;
    private int $targetTypeId = self::FERNITE_CARBIDE;
    private array $structures = [];
    private array $intermediateStock = [];
    private array $ownedByBlueprint = [];

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
        $this->pool = new ArrayAdapter();
        $this->containerFile = tempnam(sys_get_temp_dir(), 'container');

        $buildState = $this->createStub(SdeBuildStateRepository::class);
        $buildState->method('importedBuildNumber')->willReturn(self::BUILD);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('findIntermediateStockByTypeId')->willReturnCallback(fn (): array => $this->intermediateStock);
        $originals = $this->createStub(OriginalBlueprintFinder::class);
        $originals->method('bestUsesOwnedBy')->willReturnCallback(fn (): array => $this->ownedByBlueprint);
        $userStructures = $this->createStub(UserProductionStructures::class);
        $userStructures->method('configuredBy')->willReturnCallback(fn (): array => $this->structures);
        $costIndices = InMemorySystemCostIndices::none();
        $catalog = $this->createStub(BlueprintCatalog::class);
        $catalog->method('recipeFor')->willReturnCallback(function (int $productTypeId): ?Recipe {
            if ($productTypeId === $this->targetTypeId) {
                ++$this->computations;
            }

            return $this->blueprintCatalog->recipeFor($productTypeId);
        });

        $this->planning = new ProjectProductionPlanning(
            new ProductionPlanning(
                $catalog,
                $costIndices,
                new InMemoryRigCategories(),
                new StructureTotalCostComparator(new InMemoryMarketPrices([]), new InMemoryAdjustedPrices([]), $costIndices, new InMemoryJumpDistances(), new InMemoryItemVolumes()),
            ),
            $userStructures,
            $this->entityManager,
            $this->createStub(InventionCatalog::class),
            $this->productRepositoryOnGoldenSde(),
            $contributions,
            $this->createStub(IndustryUserSettingsRepository::class),
            $originals,
            InMemoryDecryptors::none(),
            storedPlans: new PooledStoredPlans($this->pool, $buildState, $costIndices, new NullLogger(), $this->containerFile),
        );
    }

    protected function tearDown(): void
    {
        @unlink($this->containerFile);
    }

    public function testChangingTheRunsOfALineFrom196To200ComputesThePlanAgainAtTwoHundredRuns(): void
    {
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 196);
        $this->planning->planOf($project, $this->owner);
        $stored = $this->planning->planOf($project, $this->owner);
        self::assertSame(1, $this->computations);
        self::assertSame([196], $this->runsOf($stored, self::FERNITE_CARBIDE));

        $project->getItems()->first()->setRuns(200);
        $recomputed = $this->planning->planOf($project, $this->owner);

        self::assertSame(2, $this->computations);
        self::assertSame([200], $this->runsOf($recomputed, self::FERNITE_CARBIDE));
    }

    public function testAnApprovedContributionOf500IntermediateUnitsComputesThePlanAgainWithThatStockConsumed(): void
    {
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $this->planning->planOf($project, $this->owner);
        $stored = $this->planning->planOf($project, $this->owner);
        self::assertSame(1, $this->computations);
        self::assertSame([0, 50], $this->stockAndRunsOfTheAlloy($stored));

        $this->intermediateStock = [self::FERNITE_ALLOY => 500];
        $recomputed = $this->planning->planOf($project, $this->owner);

        self::assertSame(2, $this->computations);
        self::assertSame([500, 48], $this->stockAndRunsOfTheAlloy($recomputed));
    }

    public function testRaisingTheFacilityTaxOfAStructureFromOneToThreePercentComputesThePlanAgain(): void
    {
        $this->structures = [$this->refinery(0.01)];
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $this->planning->planOf($project, $this->owner);
        $this->planning->planOf($project, $this->owner);
        self::assertSame(1, $this->computations);

        $this->structures = [$this->refinery(0.03)];
        $recomputed = $this->planning->planOf($project, $this->owner);

        self::assertSame(2, $this->computations);
        self::assertSame(0.03, $recomputed->structureChoiceFor(self::FERNITE_CARBIDE, ActivityKind::Reaction)->structure->facilityTaxRate);
    }

    public function testAnOriginalWithMaterialEfficiency10AppearingAfterABlueprintSyncComputesThePlanAgain(): void
    {
        $this->targetTypeId = self::NITROGEN_FUEL_BLOCK;
        $project = $this->fixedRunsProjectOf(self::NITROGEN_FUEL_BLOCK, 25);
        $this->planning->planOf($project, $this->owner);
        $stored = $this->planning->planOf($project, $this->owner);
        self::assertSame(1, $this->computations);
        self::assertSame(0, $stored->plan->jobsFor(self::NITROGEN_FUEL_BLOCK)[0]->materialEfficiency->value);

        $this->ownedByBlueprint = [self::NITROGEN_FUEL_BLOCK + self::BLUEPRINT_TYPE_ID_OFFSET => new OwnedBlueprintUse(
            new BlueprintEfficiency(new MaterialEfficiency(10), new TimeEfficiency(20)),
            true,
        )];
        $recomputed = $this->planning->planOf($project, $this->owner);

        self::assertSame(2, $this->computations);
        self::assertSame(10, $recomputed->plan->jobsFor(self::NITROGEN_FUEL_BLOCK)[0]->materialEfficiency->value);
    }

    public function testAddingTheFirstReactionStructureComputesThePlanAgainWithThatStructureChoice(): void
    {
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $this->planning->planOf($project, $this->owner);
        $stored = $this->planning->planOf($project, $this->owner);
        self::assertSame(1, $this->computations);
        self::assertSame(StructureChoiceStatus::NotConfigured, $stored->structureChoiceFor(self::FERNITE_CARBIDE, ActivityKind::Reaction)->status);

        $this->structures = [$this->refinery(0.01)];
        $recomputed = $this->planning->planOf($project, $this->owner);

        self::assertSame(2, $this->computations);
        self::assertSame('refinery', $recomputed->structureChoiceFor(self::FERNITE_CARBIDE, ActivityKind::Reaction)->structure->id);
    }

    public function testAProjectWithoutFixedRunsIsComputedAtEveryReadAndNeverStored(): void
    {
        $this->assertOnlyTheFixedRunsProjectIsStored($this->soloProjectOf([[self::FERNITE_CARBIDE, 100, 0, 0]]));
    }

    public function testAFixedRunsProjectAcceptingStructuresOutsideTheFavoriteSystemIsComputedAtEveryReadAndNeverStored(): void
    {
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $project->changeProductionSettings($project->getProductionSettings()->withAcceptsOutsideFavoriteSystem(true));

        $this->assertOnlyTheFixedRunsProjectIsStored($project);
    }

    public function testTheFullPlanAndThePlanWithPurchasesAreComputedOnceEachAndNeverServedOneForTheOther(): void
    {
        $project = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $readBoth = fn (): array => [
            $this->planning->planOf($project, $this->owner),
            $this->planning->planWithPurchasesOf($project, $this->owner, [self::CERAMIC_POWDER]),
        ];
        $first = $readBoth();
        self::assertSame(2, $this->computations);

        [$full, $ceramicBought] = $readBoth();
        self::assertSame(2, $this->computations);
        self::assertEquals($first, [$full, $ceramicBought]);
        self::assertArrayNotHasKey(self::CERAMIC_POWDER, $full->plan->leaves);
        self::assertSame(10_000, $ceramicBought->plan->leaves[self::CERAMIC_POWDER]->value);

        $alloyBought = $this->planning->planWithPurchasesOf($project, $this->owner, [self::FERNITE_ALLOY]);

        self::assertSame(3, $this->computations);
        self::assertSame(10_000, $alloyBought->plan->leaves[self::FERNITE_ALLOY]->value);
        self::assertArrayNotHasKey(self::CERAMIC_POWDER, $alloyBought->plan->leaves);
    }

    private function assertOnlyTheFixedRunsProjectIsStored(IndustryProject $projectOutOfScope): void
    {
        $inScope = $this->fixedRunsProjectOf(self::FERNITE_CARBIDE, 100);
        $this->planning->planOf($inScope, $this->owner);
        $this->planning->planOf($inScope, $this->owner);
        self::assertSame(1, $this->computations);
        self::assertCount(1, $this->pool->getValues());

        $this->planning->planOf($projectOutOfScope, $this->owner);
        $this->planning->planOf($projectOutOfScope, $this->owner);

        self::assertSame(3, $this->computations);
        self::assertCount(1, $this->pool->getValues());
    }

    private function fixedRunsProjectOf(int $typeId, int $runs): IndustryProject
    {
        $project = $this->soloProjectOf([[$typeId, $runs, 0, 0]]);
        $project->changeProductionSettings($project->getProductionSettings()->withFixedRuns(true));

        return $project;
    }

    private function refinery(float $facilityTaxRate): ProductionStructure
    {
        return ProductionStructures::tataraWithFacilityTax('refinery', SecurityClass::NullSec, self::REFINERY_SYSTEM, $facilityTaxRate);
    }

    private function runsOf(PlannedProduction $planned, int $typeId): array
    {
        return array_map(static fn ($job): int => $job->runs->value, $planned->plan->jobsFor($typeId));
    }

    private function stockAndRunsOfTheAlloy(PlannedProduction $planned): array
    {
        $alloy = $planned->plan->intermediates[self::FERNITE_ALLOY];

        return [$alloy->consumedStock->value, $alloy->totalRuns()];
    }
}
