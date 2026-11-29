<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryProjectParticipant;
use App\Entity\Sde\IndustryActivity;
use App\Entity\Sde\IndustryActivityMaterial;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\IndustryBlueprint;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Enum\IndustryActivityType;
use App\Exception\InventionProbabilityMissingException;
use App\Exception\TypeMissingFromSdeException;
use App\Industry\Application\CostMode;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\LeafCost;
use App\Industry\Application\ProductionCostCalculator;
use App\Industry\Application\ProductionCostRequest;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\TimeEfficiency;
use App\Industry\Infrastructure\Sde\SdeBlueprintCatalog;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityMaterialRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Repository\Sde\IndustryBlueprintRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\Project\IndustryProjectService;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Service\Industry\InventionService;
use App\Service\JitaMarketService;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Tests\Unit\Service\Industry\ProducerOfStub;

#[CoversClass(IndustryProjectService::class)]
#[AllowMockObjectsWithoutExpectations]
final class GroupIndustryBomGoldenCharacterizationTest extends TestCase
{
    private const string SDE_RECIPES_FIXTURE = __DIR__.'/../../../../Fixtures/Golden/sde-blueprint-recipes.json';
    private const string NOMAD_GOLDEN = __DIR__.'/../../../../Fixtures/Golden/nomad-1run-me10-no-structure.ravworks.json';
    private const int BLUEPRINT_TYPE_ID_OFFSET = 1_000_000;
    private const string OWNER_ID = '01890a5d-ac96-774b-bcce-b302099a8057';
    private const string PERSISTED_LINE_IDENTIFIER_FORMAT = '10000000-0000-4000-8000-%012d';

    private const int NITROGEN_FUEL_BLOCK = 4051;
    private const int HYDROGEN_FUEL_BLOCK = 4246;
    private const int HELIUM_FUEL_BLOCK = 4247;
    private const int FERNITE_CARBIDE = 16673;
    private const int FERNITE_ALLOY = 16656;
    private const int CERAMIC_POWDER = 16660;
    private const int FULLERIDES = 16679;
    private const int CARBON_POLYMERS = 16659;
    private const int PLATINUM_TECHNITE = 16662;
    private const int HAIL_L = 12779;
    private const int RAM_AMMUNITION_TECH = 11476;
    private const int MORPHITE = 11399;
    private const int FENRIR = 20189;
    private const int CAPITAL_PROPULSION_ENGINE = 21009;
    private const int WIDOW = 22436;
    private const int TITANIUM_DIBORITE_ARMOR_PLATE = 11544;
    private const int NOMAD = 28846;
    private const int NITROGEN_ISOTOPES = 17888;
    private const int ROBOTICS = 9848;
    private const int OXYGEN = 3683;
    private const int HYDROGEN_ISOTOPES = 17889;
    private const int OXYGEN_ISOTOPES = 17887;
    private const int COOLANT = 9832;
    private const int COMPOSITE_GROUP_ID = 429;
    private const int DEPLETED_URANIUM_L = 197;
    private const int DEPLETED_URANIUM_L_BLUEPRINT = 898;
    private const int DATACORE_NUCLEAR_PHYSICS = 20423;
    private const int DATACORE_MECHANICAL_ENGINEERING = 20424;
    private const float HAIL_L_BASE_PROBABILITY = 0.34;
    private const int HAIL_L_INVENTED_BPC_RUNS = 10;
    private const int NUCLEAR_PHYSICS_PER_ATTEMPT = 1;
    private const int MECHANICAL_ENGINEERING_PER_ATTEMPT = 2;
    private const int HAIL_L_CRATE = 990_001;
    private const int DATACORE_RESEARCH_KIT = 990_002;
    private const int PROTOTYPE_AMMUNITION_L = 990_003;
    private const int SELF_REPAIRING_HULL = 990_004;
    private const int HULL_REPAIR_NANITE = 990_005;
    private const int TACTICAL_DESTROYER = 990_006;
    private const int INTACT_HULL_SECTION = 990_007;
    private const int STRATEGIC_CRUISER_SUBSYSTEM = 990_008;
    private const int MALFUNCTIONING_HULL_SECTION = 990_009;
    private const float PROTOTYPE_AMMUNITION_L_BASE_PROBABILITY = 0.4;
    private const int PROTOTYPE_AMMUNITION_L_INVENTED_BPC_RUNS = 5;
    private const int SYNTHETIC_MAX_PRODUCTION_LIMIT = 300;
    private const int SYNTHETIC_BASE_TIME_SECONDS = 1_200;
    private const int HAIL_L_MANUFACTURING_LINES_OF_THIRTY_FIVE_THOUSAND_RUNS = 3_500;

    private const array DEPLETED_URANIUM_L_RECIPE = [
        'name' => 'Depleted Uranium L',
        'activity' => 'manufacturing',
        'outputPerRun' => 100,
        'maxProductionLimit' => 200,
        'hasCopyActivity' => true,
        'baseTimeSeconds' => 900,
        'materials' => ['34' => 458, '35' => 580],
    ];

    private const array INVENTION_TYPE_NAMES = [
        self::DEPLETED_URANIUM_L => 'Depleted Uranium L',
        self::DATACORE_NUCLEAR_PHYSICS => 'Datacore - Nuclear Physics',
        self::DATACORE_MECHANICAL_ENGINEERING => 'Datacore - Mechanical Engineering',
    ];

    private const array NITROGEN_FUEL_BLOCK_ONE_RUN_ME_TEN = [44 => 4, 3683 => 20, 3689 => 4, 9832 => 9, 9848 => 1, 16272 => 153, 16273 => 315, 16275 => 18, 17888 => 405];

    private const array NITROGEN_FUEL_BLOCK_TWENTY_FIVE_RUNS_ME_TEN = [44 => 90, 3683 => 495, 3689 => 90, 9832 => 203, 9848 => 25, 16272 => 3825, 16273 => 7875, 16275 => 450, 17888 => 10125];

    private const array FERNITE_CARBIDE_ONE_RUN = [
        44 => 4, 3683 => 20, 3689 => 4, 9832 => 9, 9848 => 1, 16272 => 153, 16273 => 315, 16275 => 18,
        16635 => 100, 16636 => 100, 16639 => 100, 16642 => 100, 17889 => 405,
    ];

    private const array HAIL_L_ONE_RUN = [
        34 => 501, 35 => 400, 36 => 200, 37 => 74, 38 => 33, 44 => 12, 3683 => 60, 3689 => 12, 9832 => 27, 9848 => 3,
        11399 => 15, 16272 => 459, 16273 => 945, 16274 => 405, 16275 => 54, 16633 => 100, 16635 => 100,
        16636 => 200, 16639 => 100, 16642 => 100, 16644 => 100, 16649 => 100, 17888 => 405, 17889 => 405,
        self::DATACORE_NUCLEAR_PHYSICS => 1, self::DATACORE_MECHANICAL_ENGINEERING => 2,
    ];

    private array $sde;

    private array $jitaPrices = [];

    private array $pricedTypeIds = [];

    private array $maxProductionLimitOverrides = [];

    private array $productTypeIdsWithoutIndustryBlueprint = [];

    private array $typeIdsWithoutSdeName = [];

    private array $otherInventions = [];

    private array $inventionsBySource = [];

    private array $ownerStructures = [];

    private array $manufacturingRigCategories = [];

    private ?array $contributedBomItemIdsInTheDatabase = null;

    private array $projectsQueriedForTheirContributedBomItems = [];

    private int $persistedLineCount = 0;

    private InMemoryUserProductionStructures $userStructures;
    private Connection $connection;
    private EntityManagerInterface $entityManager;
    private JitaMarketService $jitaMarketService;
    private IndustryProjectService $service;
    private User $owner;

    protected function setUp(): void
    {
        $this->sde = json_decode((string) file_get_contents(self::SDE_RECIPES_FIXTURE), true, flags: \JSON_THROW_ON_ERROR);
        foreach (self::INVENTION_TYPE_NAMES as $typeId => $typeName) {
            $this->sde['typeNames'][(string) $typeId] = $typeName;
        }
        $this->sde['recipes'][(string) self::DEPLETED_URANIUM_L] = self::DEPLETED_URANIUM_L_RECIPE;

        $this->connection = $this->createMock(Connection::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getConnection')->willReturn($this->connection);
        $typeRepository = $this->typeRepositoryOnGoldenSde();
        $this->entityManager->method('getRepository')->willReturnCallback(
            static fn (string $className): ?InvTypeRepository => $className === InvType::class ? $typeRepository : null,
        );

        $this->jitaMarketService = $this->createMock(JitaMarketService::class);
        $this->jitaMarketService->method('getCheapestPercentilePrices')->willReturnCallback(function (array $typeIds): array {
            $this->pricedTypeIds[] = $typeIds;
            $prices = [];
            foreach ($typeIds as $typeId) {
                $prices[$typeId] = $this->jitaPrices[$typeId] ?? null;
            }

            return $prices;
        });

        $this->owner = $this->createStub(User::class);
        $this->owner->method('getId')->willReturn(Uuid::fromString(self::OWNER_ID));
        $this->service = $this->serviceInventing(self::HAIL_L_BASE_PROBABILITY);
    }

    #[Group('issue-141')]
    public function testTwentyFiveRunsOfNitrogenFuelBlockGiveABomOfTwentyFiveRunsAndTheMaterialsOfAllOfThem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 25, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [44, 'Enriched Uranium', 90],
                [3683, 'Oxygen', 495],
                [3689, 'Mechanical Parts', 90],
                [9832, 'Coolant', 203],
                [9848, 'Robotics', 25],
                [16272, 'Heavy Water', 3825],
                [16273, 'Liquid Ozone', 7875],
                [16275, 'Strontium Clathrates', 450],
                [17888, 'Nitrogen Isotopes', 10125],
            ],
            array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getTypeId(), $bomItem->getTypeName(), $bomItem->getRequiredQuantity()],
                $this->sortedMaterialBomItems($project),
            ),
        );
        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 25, 25, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 25, 1_000, null],
            ],
            $this->jobsIgnoringMeAndTe($project),
        );
        self::assertCount(11, $project->getBomItems());
    }

    #[Group('issue-141')]
    #[Group('issue-1450')]
    public function testTwoHundredFiftyRunsOfNitrogenFuelBlockAreSplitIntoTwoEvenJobsAndTwoCopiesUnderTheMaxProductionLimitWithMaterialsRecomputedJobByJob(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 250, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 125, 0, 0, 125, null],
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 125, 0, 0, 125, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 125, 10, 20, 5_000, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 125, 10, 20, 5_000, null],
            ],
            $this->jobs($project),
        );
        self::assertSame(
            [44 => 900, 3683 => 4950, 3689 => 900, 9832 => 2026, 9848 => 250, 16272 => 38250, 16273 => 78750, 16275 => 4500, 17888 => 101250],
            $this->materials($project),
        );
    }

    #[Group('issue-141')]
    #[Group('issue-1450')]
    public function testOneRunOfNomadBuysTheLeavesOfThePlanWithTheCoolantOfTheHydrogenFuelBlockSplitUnderItsMaxProductionLimit(): void
    {
        $project = $this->projectOf([[self::NOMAD, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        $golden = json_decode((string) file_get_contents(self::NOMAD_GOLDEN), true, 512, \JSON_THROW_ON_ERROR);
        $expectedMaterials = [];
        foreach ($golden['expected']['leaves'] as $leaf) {
            $expectedMaterials[$leaf['typeId']] = $leaf['quantity'];
        }
        $expectedMaterials[self::COOLANT] = 4693;
        ksort($expectedMaterials);
        self::assertSame(17820, $this->materials($project)[self::OXYGEN_ISOTOPES] ?? null);
        self::assertSame($expectedMaterials, $this->materials($project));
        self::assertCount(63, $this->materialBomItems($project));
        self::assertCount(101, $this->jobBomItems($project));
        self::assertSame([161, 161], $this->runsOf($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing'));
        self::assertSame([161, 161], $this->runsOf($project, self::HYDROGEN_FUEL_BLOCK, 'copy'));
    }

    #[Group('issue-141')]
    #[DataProvider('severalUnitsPerRunItemProvider')]
    public function testGroupBomOfAProductOfSeveralUnitsPerRunHasTheLeavesOfTheProductionCostCalculatorInPlanMode(int $productTypeId, int $runs, array $expectedMaterials): void
    {
        $project = $this->projectOf([[$productTypeId, $runs, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        $productionCost = (new ProductionCostCalculator(
            InMemoryBlueprintCatalog::fromSdeFixture(),
            new InMemoryInventionCatalog(),
            new InMemoryMarketPrices([]),
            new InMemoryAdjustedPrices([]),
            InMemorySystemCostIndices::none(),
            new InMemoryRigCategories(),
        ))->costOf(new ProductionCostRequest(
            productTypeId: $productTypeId,
            runs: new Runs($runs),
            efficiency: new BlueprintEfficiency(new MaterialEfficiency(10), new TimeEfficiency(20)),
            mode: CostMode::Plan,
            structures: [],
            favoriteSystems: FavoriteSystems::none(),
        ));
        $calculatorLeaves = array_map(static fn (LeafCost $leaf): int => (int) $leaf->quantity, $productionCost->leaves);
        ksort($calculatorLeaves);

        self::assertSame($expectedMaterials, $calculatorLeaves);
        self::assertSame($calculatorLeaves, $this->materials($project));
    }

    public static function severalUnitsPerRunItemProvider(): iterable
    {
        yield 'twenty-five runs of Nitrogen Fuel Block, forty units per run' => [self::NITROGEN_FUEL_BLOCK, 25, self::NITROGEN_FUEL_BLOCK_TWENTY_FIVE_RUNS_ME_TEN];
        yield 'one run of Fernite Carbide, ten thousand units per run' => [self::FERNITE_CARBIDE, 1, self::FERNITE_CARBIDE_ONE_RUN];
    }

    #[Group('issue-23')]
    public function testFinalManufacturingJobCarriesTheMeAndTeOfTheProjectItem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
    }

    #[Group('issue-23')]
    public function testFinalManufacturingJobCarriesTheTeZeroOfTheProjectItem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 0, 40, null],
            ],
            $this->jobs($project),
        );
    }

    #[Group('issue-23')]
    public function testMaterialsOfTheBomFollowTheMeOfTheProjectItemAndIgnoreItsTe(): void
    {
        $projectAtTeTwenty = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);
        $projectAtTeZero = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 0]]);

        $this->service->buildBom($projectAtTeTwenty, $this->owner);
        $this->service->buildBom($projectAtTeZero, $this->owner);

        self::assertSame(self::NITROGEN_FUEL_BLOCK_ONE_RUN_ME_TEN, $this->materials($projectAtTeTwenty));
        self::assertSame($this->materials($projectAtTeTwenty), $this->materials($projectAtTeZero));
    }

    #[Group('issue-23')]
    public function testFinalManufacturingJobOfAT2ProductCarriesTheMeAndTeOfTheProjectItem(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::HAIL_L, 'manufacturing', 'final', 1, 2, 4, 5_000, null]],
            $this->jobsOfTypeAndActivity($project, self::HAIL_L, 'manufacturing'),
        );
    }

    #[Group('issue-23')]
    public function testFinalReactionJobKeepsMeZeroAndTeZero(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::FERNITE_CARBIDE, 'reaction', 'final', 1, 0, 0, 10_000, null]],
            $this->jobsOfType($project, self::FERNITE_CARBIDE),
        );
    }

    #[Group('issue-23')]
    #[Group('issue-141')]
    #[Group('issue-49')]
    public function testTwoReactionItemsOfTheSameProductAtDifferentMeGetOneFinalJobEachAtMeZeroAndTeZero(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 1, 0, 0], [self::FERNITE_CARBIDE, 2, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::FERNITE_CARBIDE, 'reaction', 'final', 1, 0, 0, 10_000, null],
                [self::FERNITE_CARBIDE, 'reaction', 'final', 2, 0, 0, 20_000, null],
            ],
            $this->jobsOfType($project, self::FERNITE_CARBIDE),
        );
    }

    #[Group('issue-141')]
    public function testStructureOfTheOwnerReducesTheMaterialsOfTheJobByTheBonusForItsProduct(): void
    {
        $this->ownerStructures = [
            ProductionStructures::raitaru('owner-raitaru', SecurityClass::NullSec, null, '2026-01-01 00:00:00', ProductionStructures::manufacturingRig(2.0, 'ammunition')),
        ];
        $this->manufacturingRigCategories = [self::NITROGEN_FUEL_BLOCK => 'ammunition'];
        $service = $this->serviceInventing(self::HAIL_L_BASE_PROBABILITY);
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $service->buildBom($project, $this->owner);

        self::assertSame(
            [44 => 4, 3683 => 19, 3689 => 4, 9832 => 8, 9848 => 1, 16272 => 146, 16273 => 299, 16275 => 18, 17888 => 385],
            $this->materials($project),
        );
        self::assertSame([self::OWNER_ID], $this->userStructures->requestedUserIds);
    }

    #[Group('issue-23')]
    public function testSameProductOnTwoItemsAtDifferentMeAndTeGetsOneFinalJobPerItem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 2, 0, 0, 2, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 0, 0, 40, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
    }

    #[Group('issue-23')]
    public function testSameProductOnTwoItemsAtDifferentMeAddsTheMaterialsOfEachItemAtItsOwnMe(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [44 => 8, 3683 => 42, 3689 => 8, 9832 => 18, 9848 => 2, 16272 => 323, 16273 => 665, 16275 => 38, 17888 => 855],
            $this->materials($project),
        );
    }

    #[Group('issue-23')]
    #[Group('issue-141')]
    #[Group('issue-49')]
    public function testSameProductOnTwoItemsAtTheSameMeAndTeGetsOneFinalJobPerItemWhoseMaterialsAreRoundedSeparately(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 2, 2, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 40, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 40, null],
            ],
            $this->jobsIgnoringMeAndTe($project),
        );
        self::assertSame(
            [44 => 8, 3683 => 40, 3689 => 8, 9832 => 18, 9848 => 2, 16272 => 306, 16273 => 630, 16275 => 36, 17888 => 810],
            $this->materials($project),
        );
    }

    #[Group('issue-49')]
    public function testTwentyItemsOfTheSameProductMakeTwentyFinalJobsOfTheirOwnRuns(): void
    {
        $project = $this->projectOf(array_fill(0, 20, [self::NITROGEN_FUEL_BLOCK, 3, 10, 20]));

        $this->service->buildBom($project, $this->owner);

        $finalJobs = array_values(array_filter(
            $this->jobsOfTypeAndActivity($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'),
            static fn (array $job): bool => 'final' === $job[2],
        ));
        self::assertCount(20, $finalJobs);
        self::assertSame([3], array_values(array_unique(array_column($finalJobs, 3))));
    }

    public function testSameProductOnTwoItemsAtTheSameTeButDifferentMeGetsOneFinalJobPerItem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1, 8, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 2, 0, 0, 2, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 8, 20, 40, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
    }

    public function testSameProductOnTwoItemsAtTheSameMeButDifferentTeGetsOneFinalJobPerItem(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1, 10, 14]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 2, 0, 0, 2, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 14, 40, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
    }

    public function testTwoProductsOnItemsAtTheSameMeAndTeEachGetTheirOwnFinalJob(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::HYDROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
                [self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
    }

    public function testProjectItemAtMeZeroKeepsTheBaseQuantitiesOfTheBlueprint(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [44 => 4, 3683 => 22, 3689 => 4, 9832 => 9, 9848 => 1, 16272 => 170, 16273 => 350, 16275 => 20, 17888 => 450],
            $this->materials($project),
        );
    }

    #[Group('issue-141')]
    public function testTenRunsOfFerniteCarbideGiveTenReactionRuns(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 10, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::FERNITE_CARBIDE, 'reaction', 'final', 10, 0, 0, 100_000, null]],
            array_values(array_filter($this->jobs($project), static fn (array $job): bool => $job[2] === 'final')),
        );
    }

    #[Group('issue-141')]
    public function testOneRunOfFerniteCarbideBuildsTheHydrogenFuelBlockOfItsThreeConsumersInOneRun(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(self::FERNITE_CARBIDE_ONE_RUN, $this->materials($project));
        self::assertSame(
            [
                [self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::FERNITE_CARBIDE],
                [self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'component', 1, 10, 20, 40, self::FERNITE_CARBIDE],
                [self::FERNITE_ALLOY, 'reaction', 'component', 1, 0, 0, 200, self::FERNITE_CARBIDE],
                [self::CERAMIC_POWDER, 'reaction', 'component', 1, 0, 0, 200, self::FERNITE_CARBIDE],
                [self::FERNITE_CARBIDE, 'reaction', 'final', 1, 0, 0, 10_000, null],
            ],
            $this->jobs($project),
        );
    }

    #[Group('issue-141')]
    public function testOneRunOfHailLBuildsEachFuelBlockOnceForAllItsConsumers(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(self::HAIL_L_ONE_RUN, $this->materials($project));
        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::FULLERIDES],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'component', 1, 10, 20, 40, self::FULLERIDES],
                [self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::FERNITE_CARBIDE],
                [self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'component', 1, 10, 20, 40, self::FERNITE_CARBIDE],
                [self::HELIUM_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::CARBON_POLYMERS],
                [self::HELIUM_FUEL_BLOCK, 'manufacturing', 'component', 1, 10, 20, 40, self::CARBON_POLYMERS],
                [self::RAM_AMMUNITION_TECH, 'copy', 'blueprint', 1, 0, 0, 1, self::HAIL_L],
                [self::RAM_AMMUNITION_TECH, 'manufacturing', 'component', 1, 10, 20, 100, self::HAIL_L],
                [self::HAIL_L, 'manufacturing', 'final', 1, 2, 4, 5_000, null],
                [self::FERNITE_ALLOY, 'reaction', 'component', 1, 0, 0, 200, self::FERNITE_CARBIDE],
                [self::CARBON_POLYMERS, 'reaction', 'component', 1, 0, 0, 200, self::FULLERIDES],
                [self::CERAMIC_POWDER, 'reaction', 'component', 1, 0, 0, 200, self::FERNITE_CARBIDE],
                [self::PLATINUM_TECHNITE, 'reaction', 'component', 1, 0, 0, 200, self::FULLERIDES],
                [self::FERNITE_CARBIDE, 'reaction', 'component', 1, 0, 0, 10_000, self::HAIL_L],
                [self::FULLERIDES, 'reaction', 'component', 1, 0, 0, 3_000, self::HAIL_L],
            ],
            array_values(array_filter($this->jobs($project), static fn (array $job): bool => !in_array($job[0], [self::HAIL_L, self::DEPLETED_URANIUM_L], true) || $job[1] === 'manufacturing')),
        );
        self::assertSame($this->hailLInventionJobs(1), $this->inventionJobs($project));
    }

    #[Group('issue-105')]
    public function testOneManufacturingRunOfHailLIsInventedInOneAttemptFromOneCopyOfTheT1BlueprintWithItsDatacores(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([], $this->jobsOfTypeAndActivity($project, self::HAIL_L, 'copy'));
        self::assertSame($this->hailLInventionJobs(1), $this->inventionJobs($project));
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 1], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 2]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    public function testInventionNamesTheT2ProductAndTheCopyNamesTheT1Product(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [['Hail L'], ['Depleted Uranium L']],
            [
                array_map(static fn (IndustryProjectBomLine $bomItem): string => $bomItem->getTypeName(), $this->jobsOf($project, self::HAIL_L, 'invention')),
                array_map(static fn (IndustryProjectBomLine $bomItem): string => $bomItem->getTypeName(), $this->jobsOf($project, self::DEPLETED_URANIUM_L, 'copy')),
            ],
        );
    }

    #[Group('issue-105')]
    public function testDatacoresArePricedFromJitaLikeTheOtherMaterials(): void
    {
        $this->jitaPrices = [self::DATACORE_NUCLEAR_PHYSICS => 68_500.0, self::DATACORE_MECHANICAL_ENGINEERING => 91_200.0, self::MORPHITE => 7_350.0];
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        $estimatedPrices = [];
        foreach ($this->materialBomItems($project) as $bomItem) {
            $estimatedPrices[$bomItem->getTypeId()] = $bomItem->getEstimatedPrice();
        }
        $estimatedPrices = array_intersect_key($estimatedPrices, array_flip([self::MORPHITE, self::DATACORE_NUCLEAR_PHYSICS, self::DATACORE_MECHANICAL_ENGINEERING]));
        ksort($estimatedPrices);
        self::assertSame(
            [self::MORPHITE => 7_350.0, self::DATACORE_NUCLEAR_PHYSICS => 68_500.0, self::DATACORE_MECHANICAL_ENGINEERING => 91_200.0],
            $estimatedPrices,
        );
        self::assertCount(1, $this->pricedTypeIds);
        self::assertContains(self::DATACORE_NUCLEAR_PHYSICS, $this->pricedTypeIds[0]);
        self::assertContains(self::DATACORE_MECHANICAL_ENGINEERING, $this->pricedTypeIds[0]);
    }

    #[Group('issue-105')]
    #[Group('issue-141')]
    public function testTenRunsOfHailLAreInventedForTheirTenManufacturingRuns(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 10, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[10], [3], [3]],
            [
                $this->runsOf($project, self::HAIL_L, 'manufacturing'),
                $this->runsOf($project, self::HAIL_L, 'invention'),
                $this->runsOf($project, self::DEPLETED_URANIUM_L, 'copy'),
            ],
        );
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 3], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 6]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    #[Group('issue-141')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testThirtyFiveThousandRunsOfHailLAreSplitIntoJobsOfTenRunsAndInventedForAllTheirManufacturingRuns(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 35_000, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            array_fill(0, self::HAIL_L_MANUFACTURING_LINES_OF_THIRTY_FIVE_THOUSAND_RUNS, [self::HAIL_L, 'manufacturing', 'final', 10, 2, 4, 50_000, null]),
            $this->jobsOfTypeAndActivity($project, self::HAIL_L, 'manufacturing'),
        );
        self::assertSame(
            [
                [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', 197, 0, 0, 197, null],
                ...array_fill(0, 51, [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', 198, 0, 0, 198, null]),
                [self::HAIL_L, 'invention', 'blueprint', 10_295, 0, 0, 10_295, null],
            ],
            $this->inventionJobs($project),
        );
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 10_295], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 20_590]],
            $this->datacoreLines($project),
        );
        self::assertCount(3_696, $project->getBomItems());
    }

    #[Group('issue-105')]
    public function testNotInventedProductKeepsTheCopyOfItsBlueprintAndGetsNoInventionNorDatacore(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
        self::assertSame(self::NITROGEN_FUEL_BLOCK_ONE_RUN_ME_TEN, $this->materials($project));
    }

    #[Group('issue-105')]
    #[Group('issue-141')]
    public function testIntermediatesOfAnInventedProductKeepTheCopyOfTheirBlueprint(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::FULLERIDES],
                [self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::FERNITE_CARBIDE],
                [self::HELIUM_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, self::CARBON_POLYMERS],
                [self::RAM_AMMUNITION_TECH, 'copy', 'blueprint', 1, 0, 0, 1, self::HAIL_L],
            ],
            array_values(array_filter(
                $this->jobs($project),
                static fn (array $job): bool => $job[1] === 'copy' && !in_array($job[0], [self::HAIL_L, self::DEPLETED_URANIUM_L], true),
            )),
        );
    }

    #[Group('issue-105')]
    public function testInventionWithoutProbabilityThrowsNamingTheT2ProductAndTheT1BlueprintAndLeavesTheBomEmpty(): void
    {
        $service = $this->serviceInventing(null);
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::HAIL_L, 1, 2, 4]]);

        $missingProbability = null;
        try {
            $service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $missingProbability = $exception;
        }

        self::assertInstanceOf(InventionProbabilityMissingException::class, $missingProbability);
        self::assertMatchesRegularExpression('/\b'.self::HAIL_L.'\b/', $missingProbability->getMessage());
        self::assertMatchesRegularExpression('/\b'.self::DEPLETED_URANIUM_L_BLUEPRINT.'\b/', $missingProbability->getMessage());
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-105')]
    public function testInventionWithoutProbabilityPersistsNoProject(): void
    {
        [$failure, $persisted] = $this->inventionFailure($this->serviceInventing(null));

        self::assertInstanceOf(InventionProbabilityMissingException::class, $failure);
        self::assertSame([], $persisted);
    }

    #[Group('issue-105')]
    #[Group('issue-141')]
    public function testTwoHailLItemsOfOneAndSevenManufacturingRunsShareOneInventionAndOneT1CopySizedOnTheirSum(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::HAIL_L, 7, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[1, 2, 4], [7, 0, 0]],
            $this->sortedJobs(array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getRuns(), $bomItem->getMeLevel(), $bomItem->getTeLevel()],
                $this->jobsOf($project, self::HAIL_L, 'manufacturing'),
            )),
        );
        self::assertSame($this->hailLInventionJobs(3), $this->inventionJobs($project));
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 3], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 6]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    #[Group('issue-141')]
    public function testTwoHailLItemsOfSevenManufacturingRunsEachNeedFiveAttemptsOnTheirSum(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 7, 2, 4], [self::HAIL_L, 7, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[7, 0, 0], [7, 2, 4]],
            $this->sortedJobs(array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getRuns(), $bomItem->getMeLevel(), $bomItem->getTeLevel()],
                $this->jobsOf($project, self::HAIL_L, 'manufacturing'),
            )),
        );
        self::assertSame($this->hailLInventionJobs(5), $this->inventionJobs($project));
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 5], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 10]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    public function testManufacturingRunsExactlyCoveredByTheExpectedInventedRunsNeedNoExtraAttempt(): void
    {
        $this->addManufacturingRecipe(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 1, [(string) self::MORPHITE => 6]);
        $this->otherInventions[self::PROTOTYPE_AMMUNITION_L] = self::inventionFromDepletedUraniumL(
            self::PROTOTYPE_AMMUNITION_L,
            0.5,
            10,
            [self::DATACORE_NUCLEAR_PHYSICS => 3, self::DATACORE_MECHANICAL_ENGINEERING => 4],
        );
        $project = $this->projectOf([[self::PROTOTYPE_AMMUNITION_L, 5, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::PROTOTYPE_AMMUNITION_L, 'invention', 'blueprint', 1, 0, 0, 1, null],
                [self::PROTOTYPE_AMMUNITION_L, 'manufacturing', 'final', 5, 0, 0, 5, null],
            ],
            $this->jobs($project),
        );
        self::assertSame([[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 3], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 4]], $this->datacoreLines($project));
    }

    #[Group('issue-1473')]
    public function testInventionFromARelicHasNoCopyLineAndConsumesOneRelicPerAttempt(): void
    {
        $this->addTacticalDestroyerInventedFromARelic();
        $project = $this->projectOf([[self::TACTICAL_DESTROYER, 20, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::TACTICAL_DESTROYER, 'invention', 'blueprint', 4, 0, 0, 4, null]],
            array_values(array_filter($this->jobs($project), static fn (array $job): bool => in_array($job[1], ['invention', 'copy'], true))),
        );
        self::assertSame([], $this->jobsOfTypeAndActivity($project, self::INTACT_HULL_SECTION, 'copy'));
        self::assertSame([], $this->jobsOfTypeAndActivity($project, self::TACTICAL_DESTROYER, 'copy'));
        self::assertSame(
            [[self::INTACT_HULL_SECTION, 'Intact Hull Section', 4]],
            array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getTypeId(), $bomItem->getTypeName(), $bomItem->getRequiredQuantity()],
                $this->materialBomItemsOf($project, self::INTACT_HULL_SECTION),
            ),
        );
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 8], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 12]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-1473')]
    public function testCreatingAProjectOfAProductInventedFromARelicPersistsTheProjectWithItsInventionLine(): void
    {
        $this->addTacticalDestroyerInventedFromARelic();
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $this->entityManager->expects(self::once())->method('flush');

        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Tactical destroyer run',
            items: [['typeId' => self::TACTICAL_DESTROYER, 'typeName' => 'Tactical Destroyer', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20]],
        ));

        self::assertSame([$project], $persisted);
        self::assertSame([4], $this->runsOf($project, self::TACTICAL_DESTROYER, 'invention'));
        self::assertSame([], $this->jobsOfTypeAndActivity($project, self::INTACT_HULL_SECTION, 'copy'));
    }

    #[Group('issue-1473')]
    public function testTwoProductsInventedFromTwoDifferentRelicsGetOneRelicMaterialEachSizedOnTheirOwnAttempts(): void
    {
        $this->addTacticalDestroyerInventedFromARelic();
        $this->addManufacturingRecipe(self::STRATEGIC_CRUISER_SUBSYSTEM, 'Strategic Cruiser Subsystem', 1, [(string) self::MORPHITE => 9]);
        $this->sde['typeNames'][(string) self::MALFUNCTIONING_HULL_SECTION] = 'Malfunctioning Hull Section';
        $this->otherInventions[self::STRATEGIC_CRUISER_SUBSYSTEM] = [
            't1BlueprintTypeId' => self::MALFUNCTIONING_HULL_SECTION,
            't2BlueprintTypeId' => self::STRATEGIC_CRUISER_SUBSYSTEM + self::BLUEPRINT_TYPE_ID_OFFSET,
            'probability' => 0.21,
            'baseRuns' => 10,
            'materials' => [['typeId' => self::DATACORE_NUCLEAR_PHYSICS, 'typeName' => 'Datacore - Nuclear Physics', 'quantity' => 5]],
        ];
        $project = $this->projectOf([[self::TACTICAL_DESTROYER, 20, 0, 0], [self::STRATEGIC_CRUISER_SUBSYSTEM, 10, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([4], $this->runsOf($project, self::TACTICAL_DESTROYER, 'invention'));
        self::assertSame([5], $this->runsOf($project, self::STRATEGIC_CRUISER_SUBSYSTEM, 'invention'));
        self::assertSame(
            [self::INTACT_HULL_SECTION => 4, self::MALFUNCTIONING_HULL_SECTION => 5],
            array_intersect_key($this->materials($project), [self::INTACT_HULL_SECTION => true, self::MALFUNCTIONING_HULL_SECTION => true]),
        );
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 33]],
            array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getTypeId(), $bomItem->getTypeName(), $bomItem->getRequiredQuantity()],
                $this->materialBomItemsOf($project, self::DATACORE_NUCLEAR_PHYSICS),
            ),
        );
    }

    #[Group('issue-1490')]
    public function testProductWithAChosenRelicConsumesThatRelicAndFollowsItsProbabilityRunsAndDatacores(): void
    {
        $this->addTacticalDestroyerInventedFromTwoRelics();
        $project = $this->projectOf([[self::TACTICAL_DESTROYER, 20, 0, 0]]);
        $project->getItems()->first()->setInventionSourceTypeId(self::MALFUNCTIONING_HULL_SECTION);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([10], $this->runsOf($project, self::TACTICAL_DESTROYER, 'invention'));
        self::assertSame(
            [self::MALFUNCTIONING_HULL_SECTION => 10],
            array_intersect_key($this->materials($project), [self::INTACT_HULL_SECTION => true, self::MALFUNCTIONING_HULL_SECTION => true]),
        );
        self::assertSame([[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 50]], $this->datacoreLines($project));
    }

    #[Group('issue-1490')]
    public function testProductWithoutAChosenRelicKeepsTheDefaultRelicWhenSeveralExist(): void
    {
        $this->addTacticalDestroyerInventedFromTwoRelics();
        $project = $this->projectOf([[self::TACTICAL_DESTROYER, 20, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([4], $this->runsOf($project, self::TACTICAL_DESTROYER, 'invention'));
        self::assertSame(
            [self::INTACT_HULL_SECTION => 4],
            array_intersect_key($this->materials($project), [self::INTACT_HULL_SECTION => true, self::MALFUNCTIONING_HULL_SECTION => true]),
        );
    }

    #[Group('issue-1490')]
    public function testCreatingAProjectWithAChosenRelicStoresItOnTheProductAndBuildsTheBomWithIt(): void
    {
        $this->addTacticalDestroyerInventedFromTwoRelics();

        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Tactical destroyer run',
            items: [['typeId' => self::TACTICAL_DESTROYER, 'typeName' => 'Tactical Destroyer', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20, 'inventionSourceTypeId' => self::MALFUNCTIONING_HULL_SECTION]],
        ));

        self::assertSame(self::MALFUNCTIONING_HULL_SECTION, $project->getItems()->first()->getInventionSourceTypeId());
        self::assertSame([10], $this->runsOf($project, self::TACTICAL_DESTROYER, 'invention'));
    }

    #[Group('issue-1490')]
    public function testCreatingAProjectWithoutAChosenRelicStoresNoRelic(): void
    {
        $this->addTacticalDestroyerInventedFromTwoRelics();

        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Tactical destroyer run',
            items: [['typeId' => self::TACTICAL_DESTROYER, 'typeName' => 'Tactical Destroyer', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20]],
        ));

        self::assertNull($project->getItems()->first()->getInventionSourceTypeId());
    }

    #[Group('issue-1490')]
    public function testCreatingAProjectWithABlueprintThatIsNotARelicOfTheProductIsRefusedAndPersistsNothing(): void
    {
        $this->addTacticalDestroyerInventedFromTwoRelics();
        $this->entityManager->expects(self::never())->method('persist');

        $this->expectException(\InvalidArgumentException::class);

        $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Tactical destroyer run',
            items: [['typeId' => self::TACTICAL_DESTROYER, 'typeName' => 'Tactical Destroyer', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20, 'inventionSourceTypeId' => self::MORPHITE]],
        ));
    }

    #[Group('issue-1490')]
    public function testCreatingAProjectWithARelicOnAProductThatIsNotInventedIsRefusedAndPersistsNothing(): void
    {
        $this->entityManager->expects(self::never())->method('persist');

        $this->expectException(\InvalidArgumentException::class);

        $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Fuel run',
            items: [['typeId' => self::NITROGEN_FUEL_BLOCK, 'typeName' => 'Nitrogen Fuel Block', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20, 'inventionSourceTypeId' => self::INTACT_HULL_SECTION]],
        ));
    }

    #[Group('issue-1490')]
    public function testCreatingAProjectWithTheT1BlueprintOfAProductInventedFromItIsRefusedBecauseItIsNotARelic(): void
    {
        $this->inventionsBySource[self::HAIL_L][self::DEPLETED_URANIUM_L_BLUEPRINT] = self::inventionFromDepletedUraniumL(
            self::HAIL_L,
            self::HAIL_L_BASE_PROBABILITY,
            self::HAIL_L_INVENTED_BPC_RUNS,
            [self::DATACORE_NUCLEAR_PHYSICS => self::NUCLEAR_PHYSICS_PER_ATTEMPT],
        );
        $this->entityManager->expects(self::never())->method('persist');

        $this->expectException(\InvalidArgumentException::class);

        $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Hail run',
            items: [['typeId' => self::HAIL_L, 'typeName' => 'Hail L', 'meLevel' => 0, 'teLevel' => 0, 'runs' => 20, 'inventionSourceTypeId' => self::DEPLETED_URANIUM_L_BLUEPRINT]],
        ));
    }

    #[Group('issue-105')]
    public function testZeroInventionProbabilityThrowsAsAMissingProbabilityAndPersistsNoProject(): void
    {
        [$failure, $persisted] = $this->inventionFailure($this->serviceInventing(0.0));

        self::assertInstanceOf(InventionProbabilityMissingException::class, $failure);
        self::assertSame([], $persisted);
    }

    #[Group('issue-105')]
    public function testZeroInventedBpcRunsThrowAsAMissingProbabilityAndPersistNoProject(): void
    {
        [$failure, $persisted] = $this->inventionFailure($this->serviceInventing(self::HAIL_L_BASE_PROBABILITY, 0));

        self::assertInstanceOf(InventionProbabilityMissingException::class, $failure);
        self::assertSame([], $persisted);
    }

    #[Group('issue-105')]
    public function testInventionOfAnIntermediateHangsUnderTheParentOfItsManufacturingJob(): void
    {
        $this->addManufacturingRecipe(self::HAIL_L_CRATE, 'Hail L Crate', 1, [(string) self::HAIL_L => 22_000]);
        $project = $this->projectOf([[self::HAIL_L_CRATE, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::HAIL_L, 'manufacturing', 'component', 5, 10, 20, 25_000, self::HAIL_L_CRATE]],
            $this->jobsOfTypeAndActivity($project, self::HAIL_L, 'manufacturing'),
        );
        self::assertSame(
            [
                [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', 2, 0, 0, 2, self::HAIL_L_CRATE],
                [self::HAIL_L, 'invention', 'blueprint', 2, 0, 0, 2, self::HAIL_L_CRATE],
            ],
            $this->inventionJobs($project),
        );
    }

    #[Group('issue-105')]
    public function testDatacoreAlsoNeededAsAMaterialOfAnotherTreeAddsBothQuantities(): void
    {
        $this->addManufacturingRecipe(self::DATACORE_RESEARCH_KIT, 'Datacore Research Kit', 1, [(string) self::DATACORE_NUCLEAR_PHYSICS => 4, (string) self::MORPHITE => 9]);
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::DATACORE_RESEARCH_KIT, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 5], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 2]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    public function testTwoT2ProductsInventedFromTheSameT1BlueprintShareOneT1CopyAndAddTheirAttemptsAndDatacores(): void
    {
        $this->addManufacturingRecipe(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 1, [(string) self::MORPHITE => 6]);
        $this->otherInventions[self::PROTOTYPE_AMMUNITION_L] = self::inventionFromDepletedUraniumL(
            self::PROTOTYPE_AMMUNITION_L,
            self::PROTOTYPE_AMMUNITION_L_BASE_PROBABILITY,
            self::PROTOTYPE_AMMUNITION_L_INVENTED_BPC_RUNS,
            [self::DATACORE_NUCLEAR_PHYSICS => 3, self::DATACORE_MECHANICAL_ENGINEERING => 4],
        );
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::PROTOTYPE_AMMUNITION_L, 3, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', 3, 0, 0, 3, null],
                [self::HAIL_L, 'invention', 'blueprint', 1, 0, 0, 1, null],
                [self::PROTOTYPE_AMMUNITION_L, 'invention', 'blueprint', 2, 0, 0, 2, null],
            ],
            $this->inventionJobs($project),
        );
        self::assertSame(
            [[self::DATACORE_NUCLEAR_PHYSICS, 'Datacore - Nuclear Physics', 7], [self::DATACORE_MECHANICAL_ENGINEERING, 'Datacore - Mechanical Engineering', 10]],
            $this->datacoreLines($project),
        );
    }

    #[Group('issue-105')]
    public function testDatacoreMissingFromTheSdeTypesThrowsAndLeavesTheBomEmpty(): void
    {
        $this->typeIdsWithoutSdeName = [self::DATACORE_MECHANICAL_ENGINEERING];
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        try {
            $this->service->buildBom($project, $this->owner);
            self::fail('Expected a TypeMissingFromSdeException');
        } catch (TypeMissingFromSdeException $exception) {
            self::assertSame([self::DATACORE_MECHANICAL_ENGINEERING], $exception->getMissingTypeIds());
        }
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-105')]
    public function testT1ProductMissingFromTheSdeTypesThrowsAndLeavesTheBomEmpty(): void
    {
        $this->typeIdsWithoutSdeName = [self::DEPLETED_URANIUM_L];
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);

        try {
            $this->service->buildBom($project, $this->owner);
            self::fail('Expected a TypeMissingFromSdeException');
        } catch (TypeMissingFromSdeException $exception) {
            self::assertSame([self::DEPLETED_URANIUM_L], $exception->getMissingTypeIds());
        }
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-106')]
    #[Group('issue-141')]
    public function testProjectItemAlsoNeededAsAnIntermediateKeepsItsFinalJobNextToTheIntermediateJobAndBuildsTheSharedFuelBlockOnce(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::FERNITE_CARBIDE, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::FERNITE_CARBIDE, 'reaction', 'component', 1, 0, 0, 10_000, self::HAIL_L],
                [self::FERNITE_CARBIDE, 'reaction', 'final', 1, 0, 0, 10_000, null],
            ],
            $this->jobsOfType($project, self::FERNITE_CARBIDE),
        );
        self::assertSame([self::HAIL_L, self::FERNITE_CARBIDE], $this->finalJobTypeIds($project));
        self::assertSame(
            [[1], [1], [1]],
            [
                $this->runsOf($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing'),
                $this->runsOf($project, self::HYDROGEN_FUEL_BLOCK, 'copy'),
                $this->runsOf($project, self::FERNITE_ALLOY, 'reaction'),
            ],
        );
        self::assertSame(405, $this->materials($project)[self::HYDROGEN_ISOTOPES] ?? null);
    }

    #[Group('issue-106')]
    public function testOrderOfTheProjectItemsLeavesTheJobsAndMaterialsOfTheBomUnchanged(): void
    {
        $intermediateFirstProject = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::FERNITE_CARBIDE, 1, 0, 0]]);
        $projectItemFirstProject = $this->projectOf([[self::FERNITE_CARBIDE, 1, 0, 0], [self::HAIL_L, 1, 2, 4]]);

        $this->service->buildBom($intermediateFirstProject, $this->owner);
        $this->service->buildBom($projectItemFirstProject, $this->owner);

        self::assertCount(18, $this->jobs($intermediateFirstProject));
        self::assertSame($this->jobs($intermediateFirstProject), $this->jobs($projectItemFirstProject));
        self::assertSame($this->materials($intermediateFirstProject), $this->materials($projectItemFirstProject));
    }

    #[Group('issue-106')]
    #[Group('issue-23')]
    #[Group('issue-141')]
    public function testManufacturedProjectItemAlsoNeededAsAnIntermediateKeepsItsFinalJobNextToTheIntermediateJob(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'component', 1, 10, 20, 40, self::FULLERIDES],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobsOfTypeAndActivity($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'),
        );
        self::assertSame([[self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 2, 0, 0, 2, null]], $this->jobsOfTypeAndActivity($project, self::NITROGEN_FUEL_BLOCK, 'copy'));
    }

    #[Group('issue-106')]
    #[Group('issue-105')]
    #[Group('issue-141')]
    public function testProjectItemAlsoNeededAsAnIntermediateBuysTheMaterialsOfBothJobsOnTheirAggregatedDemand(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4], [self::FERNITE_CARBIDE, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(self::HAIL_L_ONE_RUN, $this->materials($project));
    }

    public function testBlacklistedIntermediateBecomesAMaterialOfTheBom(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);
        $project->setBlacklistTypeIds([self::FERNITE_CARBIDE]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(2940, $this->materials($project)[self::FERNITE_CARBIDE] ?? null);
        self::assertSame([], $this->jobsOf($project, self::FERNITE_CARBIDE, 'reaction'));
        self::assertSame([], $this->jobsOf($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing'));
    }

    public function testBlacklistedGroupIsResolvedToItsPublishedTypesFromTheSde(): void
    {
        $this->connection->method('fetchAllAssociative')->willReturn([['type_id' => (string) self::FULLERIDES]]);
        $project = $this->projectOf([[self::HAIL_L, 1, 2, 4]]);
        $project->setBlacklistGroupIds([self::COMPOSITE_GROUP_ID]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(1176, $this->materials($project)[self::FULLERIDES] ?? null);
        self::assertSame([], $this->jobsOf($project, self::FULLERIDES, 'reaction'));
        self::assertSame([], $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'));
    }

    #[Group('issue-8')]
    public function testMaterialsTakeTheirEstimatedPriceFromJitaAndKeepNullWithoutAPrice(): void
    {
        $this->jitaPrices = [17888 => 512.5, 9848 => 76_000.0];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        $estimatedPrices = [];
        foreach ($this->materialBomItems($project) as $bomItem) {
            $estimatedPrices[$bomItem->getTypeId()] = $bomItem->getEstimatedPrice();
        }
        ksort($estimatedPrices);
        self::assertSame(
            [44 => null, 3683 => null, 3689 => null, 9832 => null, 9848 => 76_000.0, 16272 => null, 16273 => null, 16275 => null, 17888 => 512.5],
            $estimatedPrices,
        );
        self::assertCount(1, $this->pricedTypeIds);
        $pricedTypeIds = $this->pricedTypeIds[0];
        sort($pricedTypeIds);
        self::assertSame([44, 3683, 3689, 9832, 9848, 16272, 16273, 16275, 17888], $pricedTypeIds);
    }

    #[Group('issue-156')]
    public function testJobLinesCurrentlyHaveNoEstimatedPriceIssue156(): void
    {
        $this->jitaPrices = [17888 => 512.5, 9848 => 76_000.0, self::NITROGEN_FUEL_BLOCK => 18_250.0];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::NITROGEN_FUEL_BLOCK, 'copy', null], [self::NITROGEN_FUEL_BLOCK, 'manufacturing', null]],
            $this->sortedJobs(array_map(
                static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getTypeId(), (string) $bomItem->getActivityType(), $bomItem->getEstimatedPrice()],
                $this->jobBomItems($project),
            )),
        );
    }

    #[Group('issue-141')]
    #[Group('issue-1450')]
    public function testJobAboveTheMaxProductionLimitOfItsBlueprintIsSplitEvenlyAndEachJobGetsACopyOfAtMostTheLimit(): void
    {
        $this->maxProductionLimitOverrides = [self::CAPITAL_PROPULSION_ENGINE => 15];
        $project = $this->projectOf([[self::FENRIR, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 'copy', 'blueprint', 10, 0, 0, 10, self::FENRIR],
                [self::CAPITAL_PROPULSION_ENGINE, 'copy', 'blueprint', 10, 0, 0, 10, self::FENRIR],
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'component', 10, 10, 20, 10, self::FENRIR],
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'component', 10, 10, 20, 10, self::FENRIR],
            ],
            $this->jobsOfType($project, self::CAPITAL_PROPULSION_ENGINE),
        );
    }

    public function testJobAtTheMaxProductionLimitOfItsBlueprintIsNotSplit(): void
    {
        $this->maxProductionLimitOverrides = [self::CAPITAL_PROPULSION_ENGINE => 20];
        $project = $this->projectOf([[self::FENRIR, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 'copy', 'blueprint', 20, 0, 0, 20, self::FENRIR],
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'component', 20, 10, 20, 20, self::FENRIR],
            ],
            $this->jobsOfType($project, self::CAPITAL_PROPULSION_ENGINE),
        );
    }

    #[Group('issue-160')]
    #[Group('issue-141')]
    public function testManufacturingJobUnderTheMaxProductionLimitOfItsBlueprintInTheSdeIsNotSplit(): void
    {
        $project = $this->projectOf([[self::WIDOW, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::TITANIUM_DIBORITE_ARMOR_PLATE, 'copy', 'blueprint', 18_750, 0, 0, 18_750, self::WIDOW],
                [self::TITANIUM_DIBORITE_ARMOR_PLATE, 'manufacturing', 'component', 18_750, 10, 20, 18_750, self::WIDOW],
            ],
            $this->jobsOfType($project, self::TITANIUM_DIBORITE_ARMOR_PLATE),
        );
    }

    #[Group('issue-160')]
    #[Group('issue-141')]
    public function testReactionAboveTheMaxProductionLimitOfItsFormulaInTheSdeIsSplitEvenly(): void
    {
        $project = $this->projectOf([[self::FERNITE_ALLOY, 2_501, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::FERNITE_ALLOY, 'reaction', 'final', 833, 0, 0, 166_600, null],
                [self::FERNITE_ALLOY, 'reaction', 'final', 834, 0, 0, 166_800, null],
                [self::FERNITE_ALLOY, 'reaction', 'final', 834, 0, 0, 166_800, null],
            ],
            $this->jobsOfType($project, self::FERNITE_ALLOY),
        );
    }

    #[Group('issue-160')]
    #[Group('issue-141')]
    public function testBlueprintWithoutMaxProductionLimitInTheSdeThrowsNamingItAndLeavesTheBomEmpty(): void
    {
        $this->productTypeIdsWithoutIndustryBlueprint = [self::NITROGEN_FUEL_BLOCK];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/\b'.(self::NITROGEN_FUEL_BLOCK + self::BLUEPRINT_TYPE_ID_OFFSET).'\b/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
    }

    public static function maxProductionLimitBelowOneProvider(): iterable
    {
        yield 'max production limit of 0, as imported for a blueprint without limit' => [0, '/(?<![\w-])0(?!\w)/'];
        yield 'negative max production limit' => [-1, '/(?<!\w)-1(?!\w)/'];
    }

    #[Group('issue-160')]
    #[DataProvider('maxProductionLimitBelowOneProvider')]
    public function testBlueprintWithAMaxProductionLimitBelowOneThrowsNamingItAndTheLimitReadAndLeavesTheBomEmpty(int $maxProductionLimit, string $limitReadPattern): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => $maxProductionLimit];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\Throwable $throwable) {
            $failure = $throwable;
        }

        self::assertInstanceOf(\UnexpectedValueException::class, $failure);
        self::assertMatchesRegularExpression('/\bBlueprint '.(self::NITROGEN_FUEL_BLOCK + self::BLUEPRINT_TYPE_ID_OFFSET).'\b/', $failure->getMessage());
        self::assertMatchesRegularExpression($limitReadPattern, str_replace((string) (self::NITROGEN_FUEL_BLOCK + self::BLUEPRINT_TYPE_ID_OFFSET), '', $failure->getMessage()));
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-160')]
    public function testBlueprintWithAMaxProductionLimitOfOneBuildsTheBomOfOneRun(): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'copy', 'blueprint', 1, 0, 0, 1, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 10, 20, 40, null],
            ],
            $this->jobs($project),
        );
        self::assertSame(self::NITROGEN_FUEL_BLOCK_ONE_RUN_ME_TEN, $this->materials($project));
    }

    public static function planWithinTheBomLineLimitProvider(): iterable
    {
        yield 'two thousand four hundred ninety-five jobs, as many copies and nine materials' => [2_495, 4_999];
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[DataProvider('planWithinTheBomLineLimitProvider')]
    #[Group('issue-1450')]
    public function testPlanOfNitrogenFuelBlockAtAMaxProductionLimitOfOneWithinTheBomLineLimitIsBuilt(int $runs, int $bomLineCount): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, $runs, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertCount($bomLineCount, $project->getBomItems());
        self::assertCount($runs, $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'));
        self::assertCount($runs, $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'copy'));
        self::assertCount(9, $this->materialBomItems($project));
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testPlanOfFiveThousandAndOneBomLinesIsRefusedNamingItsLineCountAndTheLimitBeforeAnyPriceIsRead(): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 2_496, 10, 20]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/(?<![\d,.])5001(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
        self::assertSame([], $this->pricedTypeIds);
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testCreatingAProjectWhosePlanExceedsTheBomLineLimitPersistsAndFlushesNothing(): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];

        [$failure, $persisted, $flushCount] = $this->createProjectFailure(
            [['typeId' => self::NITROGEN_FUEL_BLOCK, 'typeName' => 'Nitrogen Fuel Block', 'meLevel' => 10, 'teLevel' => 20, 'runs' => 2_496]],
        );

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/(?<![\d,.])5001(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertSame([], $persisted);
        self::assertSame(0, $flushCount);
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testFiveThousandRunsOfFenrirAtItsMaxProductionLimitOfOneAreRefusedNamingTheirLineCountAndTheBomLineLimit(): void
    {
        $project = $this->projectOf([[self::FENRIR, 5_000, 10, 20]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/BOM lines/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])50128(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
        self::assertSame([], $this->pricedTypeIds);
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    public function testOneRunOfFenrirStaysFarUnderTheBomLineLimitAndIsBuilt(): void
    {
        $project = $this->projectOf([[self::FENRIR, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(113, $project->getBomItems());
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testInventionAndCopyLinesOfAT2PlanCountTowardsTheBomLineLimitAtExactlyTheLimit(): void
    {
        $this->maxProductionLimitOverrides = [self::HAIL_L => 1];
        $project = $this->projectOf([[self::HAIL_L, 4_945, 2, 4]]);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(5_000, $project->getBomItems());
        self::assertCount(4_945, $this->jobsOf($project, self::HAIL_L, 'manufacturing'));
        self::assertCount(1, $this->jobsOf($project, self::HAIL_L, 'invention'));
        self::assertCount(8, $this->jobsOf($project, self::DEPLETED_URANIUM_L, 'copy'));
        self::assertSame([], $this->jobsOf($project, self::HAIL_L, 'copy'));
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testInventionAndCopyLinesOfAT2PlanPushItOneLineOverTheBomLineLimit(): void
    {
        $this->maxProductionLimitOverrides = [self::HAIL_L => 1];
        $project = $this->projectOf([[self::HAIL_L, 4_946, 2, 4]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/(?<![\d,.])5001(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
        self::assertSame([], $this->pricedTypeIds);
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testBomLineLimitCountsTheWholePlanOfAllTheItemsOfTheProject(): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1_250, 10, 20], [self::NITROGEN_FUEL_BLOCK, 1_246, 10, 20]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/(?<![\d,.])5001(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-164')]
    #[Group('issue-257')]
    #[Group('issue-1450')]
    public function testRebuildOverTheBomLineLimitLeavesTheBomAndItsContributionsUntouched(): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $approvedIsotopes = $this->contribution($project, new IndustryProjectParticipant(), $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $isotopes->setFulfilledQuantity(300);
        $project->getItems()->first()->setRuns(2_496);
        $statesBeforeRebuild = $this->lineStates($project);
        $pricingCallsBeforeRebuild = $this->pricedTypeIds;

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/(?<![\d,.])5001(?![\d,.])/', $failure->getMessage());
        self::assertMatchesRegularExpression('/(?<![\d,.])5000(?![\d,.])/', $failure->getMessage());
        self::assertCount(11, $statesBeforeRebuild);
        self::assertSame($statesBeforeRebuild, $this->lineStates($project));
        self::assertSame($this->idsOf([$approvedIsotopes]), $this->idsOf($project->getContributions()->toArray()));
        self::assertSame($pricingCallsBeforeRebuild, $this->pricedTypeIds);
    }

    #[Group('issue-141')]
    public function testProductWithoutBlueprintNorReactionThrowsARuntimeExceptionNamingItAndLeavesTheBomEmpty(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20], [self::MORPHITE, 1, 0, 0]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertSame('No blueprint or reaction found for product type ID '.self::MORPHITE, $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
    }

    #[Group('issue-141')]
    public function testCycleInTheProductionGraphThrowsARuntimeExceptionNamingTheProductNeededToBuildItselfAndLeavesTheBomEmpty(): void
    {
        $this->addManufacturingRecipe(self::SELF_REPAIRING_HULL, 'Self-Repairing Hull', 1, [(string) self::HULL_REPAIR_NANITE => 2]);
        $this->addManufacturingRecipe(self::HULL_REPAIR_NANITE, 'Hull Repair Nanite', 4, [(string) self::SELF_REPAIRING_HULL => 3, (string) self::MORPHITE => 4]);
        $project = $this->projectOf([[self::SELF_REPAIRING_HULL, 1, 0, 0]]);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertMatchesRegularExpression('/\b'.self::HULL_REPAIR_NANITE.'\b/', $failure->getMessage());
        self::assertCount(0, $project->getBomItems());
    }

    public function testTypesMissingFromTheSdeTypesThrowAndLeaveTheBomEmpty(): void
    {
        $this->typeIdsWithoutSdeName = [9848, self::NITROGEN_FUEL_BLOCK];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        try {
            $this->service->buildBom($project, $this->owner);
            self::fail('Expected a TypeMissingFromSdeException');
        } catch (TypeMissingFromSdeException $exception) {
            self::assertSame([self::NITROGEN_FUEL_BLOCK, 9848], $exception->getMissingTypeIds());
        }
        self::assertCount(0, $project->getBomItems());
    }

    public function testCreateProjectPersistsTheProjectWithItsBomAndFlushesOnce(): void
    {
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $this->entityManager->expects(self::once())->method('flush');
        $this->connection->method('fetchAllAssociative')->willReturn([['type_id' => (string) self::FULLERIDES]]);

        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Fuel run',
            items: [
                ['typeId' => self::NITROGEN_FUEL_BLOCK, 'typeName' => 'Nitrogen Fuel Block', 'meLevel' => 10, 'teLevel' => 20, 'runs' => 1],
                ['typeId' => self::HAIL_L, 'typeName' => 'Hail L', 'meLevel' => 2, 'teLevel' => 4, 'runs' => 1],
            ],
            blacklistGroupIds: [self::COMPOSITE_GROUP_ID],
            blacklistTypeIds: [self::FERNITE_CARBIDE],
            containerNames: ['Fuel hangar'],
            lineRentalRatesOverride: ['manufacturing' => 5],
            brokerFeePercent: 1.5,
            salesTaxPercent: 4.5,
        ));

        self::assertSame([$project], $persisted);
        self::assertSame(
            [$this->owner, 'Fuel run', ['Fuel hangar'], ['manufacturing' => 5], [self::COMPOSITE_GROUP_ID], [self::FERNITE_CARBIDE], 1.5, 4.5],
            [
                $project->getOwner(),
                $project->getName(),
                $project->getContainerNames(),
                $project->getLineRentalRatesOverride(),
                $project->getBlacklistGroupIds(),
                $project->getBlacklistTypeIds(),
                $project->getBrokerFeePercent(),
                $project->getSalesTaxPercent(),
            ],
        );
        self::assertSame(
            [[$this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted]],
            array_map(
                static fn (IndustryProjectParticipant $member): array => [$member->getUser(), $member->getRole(), $member->getStatus()],
                $project->getMembers()->toArray(),
            ),
        );
        self::assertSame(
            [[self::NITROGEN_FUEL_BLOCK, 'Nitrogen Fuel Block', 10, 20, 1, 0], [self::HAIL_L, 'Hail L', 2, 4, 1, 1]],
            array_map(
                static fn (IndustryProjectProduct $item): array => [
                    $item->getTypeId(), $item->getTypeName(), $item->getMeLevel(), $item->getTeLevel(), $item->getRuns(), $item->getSortOrder(),
                ],
                $project->getItems()->toArray(),
            ),
        );
        $materials = $this->materials($project);
        self::assertSame(
            [405, 2940, 1176],
            [$materials[self::NITROGEN_ISOTOPES] ?? null, $materials[self::FERNITE_CARBIDE] ?? null, $materials[self::FULLERIDES] ?? null],
        );
    }

    public function testCreateProjectWithAnEmptyNameLeavesTheProjectUnnamed(): void
    {
        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: '',
            items: [['typeId' => self::NITROGEN_FUEL_BLOCK, 'typeName' => 'Nitrogen Fuel Block', 'meLevel' => 10, 'teLevel' => 20, 'runs' => 1]],
        ));

        self::assertNull($project->getName());
    }

    public function testCreateProjectKeepsTheRunsSavedOnTheProjectItem(): void
    {
        $project = $this->service->createProject($this->owner, new CreateProjectData(
            name: 'Fuel run',
            items: [['typeId' => self::NITROGEN_FUEL_BLOCK, 'typeName' => 'Nitrogen Fuel Block', 'meLevel' => 10, 'teLevel' => 20, 'runs' => 25]],
        ));

        self::assertSame([25], array_map(
            static fn (IndustryProjectProduct $item): int => $item->getRuns(),
            $project->getItems()->toArray(),
        ));
    }

    public function testRebuildingTheBomWithTheSamePlanKeepsEveryLineWithItsDeliveredQuantityAndContributions(): void
    {
        $this->jitaPrices = [self::NITROGEN_ISOTOPES => 512.5, self::ROBOTICS => 76_000.0];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $finalJob = $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')[0];
        $member = new IndustryProjectParticipant();
        $approvedIsotopes = $this->contribution($project, $member, $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $isotopes->setFulfilledQuantity(300);
        $pendingJob = $this->contribution($project, $member, $finalJob, ContributionType::JobInstall, 1, ContributionStatus::Pending);
        $linesBeforeRebuild = $project->getBomItems()->toArray();
        $statesBeforeRebuild = $this->lineStates($project);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(11, $linesBeforeRebuild);
        self::assertSame($statesBeforeRebuild, $this->lineStates($project));
        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame([450, 300], [$isotopes->getRequiredQuantity(), $isotopes->getFulfilledQuantity()]);
        self::assertSame($this->idsOf([$finalJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([1, 40], [$finalJob->getRuns(), $finalJob->getRequiredQuantity()]);
        self::assertSame($this->idsOf([$approvedIsotopes, $pendingJob]), $this->idsOf($project->getContributions()->toArray()));
        self::assertSame(
            [[$this->idOf($isotopes), ContributionStatus::Approved, 300], [$this->idOf($finalJob), ContributionStatus::Pending, 1]],
            [
                [$this->idOf($approvedIsotopes->getBomItem()), $approvedIsotopes->getStatus(), $approvedIsotopes->getQuantity()],
                [$this->idOf($pendingJob->getBomItem()), $pendingJob->getStatus(), $pendingJob->getQuantity()],
            ],
        );
    }

    #[DataProvider('projectWithCopyInventionAndComponentLinesProvider')]
    public function testRebuildingTheBomWithTheSamePlanKeepsItsCopyInventionAndComponentLines(int $productTypeId, int $runs, int $me, int $te, int $lineCount): void
    {
        $project = $this->projectOf([[$productTypeId, $runs, $me, $te]]);
        $this->service->buildBom($project, $this->owner);
        $linesBeforeRebuild = $project->getBomItems()->toArray();
        $statesBeforeRebuild = $this->lineStates($project);

        $this->service->buildBom($project, $this->owner);

        self::assertCount($lineCount, $linesBeforeRebuild);
        self::assertSame($statesBeforeRebuild, $this->lineStates($project));
    }

    public static function projectWithCopyInventionAndComponentLinesProvider(): iterable
    {
        yield 'Hail L, invented, with component and copy lines' => [self::HAIL_L, 1, 2, 4, 43];
        yield 'Fernite Carbide, with reaction and manufacturing components' => [self::FERNITE_CARBIDE, 1, 10, 20, 18];
    }

    public function testRebuildingAProjectRecordedWithTheBomOfOneRunUpdatesItsLinesInPlaceForItsTwentyFiveRuns(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 25, 10, 20]]);
        $isotopes = $this->recordedMaterialLine($project, self::NITROGEN_ISOTOPES, 405, 300);
        $finalJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 1, 40);
        $copyJob = $this->recordedJobLine($project, 'copy', 'blueprint', 0, 0, 1, 1);
        $member = new IndustryProjectParticipant();
        $approvedIsotopes = $this->contribution($project, $member, $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $pendingJob = $this->contribution($project, $member, $finalJob, ContributionType::JobInstall, 1, ContributionStatus::Pending);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(11, $project->getBomItems());
        self::assertSame(self::NITROGEN_FUEL_BLOCK_TWENTY_FIVE_RUNS_ME_TEN, $this->materials($project));
        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame([10_125, 300], [$isotopes->getRequiredQuantity(), $isotopes->getFulfilledQuantity()]);
        self::assertSame($this->idsOf([$finalJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([25, 1_000, 0], [$finalJob->getRuns(), $finalJob->getRequiredQuantity(), $finalJob->getFulfilledQuantity()]);
        self::assertSame($this->idsOf([$copyJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'copy')));
        self::assertSame([25, 25], [$copyJob->getRuns(), $copyJob->getRequiredQuantity()]);
        self::assertSame(
            [44 => 0, 3683 => 0, 3689 => 0, 9832 => 0, 9848 => 0, 16272 => 0, 16273 => 0, 16275 => 0, 17888 => 300],
            $this->fulfilledQuantitiesOfMaterials($project),
        );
        self::assertSame(
            [[$this->idOf($isotopes), ContributionStatus::Approved, 300], [$this->idOf($finalJob), ContributionStatus::Pending, 1]],
            [
                [$this->idOf($approvedIsotopes->getBomItem()), $approvedIsotopes->getStatus(), $approvedIsotopes->getQuantity()],
                [$this->idOf($pendingJob->getBomItem()), $pendingJob->getStatus(), $pendingJob->getQuantity()],
            ],
        );
    }

    public function testRequiredQuantityFallingUnderTheDeliveredQuantityKeepsTheDeliveredQuantity(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);
        $isotopes = $this->recordedMaterialLine($project, self::NITROGEN_ISOTOPES, 10_125, 9_000);
        $this->contribution($project, new IndustryProjectParticipant(), $isotopes, ContributionType::Material, 9_000, ContributionStatus::Approved);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame(
            [405, 9_000, 0, 100.0, true],
            [$isotopes->getRequiredQuantity(), $isotopes->getFulfilledQuantity(), $isotopes->getRemainingQuantity(), $isotopes->getFulfillmentPercent(), $isotopes->isFulfilled()],
        );
    }

    public function testLineDroppedFromThePlanIsDeletedWithoutContributionAndKeptAsRecordedWithOne(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $approvedIsotopes = $this->contribution($project, new IndustryProjectParticipant(), $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $isotopes->setFulfilledQuantity(300);
        $linesBeforeRebuild = $project->getBomItems()->toArray();
        $statesOfTheOtherLines = $this->lineStatesExcept($project, [self::NITROGEN_ISOTOPES, self::ROBOTICS]);
        $this->removeMaterialsFromTheRecipe(self::NITROGEN_FUEL_BLOCK, [self::NITROGEN_ISOTOPES, self::ROBOTICS]);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(11, $linesBeforeRebuild);
        self::assertCount(10, $project->getBomItems());
        self::assertSame([], $this->idsOf($this->bomItemsOf($project, self::ROBOTICS)));
        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame([450, 300], [$isotopes->getRequiredQuantity(), $isotopes->getFulfilledQuantity()]);
        self::assertSame([$this->idOf($isotopes), ContributionStatus::Approved, 300], [$this->idOf($approvedIsotopes->getBomItem()), $approvedIsotopes->getStatus(), $approvedIsotopes->getQuantity()]);
        self::assertSame($statesOfTheOtherLines, $this->lineStatesExcept($project, [self::NITROGEN_ISOTOPES, self::ROBOTICS]));
    }

    #[DataProvider('contributionStatusProvider')]
    public function testContributionOfAnyStatusKeepsTheLineDroppedFromThePlan(ContributionStatus $status): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $robotics = $this->bomItemsOf($project, self::ROBOTICS)[0];
        $contribution = $this->contribution($project, new IndustryProjectParticipant(), $robotics, ContributionType::Material, 1, $status);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $this->removeMaterialsFromTheRecipe(self::NITROGEN_FUEL_BLOCK, [self::NITROGEN_ISOTOPES, self::ROBOTICS]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$robotics]), $this->idsOf($this->bomItemsOf($project, self::ROBOTICS)));
        self::assertSame([1, 0], [$robotics->getRequiredQuantity(), $robotics->getFulfilledQuantity()]);
        self::assertSame([$this->idOf($robotics), $status], [$this->idOf($contribution->getBomItem()), $contribution->getStatus()]);
        self::assertSame([], $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame(450, $isotopes->getRequiredQuantity());
        self::assertCount(10, $project->getBomItems());
    }

    public static function contributionStatusProvider(): iterable
    {
        yield 'pending' => [ContributionStatus::Pending];
        yield 'approved' => [ContributionStatus::Approved];
        yield 'rejected' => [ContributionStatus::Rejected];
    }

    public function testContributionWithoutBomLineKeepsNoLineDroppedFromThePlan(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $lineRental = $this->contribution($project, new IndustryProjectParticipant(), $this->bomItemsOf($project, self::ROBOTICS)[0], ContributionType::LineRental, 1, ContributionStatus::Approved);
        $lineRental->setBomItem(null);
        $this->removeMaterialsFromTheRecipe(self::NITROGEN_FUEL_BLOCK, [self::ROBOTICS]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([], $this->idsOf($this->bomItemsOf($project, self::ROBOTICS)));
        self::assertCount(10, $project->getBomItems());
        self::assertSame($this->idsOf([$lineRental]), $this->idsOf($project->getContributions()->toArray()));
    }

    public function testSplitJobLinesAreMatchedByRankOfRunsAndKeepTheirContribution(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 250, 10, 20]]);
        $remainderJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 50, 2_000);
        $fullJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);
        $pendingJob = $this->contribution($project, new IndustryProjectParticipant(), $remainderJob, ContributionType::JobInstall, 50, ContributionStatus::Pending);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(2, $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'));
        self::assertSame(
            [[125, 5_000, true], [125, 5_000, true]],
            [
                [$fullJob->getRuns(), $fullJob->getRequiredQuantity(), $project->getBomItems()->contains($fullJob)],
                [$remainderJob->getRuns(), $remainderJob->getRequiredQuantity(), $project->getBomItems()->contains($remainderJob)],
            ],
        );
        self::assertSame($this->idOf($remainderJob), $this->idOf($pendingJob->getBomItem()));
    }

    public function testFewerSplitJobsMatchTheLongestRecordedJobAndKeepTheShorterJobThatHasAContribution(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 150, 10, 20]]);
        $remainderJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 50, 2_000);
        $fullJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);
        $this->contribution($project, new IndustryProjectParticipant(), $remainderJob, ContributionType::JobInstall, 50, ContributionStatus::Pending);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[150, 6_000], [50, 2_000]],
            [[$fullJob->getRuns(), $fullJob->getRequiredQuantity()], [$remainderJob->getRuns(), $remainderJob->getRequiredQuantity()]],
        );
        self::assertSame($this->idsOf([$remainderJob, $fullJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
    }

    public function testFewerSplitJobsDeleteTheShorterRecordedJobWithoutContribution(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 150, 10, 20]]);
        $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 50, 2_000);
        $fullJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);
        $this->contribution($project, new IndustryProjectParticipant(), $fullJob, ContributionType::JobInstall, 200, ContributionStatus::Approved);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$fullJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([150, 6_000], [$fullJob->getRuns(), $fullJob->getRequiredQuantity()]);
    }

    public function testFewerSplitJobsOfEqualRunsKeepTheJobThatHasAContribution(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 100, 10, 20]]);
        $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 125, 5_000);
        $contributedJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 125, 5_000);
        $this->contribution($project, new IndustryProjectParticipant(), $contributedJob, ContributionType::JobInstall, 125, ContributionStatus::Pending);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$contributedJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([100, 4_000], [$contributedJob->getRuns(), $contributedJob->getRequiredQuantity()]);
    }

    public function testSplitJobsOfUnequalRunsTakeTheRecordedJobsInDecreasingOrderOfRuns(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 201, 10, 20]]);
        $remainderJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 50, 2_000);
        $fullJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[101, 4_040], [100, 4_000]],
            [[$fullJob->getRuns(), $fullJob->getRequiredQuantity()], [$remainderJob->getRuns(), $remainderJob->getRequiredQuantity()]],
        );
    }

    public function testSplitJobsRecordedOutOfOrderAreMatchedByRankOfRuns(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 500, 10, 20]]);
        $shortJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 100, 4_000);
        $longJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 300, 12_000);
        $middleJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[166, 6_640], [167, 6_680], [167, 6_680]],
            [
                [$shortJob->getRuns(), $shortJob->getRequiredQuantity()],
                [$longJob->getRuns(), $longJob->getRequiredQuantity()],
                [$middleJob->getRuns(), $middleJob->getRequiredQuantity()],
            ],
        );
        self::assertCount(3, $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'));
    }

    public function testFewerSplitJobsOfEqualRunsAndNoContributionKeepTheJobWithTheLowestIdentifier(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 100, 10, 20]]);
        $highIdentifierJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000002', 125, 5_000);
        $lowIdentifierJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000001', 125, 5_000);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$lowIdentifierJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([100, 4_000], [$lowIdentifierJob->getRuns(), $lowIdentifierJob->getRequiredQuantity()]);
        self::assertFalse($project->getBomItems()->contains($highIdentifierJob));
    }

    public function testFewerSplitJobsOfEqualRunsKeepTheJobThatHasAContributionBeforeTheLowestIdentifier(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 100, 10, 20]]);
        $lowIdentifierJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000001', 125, 5_000);
        $contributedJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000002', 125, 5_000);
        $this->contribution($project, new IndustryProjectParticipant(), $contributedJob, ContributionType::JobInstall, 125, ContributionStatus::Approved);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$contributedJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertFalse($project->getBomItems()->contains($lowIdentifierJob));
    }

    public function testFewerSplitJobsMatchTheLongestRecordedJobBeforeTheJobThatHasAContribution(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 100, 10, 20]]);
        $longJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000002', 200, 8_000);
        $contributedShortJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000001', 50, 2_000);
        $this->contribution($project, new IndustryProjectParticipant(), $contributedShortJob, ContributionType::JobInstall, 50, ContributionStatus::Approved);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$longJob, $contributedShortJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([100, 4_000], [$longJob->getRuns(), $longJob->getRequiredQuantity()]);
        self::assertSame([50, 2_000], [$contributedShortJob->getRuns(), $contributedShortJob->getRequiredQuantity()]);
    }

    public function testMoreSplitJobsKeepTheRecordedJobAndCreateTheMissingOne(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 250, 10, 20]]);
        $recordedJob = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, 200, 8_000);
        $this->contribution($project, new IndustryProjectParticipant(), $recordedJob, ContributionType::JobInstall, 200, ContributionStatus::Approved);

        $this->service->buildBom($project, $this->owner);

        $finalJobs = $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing');
        self::assertCount(2, $finalJobs);
        self::assertSame($this->idOf($recordedJob), $this->idOf($finalJobs[0]));
        self::assertSame(
            [[125, 5_000, 0], [125, 5_000, 0]],
            array_map(static fn (IndustryProjectBomLine $line): array => [$line->getRuns(), $line->getRequiredQuantity(), $line->getFulfilledQuantity()], $finalJobs),
        );
    }

    public function testRecordedJobLineAtAnotherMeAndTeIsNotMatchedAndTheJobOfThePlanIsCreated(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 25, 10, 20]]);
        $isotopes = $this->recordedMaterialLine($project, self::NITROGEN_ISOTOPES, 405, 0);
        $jobAtMeZero = $this->recordedJobLine($project, 'manufacturing', 'final', 0, 0, 1, 40);
        $this->contribution($project, new IndustryProjectParticipant(), $jobAtMeZero, ContributionType::JobInstall, 1, ContributionStatus::Pending);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame(10_125, $isotopes->getRequiredQuantity());
        self::assertSame(
            [
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 1, 0, 0, 40, null],
                [self::NITROGEN_FUEL_BLOCK, 'manufacturing', 'final', 25, 10, 20, 1_000, null],
            ],
            $this->jobsOfTypeAndActivity($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'),
        );
        self::assertContains($this->idOf($jobAtMeZero), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertCount(12, $project->getBomItems());
    }

    public function testRebuildingRewritesTheRunsAndParentOfAComponentJobLineInPlace(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 1, 10, 20]]);
        $this->service->buildBom($project, $this->owner);
        $hydrogenFuelBlockJob = $this->jobsOf($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing')[0];
        $hydrogenFuelBlockJob->setRuns(3)->setRequiredQuantity(120)->setParentTypeId(self::FERNITE_ALLOY)->setTypeName('Hydrogen Fuel Block (renamed)');

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$hydrogenFuelBlockJob]), $this->idsOf($this->jobsOf($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame(
            [1, 40, self::FERNITE_CARBIDE, 'Hydrogen Fuel Block', 'component', 10, 20],
            [
                $hydrogenFuelBlockJob->getRuns(),
                $hydrogenFuelBlockJob->getRequiredQuantity(),
                $hydrogenFuelBlockJob->getParentTypeId(),
                $hydrogenFuelBlockJob->getTypeName(),
                $hydrogenFuelBlockJob->getJobGroup(),
                $hydrogenFuelBlockJob->getMeLevel(),
                $hydrogenFuelBlockJob->getTeLevel(),
            ],
        );
    }

    public function testRebuildingRewritesTheEstimatedPriceOfEachMaterialLineWithTheCurrentPriceOrUnknown(): void
    {
        $this->jitaPrices = [self::NITROGEN_ISOTOPES => 512.5, self::ROBOTICS => 76_000.0];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $approvedIsotopes = $this->contribution($project, new IndustryProjectParticipant(), $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $approvedIsotopes->setEstimatedValue(153_750.0);
        $this->jitaPrices = [self::NITROGEN_ISOTOPES => 530.0, self::OXYGEN => 160.0];

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [44 => null, 3683 => 160.0, 3689 => null, 9832 => null, 9848 => null, 16272 => null, 16273 => null, 16275 => null, 17888 => 530.0],
            $this->estimatedPricesOfMaterials($project),
        );
        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame(530.0, $isotopes->getEstimatedPrice());
        self::assertSame(153_750.0, $approvedIsotopes->getEstimatedValue());
    }

    public function testCompletedProjectRefusesTheRebuildBeforeAnyCalculationAndLeavesItsBomUntouched(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $member = new IndustryProjectParticipant();
        $approvedIsotopes = $this->contribution($project, $member, $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $isotopes->setFulfilledQuantity(300);
        $pendingJob = $this->contribution($project, $member, $this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')[0], ContributionType::JobInstall, 1, ContributionStatus::Pending);
        $project->setStatus(ProjectStatus::Completed);
        $project->addItem((new IndustryProjectProduct())->setTypeId(self::MORPHITE)->setTypeName('Morphite')->setRuns(1)->setMeLevel(0)->setTeLevel(0)->setSortOrder(1));
        $linesBeforeRebuild = $project->getBomItems()->toArray();
        $statesBeforeRebuild = $this->lineStates($project);
        $pricingCallsBeforeRebuild = $this->pricedTypeIds;

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertSame('The BOM of a completed project cannot be rebuilt.', $failure->getMessage());
        self::assertCount(11, $linesBeforeRebuild);
        self::assertSame($statesBeforeRebuild, $this->lineStates($project));
        self::assertSame($this->idsOf([$approvedIsotopes, $pendingJob]), $this->idsOf($project->getContributions()->toArray()));
        self::assertSame($pricingCallsBeforeRebuild, $this->pricedTypeIds);
    }

    #[DataProvider('openProjectStatusProvider')]
    public function testProjectThatIsNotCompletedIsRebuilt(ProjectStatus $status): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $project->setStatus($status);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $project->getItems()->first()->setRuns(2);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(11, $project->getBomItems());
        self::assertSame($this->idsOf([$isotopes]), $this->idsOf($this->bomItemsOf($project, self::NITROGEN_ISOTOPES)));
        self::assertSame(900, $isotopes->getRequiredQuantity());
    }

    public static function openProjectStatusProvider(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft];
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
        yield 'selling' => [ProjectStatus::Selling];
    }

    public function testFailedPlanLeavesTheBomAndItsContributionsUntouched(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $isotopes = $this->bomItemsOf($project, self::NITROGEN_ISOTOPES)[0];
        $approvedIsotopes = $this->contribution($project, new IndustryProjectParticipant(), $isotopes, ContributionType::Material, 300, ContributionStatus::Approved);
        $isotopes->setFulfilledQuantity(300);
        $project->addItem((new IndustryProjectProduct())->setTypeId(self::MORPHITE)->setTypeName('Morphite')->setRuns(1)->setMeLevel(0)->setTeLevel(0)->setSortOrder(1));
        $linesBeforeRebuild = $project->getBomItems()->toArray();
        $statesBeforeRebuild = $this->lineStates($project);

        $failure = null;
        try {
            $this->service->buildBom($project, $this->owner);
        } catch (\RuntimeException $exception) {
            $failure = $exception;
        }

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertSame('No blueprint or reaction found for product type ID '.self::MORPHITE, $failure->getMessage());
        self::assertCount(11, $linesBeforeRebuild);
        self::assertSame($statesBeforeRebuild, $this->lineStates($project));
        self::assertSame($this->idsOf([$approvedIsotopes]), $this->idsOf($project->getContributions()->toArray()));
    }

    #[Group('issue-257')]
    public function testLineContributedSinceTheProjectWasLoadedIsKeptWhenDroppedFromThePlan(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $this->persistLines($project);
        $robotics = $this->bomItemsOf($project, self::ROBOTICS)[0];
        $this->contributedBomItemIdsInTheDatabase = [$robotics->getId()->toRfc4122()];
        $this->removeMaterialsFromTheRecipe(self::NITROGEN_FUEL_BLOCK, [self::ROBOTICS]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$robotics]), $this->idsOf($this->bomItemsOf($project, self::ROBOTICS)));
        self::assertSame([1, 0], [$robotics->getRequiredQuantity(), $robotics->getFulfilledQuantity()]);
        self::assertCount(11, $project->getBomItems());
        self::assertCount(0, $project->getContributions());
    }

    #[Group('issue-257')]
    public function testContributionLeftInTheLoadedProjectButNoLongerInTheDatabaseKeepsNoLineDroppedFromThePlan(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $this->persistLines($project);
        $this->contribution($project, new IndustryProjectParticipant(), $this->bomItemsOf($project, self::ROBOTICS)[0], ContributionType::Material, 1, ContributionStatus::Pending);
        $this->contributedBomItemIdsInTheDatabase = [];
        $this->removeMaterialsFromTheRecipe(self::NITROGEN_FUEL_BLOCK, [self::ROBOTICS]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([], $this->idsOf($this->bomItemsOf($project, self::ROBOTICS)));
        self::assertCount(10, $project->getBomItems());
    }

    #[Group('issue-257')]
    public function testFewerSplitJobsOfEqualRunsKeepTheJobContributedSinceTheProjectWasLoadedBeforeTheLowestIdentifier(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 100, 10, 20]]);
        $lowIdentifierJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000001', 125, 5_000);
        $contributedJob = $this->recordedJobLineWithIdentifier($project, '00000000-0000-4000-8000-000000000002', 125, 5_000);
        $this->contributedBomItemIdsInTheDatabase = ['00000000-0000-4000-8000-000000000002'];

        $this->service->buildBom($project, $this->owner);

        self::assertSame($this->idsOf([$contributedJob]), $this->idsOf($this->jobsOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing')));
        self::assertSame([100, 4_000], [$contributedJob->getRuns(), $contributedJob->getRequiredQuantity()]);
        self::assertFalse($project->getBomItems()->contains($lowIdentifierJob));
    }

    #[Group('issue-257')]
    public function testBomOfAProjectWithoutAnyLineIsBuiltWithoutReadingTheContributedLines(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertCount(11, $project->getBomItems());
        self::assertSame([], $this->projectsQueriedForTheirContributedBomItems);
    }

    public static function projectOfSeveralLineCountsProvider(): iterable
    {
        yield 'eleven lines' => [1, 11];
        yield 'five hundred nine lines' => [250, 509];
    }

    #[Group('issue-257')]
    #[DataProvider('projectOfSeveralLineCountsProvider')]
    #[Group('issue-1450')]
    public function testRebuildReadsTheContributedLinesOfTheProjectOnceWhateverItsLineCount(int $runs, int $lineCount): void
    {
        $this->maxProductionLimitOverrides = [self::NITROGEN_FUEL_BLOCK => 1];
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, $runs, 0, 0]]);
        $this->service->buildBom($project, $this->owner);
        $this->persistLines($project);

        $this->service->buildBom($project, $this->owner);

        self::assertCount($lineCount, $project->getBomItems());
        self::assertSame([spl_object_id($project)], array_map(spl_object_id(...), $this->projectsQueriedForTheirContributedBomItems));
    }

    #[Group('issue-107')]
    public function testFinalManufacturingJobOfOneRunRequiresTheUnitsProducedByThatRun(): void
    {
        $project = $this->projectOf([[self::NITROGEN_FUEL_BLOCK, 1, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([[1, 40]], $this->runsAndRequiredQuantitiesOf($project, self::NITROGEN_FUEL_BLOCK, 'manufacturing'));
    }

    #[Group('issue-107')]
    public function testIntermediateManufacturingJobRequiresItsRunsTimesTheUnitsPerRun(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 10, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'component', 3, 10, 20, 120, self::FERNITE_CARBIDE]],
            $this->jobsOfTypeAndActivity($project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing'),
        );
    }

    #[Group('issue-107')]
    #[Group('issue-141')]
    public function testFinalReactionJobRequiresItsRunsTimesTheUnitsPerRun(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 10, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::FERNITE_CARBIDE, 'reaction', 'final', 10, 0, 0, 100_000, null]],
            $this->jobsOfTypeAndActivity($project, self::FERNITE_CARBIDE, 'reaction'),
        );
    }

    #[Group('issue-107')]
    #[Group('issue-141')]
    public function testEachLineOfASplitReactionJobRequiresItsOwnRunsTimesTheUnitsPerRun(): void
    {
        $project = $this->projectOf([[self::FERNITE_ALLOY, 2_501, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([[833, 166_600], [834, 166_800], [834, 166_800]], $this->runsAndRequiredQuantitiesOf($project, self::FERNITE_ALLOY, 'reaction'));
    }

    #[Group('issue-107')]
    #[Group('issue-141')]
    public function testEachLineOfASplitJobOfOneUnitPerRunRequiresItsOwnRuns(): void
    {
        $this->maxProductionLimitOverrides = [self::CAPITAL_PROPULSION_ENGINE => 15];
        $project = $this->projectOf([[self::FENRIR, 1, 0, 0]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame([[10, 10], [10, 10]], $this->runsAndRequiredQuantitiesOf($project, self::CAPITAL_PROPULSION_ENGINE, 'manufacturing'));
    }

    #[Group('issue-107')]
    public function testCopyJobRequiresItsRunsAndNotUnits(): void
    {
        $project = $this->projectOf([[self::FERNITE_CARBIDE, 10, 10, 20]]);

        $this->service->buildBom($project, $this->owner);

        self::assertSame(
            [[self::HYDROGEN_FUEL_BLOCK, 'copy', 'blueprint', 3, 0, 0, 3, self::FERNITE_CARBIDE]],
            $this->jobsOfTypeAndActivity($project, self::HYDROGEN_FUEL_BLOCK, 'copy'),
        );
    }

    private function projectOf(array $items): IndustryProject
    {
        $project = new IndustryProject();
        foreach ($items as $index => [$typeId, $runs, $me, $te]) {
            $project->addItem((new IndustryProjectProduct())
                ->setTypeId($typeId)
                ->setTypeName($this->sde['typeNames'][(string) $typeId])
                ->setRuns($runs)
                ->setMeLevel($me)
                ->setTeLevel($te)
                ->setSortOrder($index));
        }

        return $project;
    }

    private function materials(IndustryProject $project): array
    {
        $materials = [];
        foreach ($this->materialBomItems($project) as $bomItem) {
            $materials[$bomItem->getTypeId()] = $bomItem->getRequiredQuantity();
        }
        ksort($materials);

        return $materials;
    }

    private function jobs(IndustryProject $project): array
    {
        return $this->sortedJobs(array_map(static fn (IndustryProjectBomLine $bomItem): array => [
            $bomItem->getTypeId(),
            (string) $bomItem->getActivityType(),
            (string) $bomItem->getJobGroup(),
            $bomItem->getRuns(),
            $bomItem->getMeLevel(),
            $bomItem->getTeLevel(),
            $bomItem->getRequiredQuantity(),
            $bomItem->getParentTypeId(),
        ], $this->jobBomItems($project)));
    }

    private function jobsIgnoringMeAndTe(IndustryProject $project): array
    {
        return array_map(
            static fn (array $job): array => [$job[0], $job[1], $job[2], $job[3], $job[6], $job[7]],
            $this->jobs($project),
        );
    }

    private function jobsOfType(IndustryProject $project, int $typeId): array
    {
        return array_values(array_filter($this->jobs($project), static fn (array $job): bool => $job[0] === $typeId));
    }

    private function jobsOfTypeAndActivity(IndustryProject $project, int $typeId, string $activityType): array
    {
        return array_values(array_filter($this->jobsOfType($project, $typeId), static fn (array $job): bool => $job[1] === $activityType));
    }

    private function runsOf(IndustryProject $project, int $typeId, string $activityType): array
    {
        return array_map(static fn (array $job): ?int => $job[3], $this->jobsOfTypeAndActivity($project, $typeId, $activityType));
    }

    private function runsAndRequiredQuantitiesOf(IndustryProject $project, int $typeId, string $activityType): array
    {
        return array_map(static fn (array $job): array => [$job[3], $job[6]], $this->jobsOfTypeAndActivity($project, $typeId, $activityType));
    }

    private function sortedJobs(array $jobs): array
    {
        usort($jobs, static fn (array $left, array $right): int => $left <=> $right);

        return $jobs;
    }

    private function finalJobTypeIds(IndustryProject $project): array
    {
        $finalJobTypeIds = array_values(array_map(
            static fn (IndustryProjectBomLine $bomItem): int => $bomItem->getTypeId(),
            array_filter($this->jobBomItems($project), static fn (IndustryProjectBomLine $bomItem): bool => $bomItem->getJobGroup() === 'final'),
        ));
        sort($finalJobTypeIds);

        return $finalJobTypeIds;
    }

    private function materialBomItems(IndustryProject $project): array
    {
        return array_values(array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $bomItem): bool => !$bomItem->isJob()));
    }

    private function sortedMaterialBomItems(IndustryProject $project): array
    {
        $materialBomItems = $this->materialBomItems($project);
        usort($materialBomItems, static fn (IndustryProjectBomLine $left, IndustryProjectBomLine $right): int => $left->getTypeId() <=> $right->getTypeId());

        return $materialBomItems;
    }

    private function jobBomItems(IndustryProject $project): array
    {
        return array_values(array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $bomItem): bool => $bomItem->isJob()));
    }

    private function jobsOf(IndustryProject $project, int $typeId, string $activityType): array
    {
        return array_values(array_filter(
            $this->jobBomItems($project),
            static fn (IndustryProjectBomLine $bomItem): bool => $bomItem->getTypeId() === $typeId && $bomItem->getActivityType() === $activityType,
        ));
    }

    private function hailLInventionJobs(int $attempts): array
    {
        return [
            [self::DEPLETED_URANIUM_L, 'copy', 'blueprint', $attempts, 0, 0, $attempts, null],
            [self::HAIL_L, 'invention', 'blueprint', $attempts, 0, 0, $attempts, null],
        ];
    }

    private function inventionJobs(IndustryProject $project): array
    {
        return array_values(array_filter(
            $this->jobs($project),
            static fn (array $job): bool => $job[1] === 'invention' || ($job[1] === 'copy' && in_array($job[0], [self::HAIL_L, self::DEPLETED_URANIUM_L], true)),
        ));
    }

    private function datacoreLines(IndustryProject $project): array
    {
        return array_map(
            static fn (IndustryProjectBomLine $bomItem): array => [$bomItem->getTypeId(), $bomItem->getTypeName(), $bomItem->getRequiredQuantity()],
            [
                ...$this->materialBomItemsOf($project, self::DATACORE_NUCLEAR_PHYSICS),
                ...$this->materialBomItemsOf($project, self::DATACORE_MECHANICAL_ENGINEERING),
            ],
        );
    }

    private function materialBomItemsOf(IndustryProject $project, int $typeId): array
    {
        return array_values(array_filter($this->materialBomItems($project), static fn (IndustryProjectBomLine $bomItem): bool => $bomItem->getTypeId() === $typeId));
    }

    private function bomItemsOf(IndustryProject $project, int $typeId): array
    {
        return array_values(array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $bomItem): bool => $bomItem->getTypeId() === $typeId));
    }

    private function lineStates(IndustryProject $project): array
    {
        $states = array_map(static fn (IndustryProjectBomLine $line): array => [
            $line->getTypeId(),
            (string) $line->getActivityType(),
            (string) $line->getJobGroup(),
            $line->getMeLevel(),
            $line->getTeLevel(),
            $line->getRuns(),
            $line->getRequiredQuantity(),
            $line->getFulfilledQuantity(),
            $line->getEstimatedPrice(),
            $line->getParentTypeId(),
            $line->getTypeName(),
            spl_object_id($line),
        ], $project->getBomItems()->toArray());
        usort($states, static fn (array $left, array $right): int => $left <=> $right);

        return $states;
    }

    private function lineStatesExcept(IndustryProject $project, array $typeIds): array
    {
        return array_values(array_filter(
            $this->lineStates($project),
            static fn (array $state): bool => !in_array($state[0], $typeIds, true) || $state[1] !== '',
        ));
    }

    private function fulfilledQuantitiesOfMaterials(IndustryProject $project): array
    {
        $fulfilledQuantities = [];
        foreach ($this->materialBomItems($project) as $bomItem) {
            $fulfilledQuantities[$bomItem->getTypeId()] = $bomItem->getFulfilledQuantity();
        }
        ksort($fulfilledQuantities);

        return $fulfilledQuantities;
    }

    private function estimatedPricesOfMaterials(IndustryProject $project): array
    {
        $estimatedPrices = [];
        foreach ($this->sortedMaterialBomItems($project) as $bomItem) {
            $estimatedPrices[$bomItem->getTypeId()] = $bomItem->getEstimatedPrice();
        }

        return $estimatedPrices;
    }

    private function idsOf(array $entities): array
    {
        return array_map(spl_object_id(...), array_values($entities));
    }

    private function idOf(?object $entity): ?int
    {
        return $entity === null ? null : spl_object_id($entity);
    }

    private function recordedMaterialLine(IndustryProject $project, int $typeId, int $requiredQuantity, int $fulfilledQuantity): IndustryProjectBomLine
    {
        $line = (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName($this->sde['typeNames'][(string) $typeId])
            ->setRequiredQuantity($requiredQuantity)
            ->setFulfilledQuantity($fulfilledQuantity)
            ->setIsJob(false);
        $project->addBomItem($line);

        return $line;
    }

    private function recordedJobLine(IndustryProject $project, string $activityType, string $jobGroup, int $me, int $te, int $runs, int $requiredQuantity): IndustryProjectBomLine
    {
        $line = (new IndustryProjectBomLine())
            ->setTypeId(self::NITROGEN_FUEL_BLOCK)
            ->setTypeName('Nitrogen Fuel Block')
            ->setRequiredQuantity($requiredQuantity)
            ->setIsJob(true)
            ->setJobGroup($jobGroup)
            ->setActivityType($activityType)
            ->setMeLevel($me)
            ->setTeLevel($te)
            ->setRuns($runs);
        $project->addBomItem($line);

        return $line;
    }

    private function recordedJobLineWithIdentifier(IndustryProject $project, string $identifier, int $runs, int $requiredQuantity): IndustryProjectBomLine
    {
        $line = $this->recordedJobLine($project, 'manufacturing', 'final', 10, 20, $runs, $requiredQuantity);
        (new \ReflectionProperty(IndustryProjectBomLine::class, 'id'))->setValue($line, Uuid::fromString($identifier));

        return $line;
    }

    private function removeMaterialsFromTheRecipe(int $productTypeId, array $materialTypeIds): void
    {
        foreach ($materialTypeIds as $materialTypeId) {
            unset($this->sde['recipes'][(string) $productTypeId]['materials'][(string) $materialTypeId]);
        }
    }

    private function contribution(
        IndustryProject $project,
        IndustryProjectParticipant $member,
        IndustryProjectBomLine $bomItem,
        ContributionType $type,
        int $quantity,
        ContributionStatus $status,
    ): IndustryProjectContribution {
        $contribution = (new IndustryProjectContribution())
            ->setMember($member)
            ->setBomItem($bomItem)
            ->setType($type)
            ->setQuantity($quantity)
            ->setEstimatedValue(0.0)
            ->setStatus($status);
        $project->addContribution($contribution);
        $this->persistLine($bomItem);

        return $contribution;
    }

    private function persistLines(IndustryProject $project): void
    {
        foreach ($project->getBomItems() as $line) {
            $this->persistLine($line);
        }
    }

    private function persistLine(IndustryProjectBomLine $line): void
    {
        if ($line->getId() !== null) {
            return;
        }

        ++$this->persistedLineCount;
        (new \ReflectionProperty(IndustryProjectBomLine::class, 'id'))->setValue($line, Uuid::fromString(\sprintf(self::PERSISTED_LINE_IDENTIFIER_FORMAT, $this->persistedLineCount)));
    }

    private function contributionRepositoryOnTheContributionsOfTheProject(): IndustryProjectContributionRepository
    {
        $contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $contributionRepository->method('findContributedBomItemIds')->willReturnCallback(function (IndustryProject $project): array {
            $this->projectsQueriedForTheirContributedBomItems[] = $project;

            return $this->contributedBomItemIdsInTheDatabase ?? $this->contributedBomItemIdsOf($project);
        });

        return $contributionRepository;
    }

    private function contributedBomItemIdsOf(IndustryProject $project): array
    {
        $contributedBomItemIds = [];
        foreach ($project->getContributions() as $contribution) {
            $contributedLine = $contribution->getBomItem();
            if ($contributedLine !== null) {
                $contributedBomItemIds[] = $contributedLine->getId()->toRfc4122();
            }
        }

        return array_values(array_unique($contributedBomItemIds));
    }

    private function serviceInventing(?float $hailLBaseProbability, int $hailLInventedBpcRuns = self::HAIL_L_INVENTED_BPC_RUNS): IndustryProjectService
    {
        $hailLInvention = self::inventionFromDepletedUraniumL(
            self::HAIL_L,
            $hailLBaseProbability,
            $hailLInventedBpcRuns,
            [self::DATACORE_NUCLEAR_PHYSICS => self::NUCLEAR_PHYSICS_PER_ATTEMPT, self::DATACORE_MECHANICAL_ENGINEERING => self::MECHANICAL_ENGINEERING_PER_ATTEMPT],
        );
        $inventionService = $this->createStub(InventionService::class);
        $inventionService->method('getInventionData')->willReturnCallback(
            function (int $t2TypeId, ?int $sourceBlueprintTypeId = null) use ($hailLInvention): ?array {
                if (null !== $sourceBlueprintTypeId) {
                    return $this->inventionsBySource[$t2TypeId][$sourceBlueprintTypeId]
                        ?? throw new \InvalidArgumentException(sprintf('Blueprint %d does not invent product %d.', $sourceBlueprintTypeId, $t2TypeId));
                }

                return $t2TypeId === self::HAIL_L ? $hailLInvention : ($this->otherInventions[$t2TypeId] ?? null);
            },
        );

        $productRepository = $this->productRepositoryOnGoldenSde();
        $activityRepository = $this->activityRepositoryOnGoldenSde();
        $this->userStructures = new InMemoryUserProductionStructures([self::OWNER_ID => $this->ownerStructures]);

        $blueprintCatalog = new SdeBlueprintCatalog($productRepository, $activityRepository, $this->materialRepositoryOnGoldenSde(), $this->blueprintRepositoryOnGoldenSde());

        return new IndustryProjectService(
            new ProductionPlanning(
                $blueprintCatalog,
                InMemorySystemCostIndices::none(),
                new InMemoryRigCategories(manufacturing: $this->manufacturingRigCategories),
            ),
            $this->userStructures,
            $this->jitaMarketService,
            $this->entityManager,
            $inventionService,
            $productRepository,
            $activityRepository,
            $this->contributionRepositoryOnTheContributionsOfTheProject(),
            $this->createStub(IndustryUserSettingsRepository::class),
            $this->createStub(OriginalBlueprintFinder::class),
            InMemoryDecryptors::none(),
            $blueprintCatalog,
        );
    }

    private function productRepositoryOnGoldenSde(): IndustryActivityProductRepository
    {
        $productRepository = $this->createStub(IndustryActivityProductRepository::class);
        ProducerOfStub::from($productRepository);
        $productRepository->method('findBlueprintForProduct')->willReturnCallback(
            function (int $productTypeId, int $activityId = 1): ?IndustryActivityProduct {
                $recipe = $this->sde['recipes'][(string) $productTypeId] ?? null;
                if ($recipe === null || self::activityIdOf($recipe['activity']) !== $activityId) {
                    return null;
                }

                return self::activityProduct($productTypeId + self::BLUEPRINT_TYPE_ID_OFFSET, $activityId, $productTypeId, $recipe['outputPerRun']);
            },
        );
        $productRepository->method('findProductsForBlueprints')->willReturnCallback(
            function (array $blueprintTypeIds, array $activityIds): array {
                $products = [];
                foreach ($blueprintTypeIds as $blueprintTypeId) {
                    if ($blueprintTypeId === self::DEPLETED_URANIUM_L_BLUEPRINT) {
                        if (in_array(IndustryActivityType::Manufacturing->value, $activityIds, true)) {
                            $products[$blueprintTypeId.'-'.IndustryActivityType::Manufacturing->value] = self::activityProduct($blueprintTypeId, IndustryActivityType::Manufacturing->value, self::DEPLETED_URANIUM_L, 1);
                        }
                        continue;
                    }
                    $productTypeId = $blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET;
                    $recipe = $this->sde['recipes'][(string) $productTypeId] ?? null;
                    if ($recipe !== null && in_array(self::activityIdOf($recipe['activity']), $activityIds, true)) {
                        $activityId = self::activityIdOf($recipe['activity']);
                        $products[$blueprintTypeId.'-'.$activityId] = self::activityProduct($blueprintTypeId, $activityId, $productTypeId, $recipe['outputPerRun']);
                    }
                }

                return $products;
            },
        );

        return $productRepository;
    }

    private function materialRepositoryOnGoldenSde(): IndustryActivityMaterialRepository
    {
        $materialsOf = function (int $blueprintTypeId, int $activityId): array {
            $recipe = $this->sde['recipes'][(string) ($blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET)] ?? null;
            if ($recipe === null || self::activityIdOf($recipe['activity']) !== $activityId) {
                return [];
            }
            $materials = [];
            foreach ($recipe['materials'] as $materialTypeId => $baseQuantityPerRun) {
                $materials[] = (new IndustryActivityMaterial())
                    ->setTypeId($blueprintTypeId)
                    ->setActivityId($activityId)
                    ->setMaterialTypeId((int) $materialTypeId)
                    ->setQuantity($baseQuantityPerRun);
            }

            return $materials;
        };

        $materialRepository = $this->createStub(IndustryActivityMaterialRepository::class);
        $materialRepository->method('findByBlueprintAndActivity')->willReturnCallback(
            static fn (int $blueprintTypeId, int $activityId = 1): array => $materialsOf($blueprintTypeId, $activityId),
        );
        $materialRepository->method('findBy')->willReturnCallback(
            static fn (array $criteria): array => $materialsOf((int) $criteria['typeId'], (int) $criteria['activityId']),
        );

        return $materialRepository;
    }

    private function blueprintRepositoryOnGoldenSde(): IndustryBlueprintRepository
    {
        $blueprintOf = function (int $blueprintTypeId): ?IndustryBlueprint {
            $productTypeId = $blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET;
            $recipe = $this->sde['recipes'][(string) $productTypeId] ?? null;
            if ($recipe === null || in_array($productTypeId, $this->productTypeIdsWithoutIndustryBlueprint, true)) {
                return null;
            }

            return (new IndustryBlueprint())
                ->setTypeId($blueprintTypeId)
                ->setMaxProductionLimit($this->maxProductionLimitOverrides[$productTypeId] ?? $recipe['maxProductionLimit']);
        };

        $blueprintRepository = $this->createStub(IndustryBlueprintRepository::class);
        $blueprintRepository->method('find')->willReturnCallback(
            static fn (mixed $blueprintTypeId): ?IndustryBlueprint => \is_int($blueprintTypeId) ? $blueprintOf($blueprintTypeId) : null,
        );
        $blueprintRepository->method('findBy')->willReturnCallback(
            static fn (array $criteria): array => array_values(array_filter(array_map($blueprintOf, (array) ($criteria['typeId'] ?? [])))),
        );

        return $blueprintRepository;
    }

    private function activityRepositoryOnGoldenSde(): IndustryActivityRepository
    {
        $activityOf = function (int $blueprintTypeId, int $activityId): ?IndustryActivity {
            $recipe = $this->sde['recipes'][(string) ($blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET)] ?? null;
            if ($recipe === null) {
                return null;
            }
            $hasActivity = $activityId === IndustryActivityType::Copying->value
                ? $recipe['hasCopyActivity']
                : self::activityIdOf($recipe['activity']) === $activityId;

            return $hasActivity
                ? (new IndustryActivity())->setTypeId($blueprintTypeId)->setActivityId($activityId)->setTime($recipe['baseTimeSeconds'])
                : null;
        };

        $activityRepository = $this->createStub(IndustryActivityRepository::class);
        $activityRepository->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?IndustryActivity => $activityOf((int) $criteria['typeId'], (int) $criteria['activityId']),
        );
        $activityRepository->method('findByTypeIdsAndActivityIds')->willReturnCallback(
            static function (array $blueprintTypeIds, array $activityIds) use ($activityOf): array {
                $activities = [];
                foreach ($blueprintTypeIds as $blueprintTypeId) {
                    foreach ($activityIds as $activityId) {
                        $activity = $activityOf($blueprintTypeId, $activityId);
                        if ($activity !== null) {
                            $activities[$blueprintTypeId.'-'.$activityId] = $activity;
                        }
                    }
                }

                return $activities;
            },
        );

        return $activityRepository;
    }

    private function typeRepositoryOnGoldenSde(): InvTypeRepository
    {
        $typeOf = fn (int $typeId): ?InvType => !in_array($typeId, $this->typeIdsWithoutSdeName, true) && isset($this->sde['typeNames'][(string) $typeId])
            ? (new InvType())->setTypeId($typeId)->setTypeName($this->sde['typeNames'][(string) $typeId])
            : null;

        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('find')->willReturnCallback($typeOf);
        $typeRepository->method('findBy')->willReturnCallback(
            static fn (array $criteria): array => array_values(array_filter(array_map($typeOf, (array) $criteria['typeId']))),
        );

        return $typeRepository;
    }

    private static function inventionFromDepletedUraniumL(int $t2TypeId, ?float $baseProbability, int $inventedBpcRuns, array $datacoreQuantitiesPerAttempt): array
    {
        return [
            't1BlueprintTypeId' => self::DEPLETED_URANIUM_L_BLUEPRINT,
            't2BlueprintTypeId' => $t2TypeId + self::BLUEPRINT_TYPE_ID_OFFSET,
            'probability' => $baseProbability,
            'baseRuns' => $inventedBpcRuns,
            'materials' => array_map(
                static fn (int $datacoreTypeId, int $quantityPerAttempt): array => [
                    'typeId' => $datacoreTypeId,
                    'typeName' => self::INVENTION_TYPE_NAMES[$datacoreTypeId],
                    'quantity' => $quantityPerAttempt,
                ],
                array_keys($datacoreQuantitiesPerAttempt),
                $datacoreQuantitiesPerAttempt,
            ),
        ];
    }

    private function addManufacturingRecipe(int $productTypeId, string $typeName, int $outputPerRun, array $materials): void
    {
        $this->sde['recipes'][(string) $productTypeId] = [
            'name' => $typeName,
            'activity' => 'manufacturing',
            'outputPerRun' => $outputPerRun,
            'maxProductionLimit' => self::SYNTHETIC_MAX_PRODUCTION_LIMIT,
            'hasCopyActivity' => true,
            'baseTimeSeconds' => self::SYNTHETIC_BASE_TIME_SECONDS,
            'materials' => $materials,
        ];
        $this->sde['typeNames'][(string) $productTypeId] = $typeName;
    }

    private function addTacticalDestroyerInventedFromARelic(): void
    {
        $this->addManufacturingRecipe(self::TACTICAL_DESTROYER, 'Tactical Destroyer', 1, [(string) self::MORPHITE => 6]);
        $this->sde['typeNames'][(string) self::INTACT_HULL_SECTION] = 'Intact Hull Section';
        $this->otherInventions[self::TACTICAL_DESTROYER] = [
            't1BlueprintTypeId' => self::INTACT_HULL_SECTION,
            't2BlueprintTypeId' => self::TACTICAL_DESTROYER + self::BLUEPRINT_TYPE_ID_OFFSET,
            'probability' => 0.26,
            'baseRuns' => 20,
            'materials' => [
                ['typeId' => self::DATACORE_NUCLEAR_PHYSICS, 'typeName' => 'Datacore - Nuclear Physics', 'quantity' => 2],
                ['typeId' => self::DATACORE_MECHANICAL_ENGINEERING, 'typeName' => 'Datacore - Mechanical Engineering', 'quantity' => 3],
            ],
        ];
    }

    private function addTacticalDestroyerInventedFromTwoRelics(): void
    {
        $this->addTacticalDestroyerInventedFromARelic();
        $this->sde['typeNames'][(string) self::MALFUNCTIONING_HULL_SECTION] = 'Malfunctioning Hull Section';
        $this->inventionsBySource[self::TACTICAL_DESTROYER][self::INTACT_HULL_SECTION] = $this->otherInventions[self::TACTICAL_DESTROYER];
        $this->inventionsBySource[self::TACTICAL_DESTROYER][self::MALFUNCTIONING_HULL_SECTION] = [
            't1BlueprintTypeId' => self::MALFUNCTIONING_HULL_SECTION,
            't2BlueprintTypeId' => self::TACTICAL_DESTROYER + self::BLUEPRINT_TYPE_ID_OFFSET,
            'probability' => 0.21,
            'baseRuns' => 10,
            'materials' => [['typeId' => self::DATACORE_NUCLEAR_PHYSICS, 'typeName' => 'Datacore - Nuclear Physics', 'quantity' => 5]],
        ];
    }

    private function inventionFailure(IndustryProjectService $service): array
    {
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });

        $failure = null;
        try {
            $service->createProject($this->owner, new CreateProjectData(
                name: 'Hail run',
                items: [['typeId' => self::HAIL_L, 'typeName' => 'Hail L', 'meLevel' => 2, 'teLevel' => 4, 'runs' => 1]],
            ));
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        return [$failure, $persisted];
    }

    private function createProjectFailure(array $items): array
    {
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $flushCount = 0;
        $this->entityManager->method('flush')->willReturnCallback(static function () use (&$flushCount): void {
            ++$flushCount;
        });

        $failure = null;
        try {
            $this->service->createProject($this->owner, new CreateProjectData(name: 'Fuel block run', items: $items));
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        return [$failure, $persisted, $flushCount];
    }

    private static function activityProduct(int $blueprintTypeId, int $activityId, int $productTypeId, int $outputPerRun): IndustryActivityProduct
    {
        return (new IndustryActivityProduct())
            ->setTypeId($blueprintTypeId)
            ->setActivityId($activityId)
            ->setProductTypeId($productTypeId)
            ->setQuantity($outputPerRun);
    }

    private static function activityIdOf(string $activity): int
    {
        return $activity === 'reaction' ? IndustryActivityType::Reaction->value : IndustryActivityType::Manufacturing->value;
    }
}
