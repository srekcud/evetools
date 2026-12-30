<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\User;
use App\Industry\Application\InventedProducts;
use App\Industry\Application\InventionCostPerRun;
use App\Industry\Application\JobInstallCostEstimates;
use App\Industry\Application\ProductionStructure;
use App\Industry\Domain\ActivityKind;
use App\Repository\CachedAssetRepository;
use App\Repository\Sde\IndustryActivityMaterialRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\FacilityTaxResolver;
use App\Service\Industry\PivotAdvisorService;
use App\Service\Industry\SalesFees\SalesFees;
use App\Service\JitaMarketService;
use App\Service\TypeNameResolver;
use App\Industry\Domain\SecurityClass;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use App\Tests\Unit\Service\Industry\Double\SellQuoteCallbacks;
use App\Tests\Unit\Support\LocatedQuantities;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(PivotAdvisorService::class)]
class PivotAdvisorServiceTest extends TestCase
{
    use ResolvesTypeNamesFromSde;
    use StubsPersonalStockReader;

    private IndustryActivityMaterialRepository&MockObject $materialRepository;
    private IndustryActivityProductRepository&MockObject $productRepository;
    private CachedAssetRepository&MockObject $assetRepository;
    private JitaMarketService&MockObject $jitaMarketService;
    private JobInstallCostEstimates&MockObject $jobInstallCostEstimates;
    private TypeNameResolver&MockObject $typeNameResolver;
    private EntityManagerInterface&MockObject $entityManager;
    private Connection&MockObject $connection;
    private User&MockObject $user;
    private InventedProducts&MockObject $inventedProducts;
    private InventionCostPerRun&MockObject $inventionCostCalculator;
    private PivotAdvisorService $service;
    private array $inventionCostPerRun = ['cost' => 0.0, 'unknownReason' => null];
    private array $inventionCostRequests = [];

    /** @var list<?string> */
    private array $inventionCostStructureIds = [];

    private ?InMemoryUserProductionStructures $structuresOfTheUser = null;

    private const SOLAR_SYSTEM_ID = 30002510;
    private const int REACTION_SOLAR_SYSTEM_ID = 30000144;
    private const string USER_ID = '0192f3a4-7b1c-7d2e-8f3a-4b5c6d7e8f90';
    private const BROKER_FEE = 0.036;
    private const SALES_TAX = 0.036;

    // Type IDs for test fixtures
    private const SOURCE_PRODUCT = 11379; // Sabre (source)
    private const SOURCE_BLUEPRINT = 11380;
    private const BUILDABLE_MAT_A = 11399; // Component A (buildable)
    private const BUILDABLE_MAT_B = 11400; // Component B (buildable)
    private const BUILDABLE_MAT_C = 11401; // Component C (buildable)
    private const RAW_MAT = 34; // Tritanium (not buildable)

    private const CANDIDATE_1 = 22456; // Candidate product 1
    private const CANDIDATE_1_BP = 22457;
    private const CANDIDATE_2 = 22458; // Candidate product 2
    private const CANDIDATE_2_BP = 22459;
    private const CANDIDATE_3 = 22460; // Candidate product 3 (shares 1/3 materials)
    private const CANDIDATE_3_BP = 22461;

    protected function setUp(): void
    {
        $this->materialRepository = $this->createMock(IndustryActivityMaterialRepository::class);
        $this->productRepository = $this->createMock(IndustryActivityProductRepository::class);
        $this->assetRepository = $this->createMock(CachedAssetRepository::class);
        $this->jitaMarketService = $this->createMock(JitaMarketService::class);
        $this->jobInstallCostEstimates = $this->createMock(JobInstallCostEstimates::class);
        $this->typeNameResolver = $this->createMock(TypeNameResolver::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->connection = $this->createMock(Connection::class);
        $this->user = $this->createMock(User::class);
        $this->user->method('getId')->willReturn(Uuid::fromString(self::USER_ID));

        $this->inventedProducts = $this->createMock(InventedProducts::class);
        $this->inventionCostCalculator = $this->createMock(InventionCostPerRun::class);

        $this->entityManager->method('getConnection')->willReturn($this->connection);

        // Default: no T2 products
        $this->inventedProducts->method('among')->willReturn([]);

        $this->service = new PivotAdvisorService(
            $this->materialRepository,
            $this->productRepository,
            $this->personalStockReaderOn($this->assetRepository),
            $this->jitaMarketService,
            $this->jobInstallCostEstimates,
            $this->typeNameResolver,
            $this->entityManager,
            $this->inventedProducts,
            $this->inventionCostCalculator,
            new FacilityTaxResolver(new InMemoryUserProductionStructures(), InMemorySystemCostIndices::none()),
        );
    }

    public function testAnalyzeWithBuildableMaterialsFindsAndRanksCandidates(): void
    {
        // Source blueprint found
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->setupBlueprintLookup($sourceBp);

        // Source materials: 2 buildable + 1 raw
        $this->materialRepository->method('findMaterialsForBlueprints')
            ->willReturnCallback(function (array $bpIds, array $actIds) {
                if (in_array(self::SOURCE_BLUEPRINT, $bpIds, true) && count($bpIds) === 1) {
                    return [
                        self::SOURCE_BLUEPRINT => [
                            ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 100],
                            ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 200],
                            ['materialTypeId' => self::BUILDABLE_MAT_C, 'quantity' => 50],
                            ['materialTypeId' => self::RAW_MAT, 'quantity' => 1000],
                        ],
                    ];
                }

                // Candidate materials
                $result = [];
                if (in_array(self::CANDIDATE_1_BP, $bpIds, true)) {
                    $result[self::CANDIDATE_1_BP] = [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 80],
                        ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 150],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 500],
                    ];
                }
                if (in_array(self::CANDIDATE_2_BP, $bpIds, true)) {
                    $result[self::CANDIDATE_2_BP] = [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 120],
                        ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 100],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 800],
                    ];
                }
                if (in_array(self::CANDIDATE_3_BP, $bpIds, true)) {
                    $result[self::CANDIDATE_3_BP] = [
                        ['materialTypeId' => self::BUILDABLE_MAT_C, 'quantity' => 30],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 2000],
                    ];
                }

                return $result;
            });

        // Buildable material check: A, B, C are buildable, RAW_MAT is not
        $this->setupBuildableMaterialCheck();

        // User stock
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 200,
            self::BUILDABLE_MAT_B => 300,
            self::BUILDABLE_MAT_C => 100,
        ]));

        // Reverse lookup returns 3 candidates
        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::CANDIDATE_2_BP, 'productTypeId' => self::CANDIDATE_2, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::CANDIDATE_3_BP, 'productTypeId' => self::CANDIDATE_3, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        // Jita prices
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000000.0,
            self::BUILDABLE_MAT_A => 100000.0,
            self::BUILDABLE_MAT_B => 50000.0,
            self::BUILDABLE_MAT_C => 200000.0,
            self::RAW_MAT => 5.0,
            self::CANDIDATE_1 => 40000000.0,
            self::CANDIDATE_2 => 60000000.0,
            self::CANDIDATE_3 => 20000000.0,
        ]));

        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 50.0,
            self::CANDIDATE_1 => 30.0,
            self::CANDIDATE_2 => 100.0,
            self::CANDIDATE_3 => 5.0,
        ]);

        // Not T2 (no invention)
        $this->connection->method('fetchFirstColumn')->willReturn([]);

        // Type names
        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source Ship',
            self::BUILDABLE_MAT_A => 'Component A',
            self::BUILDABLE_MAT_B => 'Component B',
            self::BUILDABLE_MAT_C => 'Component C',
            self::RAW_MAT => 'Tritanium',
            self::CANDIDATE_1 => 'Candidate Alpha',
            self::CANDIDATE_2 => 'Candidate Beta',
            self::CANDIDATE_3 => 'Candidate Gamma',
        ]);

        // Group names
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Destroyer'],
            ['type_id' => self::CANDIDATE_1, 'group_name' => 'Cruiser'],
            ['type_id' => self::CANDIDATE_2, 'group_name' => 'Battleship'],
            ['type_id' => self::CANDIDATE_3, 'group_name' => 'Frigate'],
        ]);

        // Job install cost
        $this->givenAJobInstallCostPerRunOf(50000.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        // Verify structure
        $this->assertSame(self::SOURCE_PRODUCT, $result['typeId']);
        $this->assertSame(self::SOURCE_PRODUCT, $result['sourceProduct']['typeId']);
        $this->assertNotEmpty($result['candidates']);
        $this->assertLessThanOrEqual(6, count($result['candidates']));

        // Candidates should be sorted by score descending
        for ($i = 1; $i < count($result['candidates']); $i++) {
            $this->assertGreaterThanOrEqual(
                $result['candidates'][$i]['score'],
                $result['candidates'][$i - 1]['score'],
                'Candidates should be sorted by score descending',
            );
        }

        // Each candidate should have required fields
        foreach ($result['candidates'] as $candidate) {
            $this->assertArrayHasKey('typeId', $candidate);
            $this->assertArrayHasKey('typeName', $candidate);
            $this->assertArrayHasKey('marginPercent', $candidate);
            $this->assertArrayHasKey('coveragePercent', $candidate);
            $this->assertArrayHasKey('missingComponents', $candidate);
            $this->assertArrayHasKey('additionalCost', $candidate);
            $this->assertArrayHasKey('score', $candidate);
        }
    }

    public function testCoverageCalculationIsValueWeighted(): void
    {
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->setupBlueprintLookup($sourceBp);

        // Source materials: 2 buildable
        $this->materialRepository->method('findMaterialsForBlueprints')
            ->willReturnCallback(function (array $bpIds) {
                if (in_array(self::SOURCE_BLUEPRINT, $bpIds, true) && count($bpIds) === 1) {
                    return [
                        self::SOURCE_BLUEPRINT => [
                            ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                            ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 20],
                        ],
                    ];
                }

                return [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                        ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 20],
                    ],
                ];
            });

        $this->setupBuildableMaterialCheck();

        // Stock: 5 of A (price 1000 each), 20 of B (price 100 each)
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 5, // covers 5 of 9 needed (after ME10: ceil(10*0.9)=9)
            self::BUILDABLE_MAT_B => 20, // covers all 18 needed (after ME10: ceil(20*0.9)=18)
        ]));

        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        // A costs 1000, B costs 100
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1000.0,
            self::BUILDABLE_MAT_B => 100.0,
            self::CANDIDATE_1 => 40000.0,
        ]));

        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 50.0,
            self::CANDIDATE_1 => 30.0,
        ]);

        $this->connection->method('fetchFirstColumn')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source',
            self::BUILDABLE_MAT_A => 'Mat A',
            self::BUILDABLE_MAT_B => 'Mat B',
            self::CANDIDATE_1 => 'Candidate',
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Group'],
            ['type_id' => self::CANDIDATE_1, 'group_name' => 'Group'],
        ]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        $this->assertCount(1, $result['candidates']);
        $candidate = $result['candidates'][0];

        // With ME10: A needs ceil(10*0.9)=9, B needs ceil(20*0.9)=18
        // Coverage numerator: min(5,9)*1000 + min(20,18)*100 = 5000 + 1800 = 6800
        // Coverage denominator: 9*1000 + 18*100 = 9000 + 1800 = 10800
        // Coverage = 6800/10800 * 100 = 62.96%
        $this->assertEqualsWithDelta(62.96, $candidate['coveragePercent'], 0.1);
    }

    public function testMissingComponentsComputation(): void
    {
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->setupBlueprintLookup($sourceBp);

        $this->materialRepository->method('findMaterialsForBlueprints')
            ->willReturnCallback(function (array $bpIds) {
                if (in_array(self::SOURCE_BLUEPRINT, $bpIds, true) && count($bpIds) === 1) {
                    return [
                        self::SOURCE_BLUEPRINT => [
                            ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 100],
                            ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 50],
                        ],
                    ];
                }

                return [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 100],
                        ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 50],
                    ],
                ];
            });

        $this->setupBuildableMaterialCheck();

        // Stock: 50 of A (needs 90 after ME), 0 of B (needs 45 after ME)
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 50,
            // B not in stock at all
        ]));

        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1000.0,
            self::BUILDABLE_MAT_B => 2000.0,
            self::CANDIDATE_1 => 40000.0,
        ]));

        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 10.0,
            self::CANDIDATE_1 => 10.0,
        ]);

        $this->connection->method('fetchFirstColumn')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source',
            self::BUILDABLE_MAT_A => 'Mat A',
            self::BUILDABLE_MAT_B => 'Mat B',
            self::CANDIDATE_1 => 'Candidate',
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Group'],
            ['type_id' => self::CANDIDATE_1, 'group_name' => 'Group'],
        ]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        $this->assertNotEmpty($result['candidates']);
        $candidate = $result['candidates'][0];

        // ME10: A needs ceil(100*0.9)=90, have 50, missing 40, cost = 40*1000 = 40000
        // ME10: B needs ceil(50*0.9)=45, have 0, missing 45, cost = 45*2000 = 90000
        $this->assertCount(2, $candidate['missingComponents']);

        $missingA = null;
        $missingB = null;
        foreach ($candidate['missingComponents'] as $mc) {
            if ($mc['typeId'] === self::BUILDABLE_MAT_A) {
                $missingA = $mc;
            }
            if ($mc['typeId'] === self::BUILDABLE_MAT_B) {
                $missingB = $mc;
            }
        }

        $this->assertNotNull($missingA);
        $this->assertSame(40, $missingA['quantity']);
        $this->assertSame(40000.0, $missingA['cost']);

        $this->assertNotNull($missingB);
        $this->assertSame(45, $missingB['quantity']);
        $this->assertSame(90000.0, $missingB['cost']);

        // Total additional cost = 40000 + 90000 = 130000
        $this->assertSame(130000.0, $candidate['additionalCost']);
    }

    public function testNoCandidatesWhenOnlyRawMaterials(): void
    {
        // Source uses only raw materials (no buildable)
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);

        $this->productRepository->method('findBlueprintForProduct')
            ->willReturnCallback(function (int $typeId, int $activityId) use ($sourceBp) {
                if ($typeId === self::SOURCE_PRODUCT && $activityId === 1) {
                    return $sourceBp;
                }

                return null; // No blueprints for any material = all are raw
            });

        $this->materialRepository->method('findMaterialsForBlueprints')->willReturn([
            self::SOURCE_BLUEPRINT => [
                ['materialTypeId' => self::RAW_MAT, 'quantity' => 1000],
            ],
        ]);

        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([]));

        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::RAW_MAT => 5.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 10.0,
        ]);

        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source',
            self::RAW_MAT => 'Tritanium',
        ]);
        $this->typeNameResolver->method('findName')->willReturn('Source');
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Group'],
        ]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        $this->assertEmpty($result['candidates']);
        $this->assertEmpty($result['matrix']);
        $this->assertSame(self::SOURCE_PRODUCT, $result['sourceProduct']['typeId']);
    }

    public function testFullCoverageMeansZeroAdditionalCost(): void
    {
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->setupBlueprintLookup($sourceBp);

        $this->materialRepository->method('findMaterialsForBlueprints')
            ->willReturnCallback(function (array $bpIds) {
                if (in_array(self::SOURCE_BLUEPRINT, $bpIds, true) && count($bpIds) === 1) {
                    return [
                        self::SOURCE_BLUEPRINT => [
                            ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                        ],
                    ];
                }

                return [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                    ],
                ];
            });

        $this->setupBuildableMaterialCheck();

        // Plenty of stock (more than needed after ME)
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 99999,
        ]));

        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1000.0,
            self::CANDIDATE_1 => 40000.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 10.0,
            self::CANDIDATE_1 => 10.0,
        ]);

        $this->connection->method('fetchFirstColumn')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source',
            self::BUILDABLE_MAT_A => 'Mat A',
            self::CANDIDATE_1 => 'Candidate',
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Group'],
            ['type_id' => self::CANDIDATE_1, 'group_name' => 'Group'],
        ]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        $candidate = $result['candidates'][0];

        $this->assertSame(100.0, $candidate['coveragePercent']);
        $this->assertSame(0.0, $candidate['additionalCost']);
        $this->assertEmpty($candidate['missingComponents']);
    }

    public function testMatrixStructureHasCorrectRowsAndColumns(): void
    {
        $sourceBp = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->setupBlueprintLookup($sourceBp);

        $this->materialRepository->method('findMaterialsForBlueprints')
            ->willReturnCallback(function (array $bpIds) {
                if (in_array(self::SOURCE_BLUEPRINT, $bpIds, true) && count($bpIds) === 1) {
                    return [
                        self::SOURCE_BLUEPRINT => [
                            ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                            ['materialTypeId' => self::BUILDABLE_MAT_B, 'quantity' => 20],
                            ['materialTypeId' => self::RAW_MAT, 'quantity' => 1000],
                        ],
                    ];
                }

                return [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 15],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 500],
                    ],
                ];
            });

        $this->setupBuildableMaterialCheck();

        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 100,
            self::BUILDABLE_MAT_B => 0,
        ]));

        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1000.0,
            self::BUILDABLE_MAT_B => 2000.0,
            self::RAW_MAT => 5.0,
            self::CANDIDATE_1 => 40000.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 10.0,
            self::CANDIDATE_1 => 10.0,
        ]);

        $this->connection->method('fetchFirstColumn')->willReturn([]);
        $this->typeNameResolver->method('findNames')->willReturn([
            self::SOURCE_PRODUCT => 'Source',
            self::BUILDABLE_MAT_A => 'Mat A',
            self::BUILDABLE_MAT_B => 'Mat B',
            self::RAW_MAT => 'Tritanium',
            self::CANDIDATE_1 => 'Candidate',
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Destroyer'],
            ['type_id' => self::CANDIDATE_1, 'group_name' => 'Cruiser'],
        ]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $result = $this->service->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        // Matrix rows = buildable materials (A and B, not RAW_MAT)
        $this->assertCount(2, $result['matrix']);

        $matARow = null;
        $matBRow = null;
        foreach ($result['matrix'] as $row) {
            if ($row['typeId'] === self::BUILDABLE_MAT_A) {
                $matARow = $row;
            }
            if ($row['typeId'] === self::BUILDABLE_MAT_B) {
                $matBRow = $row;
            }
        }

        $this->assertNotNull($matARow);
        $this->assertNotNull($matBRow);

        // Matrix columns = [source, candidate1]
        $this->assertSame([self::SOURCE_PRODUCT, self::CANDIDATE_1], $result['matrixProductIds']);

        // Mat A: source uses it (covered), candidate uses it (covered)
        $this->assertSame('covered', $matARow['candidates'][self::SOURCE_PRODUCT]['status']);
        $this->assertSame('covered', $matARow['candidates'][self::CANDIDATE_1]['status']);

        // Mat B: source uses it (none, stock=0), candidate doesn't use it (none, needed=0)
        $this->assertSame('none', $matBRow['candidates'][self::SOURCE_PRODUCT]['status']);
        $this->assertSame('none', $matBRow['candidates'][self::CANDIDATE_1]['status']);
        $this->assertSame(0, $matBRow['candidates'][self::CANDIDATE_1]['needed']);
    }

    private const array PIVOT_SDE_TYPE_NAMES = [
        self::SOURCE_PRODUCT => 'Source Ship',
        self::BUILDABLE_MAT_A => 'Component A',
        self::BUILDABLE_MAT_B => 'Component B',
        self::RAW_MAT => 'Tritanium',
        self::CANDIDATE_1 => 'Candidate Alpha',
        self::CANDIDATE_2 => 'Candidate Beta',
    ];
    private const float JOB_INSTALL_COST_PER_RUN = 1500.0;

    #[Group('issue-115')]
    public function testPivotAnalysisOfTypesKnownToTheSdeKeepsTheirSdeNames(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::BUILDABLE_MAT_B, self::CANDIDATE_1);

        $result = $this->analyzeOnSdeKnowingPivotTypes();

        $this->assertSame('Source Ship', $result['sourceProduct']['typeName']);
        $this->assertSame(['Component A', 'Component B'], array_column($result['sourceProduct']['keyComponents'], 'typeName'));
        $this->assertSame(['Component A', 'Component B'], array_column($result['matrix'], 'typeName'));
        $this->assertSame(['Candidate Alpha', 'Candidate Beta'], array_column($result['candidates'], 'typeName'));
        $this->assertSame(['Component B'], array_column($result['candidates'][0]['missingComponents'], 'typeName'));
        $this->assertSame(['Component A'], array_column($result['candidates'][1]['missingComponents'], 'typeName'));
    }

    #[Group('issue-115')]
    public function testMaterialMissingFromTheSdeHasAnUnknownNameInThePivotMatrixWithTheMeAdjustedQuantitiesAndUnchangedCosts(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::ROBOTICS_TYPE_ID, self::CANDIDATE_1);

        $result = $this->analyzeOnSdeKnowingPivotTypes();

        $this->assertSame([
            [
                'typeId' => self::BUILDABLE_MAT_A,
                'typeName' => 'Component A',
                'inStock' => 50,
                'stockByStation' => [],
                'candidates' => [
                    self::SOURCE_PRODUCT => ['needed' => 9, 'status' => 'covered'],
                    self::CANDIDATE_1 => ['needed' => 27, 'status' => 'covered'],
                    self::CANDIDATE_2 => ['needed' => 54, 'status' => 'partial'],
                ],
            ],
            [
                'typeId' => self::ROBOTICS_TYPE_ID,
                'typeName' => null,
                'inStock' => 6,
                'stockByStation' => [],
                'candidates' => [
                    self::SOURCE_PRODUCT => ['needed' => 18, 'status' => 'partial'],
                    self::CANDIDATE_1 => ['needed' => 36, 'status' => 'partial'],
                    self::CANDIDATE_2 => ['needed' => 0, 'status' => 'none'],
                ],
            ],
        ], $result['matrix']);
        $this->assertSame(
            [['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => null, 'quantity' => 30, 'cost' => 75000.0]],
            $result['candidates'][0]['missingComponents'],
        );
        $this->assertSame(75000.0, $result['candidates'][0]['additionalCost']);
        $this->assertSame(
            [
                ['typeId' => self::BUILDABLE_MAT_A, 'typeName' => 'Component A', 'inStock' => 50, 'stockByStation' => []],
                ['typeId' => self::ROBOTICS_TYPE_ID, 'typeName' => null, 'inStock' => 6, 'stockByStation' => []],
            ],
            $result['sourceProduct']['keyComponents'],
        );
        $this->assertSame(1292.0, $result['sourceProduct']['marginPercent']);
    }

    #[Group('issue-115')]
    public function testSourceProductMissingFromTheSdeWithoutBlueprintHasAnUnknownName(): void
    {
        $this->productRepository->method('findBlueprintForProduct')->willReturn(null);

        $result = $this->pivotAdvisorOnSdeKnowing(self::PIVOT_SDE_TYPE_NAMES)->analyze(
            self::ROBOTICS_TYPE_ID,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );

        $this->assertSame([
            'typeId' => self::ROBOTICS_TYPE_ID,
            'sourceProduct' => [
                'typeId' => self::ROBOTICS_TYPE_ID,
                'typeName' => null,
                'groupName' => '',
                'marginPercent' => null,
                'sellPrice' => null,
                'dailyVolume' => null,
                'keyComponents' => [],
            ],
            'matrix' => [],
            'candidates' => [],
            'matrixProductIds' => [self::ROBOTICS_TYPE_ID],
            'assetsReadState' => null,
        ], $result);
    }

    #[Group('issue-115')]
    public function testCandidateProductMissingFromTheSdeHasAnUnknownNameWithUnchangedMarginAndRank(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::BUILDABLE_MAT_B, self::ROBOTICS_TYPE_ID);

        $result = $this->analyzeOnSdeKnowingPivotTypes();

        $this->assertSame([
            [
                'typeId' => self::ROBOTICS_TYPE_ID,
                'typeName' => null,
                'groupName' => 'Cruiser',
                'marginPercent' => 207.41,
                'profitPerUnit' => 250450.0,
                'dailyVolume' => 9.0,
                'coveragePercent' => 35.9,
                'missingComponents' => [['typeId' => self::BUILDABLE_MAT_B, 'typeName' => 'Component B', 'quantity' => 30, 'cost' => 75000.0]],
                'additionalCost' => 75000.0,
                'estimatedProfit' => 250450.0,
                'score' => 7445.56,
                'unknownReason' => null,
                'missingPriceTypeIds' => [],
            ],
            [
                'typeId' => self::CANDIDATE_2,
                'typeName' => 'Candidate Beta',
                'groupName' => 'Battleship',
                'marginPercent' => 115.81,
                'profitPerUnit' => 74700.0,
                'dailyVolume' => 3.0,
                'coveragePercent' => 92.59,
                'missingComponents' => [['typeId' => self::BUILDABLE_MAT_A, 'typeName' => 'Component A', 'quantity' => 4, 'cost' => 4000.0]],
                'additionalCost' => 4000.0,
                'estimatedProfit' => 74700.0,
                'score' => 6456.2,
                'unknownReason' => null,
                'missingPriceTypeIds' => [],
            ],
        ], array_map($this->withoutPriceSources(...), $result['candidates']));
        $this->assertSame([self::SOURCE_PRODUCT, self::ROBOTICS_TYPE_ID, self::CANDIDATE_2], $result['matrixProductIds']);
    }

    #[Group('issue-132')]
    public function testPivotMatrixNeedMinusStockOfACandidateComponentEqualsItsMissingQuantity(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::BUILDABLE_MAT_B, self::CANDIDATE_1);

        $result = $this->analyzeOnSdeKnowingPivotTypes();

        $row = $this->matrixRowOf(self::BUILDABLE_MAT_B, $result);
        $this->assertSame(36, $row['candidates'][self::CANDIDATE_1]['needed']);
        $this->assertSame(6, $row['inStock']);
        $this->assertSame(30, $result['candidates'][0]['missingComponents'][0]['quantity']);
        $this->assertSame(18, $row['candidates'][self::SOURCE_PRODUCT]['needed']);
    }

    #[Group('issue-132')]
    public function testPivotMatrixNeedScalesWithTheRunsLikeTheMissingQuantity(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::BUILDABLE_MAT_B, self::CANDIDATE_1);

        $result = $this->analyzeOnSdeKnowingPivotTypes(3);

        $row = $this->matrixRowOf(self::BUILDABLE_MAT_B, $result);
        $this->assertSame(108, $row['candidates'][self::CANDIDATE_1]['needed']);
        $this->assertSame(54, $row['candidates'][self::SOURCE_PRODUCT]['needed']);
        $missingByType = array_column($result['candidates'][0]['missingComponents'], 'quantity', 'typeId');
        $this->assertSame(102, $missingByType[self::BUILDABLE_MAT_B]);
    }

    #[Group('issue-132')]
    public function testPivotMatrixCellIsCoveredWhenTheStockCoversTheMeAdjustedNeedButNotTheBaseNeed(): void
    {
        $this->givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(self::BUILDABLE_MAT_B, self::CANDIDATE_1, 38);

        $result = $this->analyzeOnSdeKnowingPivotTypes();

        $row = $this->matrixRowOf(self::BUILDABLE_MAT_B, $result);
        $this->assertSame(['needed' => 36, 'status' => 'covered'], $row['candidates'][self::CANDIDATE_1]);
        $this->assertSame([], $result['candidates'][0]['missingComponents']);
    }

    #[Group('issue-132')]
    public function testPivotMatrixNeedOfEachCandidateAppliesItsOwnMeAndMatchesItsMissingQuantity(): void
    {
        $result = $this->analyzeT1T2AndReactionCandidates();

        $row = $this->matrixRowOf(self::BUILDABLE_MAT_A, $result);
        $this->assertSame(30, $row['candidates'][self::CANDIDATE_1]['needed']);
        $this->assertSame(147, $row['candidates'][self::CANDIDATE_2]['needed']);
        $this->assertSame(33, $row['candidates'][self::REACTION_CANDIDATE]['needed']);
    }

    private function matrixRowOf(int $materialTypeId, array $result): array
    {
        foreach ($result['matrix'] as $row) {
            if ($row['typeId'] === $materialTypeId) {
                return $row;
            }
        }

        $this->fail('No matrix row for the material ' . $materialTypeId);
    }

    private function givenSourceSharingTwoBuildableMaterialsWithTwoCandidates(int $sharedMaterialTypeId, int $firstCandidateTypeId, int $sharedMaterialStock = 6): void
    {
        $sourceBlueprint = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $componentBlueprint = $this->createBlueprintProduct(99001, self::BUILDABLE_MAT_A, 1, 1);
        $sharedMaterialBlueprint = $this->createBlueprintProduct(99002, $sharedMaterialTypeId, 1, 1);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => match (true) {
                $activityId !== 1 => null,
                $typeId === self::SOURCE_PRODUCT => $sourceBlueprint,
                $typeId === self::BUILDABLE_MAT_A => $componentBlueprint,
                $typeId === $sharedMaterialTypeId => $sharedMaterialBlueprint,
                default => null,
            },
        );

        $this->materialRepository->method('findMaterialsForBlueprints')->willReturnCallback(
            static fn (array $blueprintTypeIds): array => $blueprintTypeIds === [self::SOURCE_BLUEPRINT]
                ? [self::SOURCE_BLUEPRINT => [
                    ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                    ['materialTypeId' => $sharedMaterialTypeId, 'quantity' => 20],
                    ['materialTypeId' => self::RAW_MAT, 'quantity' => 1000],
                ]]
                : [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 30],
                        ['materialTypeId' => $sharedMaterialTypeId, 'quantity' => 40],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 500],
                    ],
                    self::CANDIDATE_2_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 60],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 2000],
                    ],
                ],
        );
        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => $firstCandidateTypeId, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::CANDIDATE_2_BP, 'productTypeId' => self::CANDIDATE_2, 'outputPerRun' => 1, 'activityId' => 1],
        ]);

        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([
            self::BUILDABLE_MAT_A => 50,
            $sharedMaterialTypeId => $sharedMaterialStock,
        ]));
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 900000.0,
            self::BUILDABLE_MAT_A => 1000.0,
            $sharedMaterialTypeId => 2500.0,
            self::RAW_MAT => 5.0,
            $firstCandidateTypeId => 400000.0,
            self::CANDIDATE_2 => 150000.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 12.0,
            $firstCandidateTypeId => 9.0,
            self::CANDIDATE_2 => 3.0,
        ]);

        $this->connection->method('fetchAllAssociative')->willReturn([
            ['type_id' => self::SOURCE_PRODUCT, 'group_name' => 'Destroyer'],
            ['type_id' => $firstCandidateTypeId, 'group_name' => 'Cruiser'],
            ['type_id' => self::CANDIDATE_2, 'group_name' => 'Battleship'],
        ]);
        $this->givenAJobInstallCostPerRunOf(self::JOB_INSTALL_COST_PER_RUN);
    }

    private function analyzeOnSdeKnowingPivotTypes(int $runs = 1): array
    {
        return $this->pivotAdvisorOnSdeKnowing(self::PIVOT_SDE_TYPE_NAMES)->analyze(
            self::SOURCE_PRODUCT,
            $runs,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );
    }

    private function pivotAdvisorOnSdeKnowing(array $typeNamesByTypeId, InMemoryUserProductionStructures $productionStructures = new InMemoryUserProductionStructures()): PivotAdvisorService
    {
        return new PivotAdvisorService(
            $this->materialRepository,
            $this->productRepository,
            $this->personalStockReaderOn($this->assetRepository),
            $this->jitaMarketService,
            $this->jobInstallCostEstimates,
            new TypeNameResolver($this->sdeTypeRepositoryKnowing($typeNamesByTypeId)),
            $this->entityManager,
            $this->inventedProducts,
            $this->inventionCostCalculator,
            new FacilityTaxResolver($productionStructures, InMemorySystemCostIndices::none()),
        );
    }

    // --- Helper methods ---

    private function createBlueprintProduct(int $bpTypeId, int $productTypeId, int $quantity, int $activityId): IndustryActivityProduct
    {
        $bp = new IndustryActivityProduct();
        $bp->setTypeId($bpTypeId);
        $bp->setProductTypeId($productTypeId);
        $bp->setQuantity($quantity);
        $bp->setActivityId($activityId);

        return $bp;
    }

    /**
     * Setup findBlueprintForProduct to return source blueprint and buildable material blueprints.
     */
    private function setupBlueprintLookup(IndustryActivityProduct $sourceBp): void
    {
        $matABp = $this->createBlueprintProduct(99001, self::BUILDABLE_MAT_A, 1, 1);
        $matBBp = $this->createBlueprintProduct(99002, self::BUILDABLE_MAT_B, 1, 1);
        $matCBp = $this->createBlueprintProduct(99003, self::BUILDABLE_MAT_C, 1, 1);

        $this->productRepository->method('findBlueprintForProduct')
            ->willReturnCallback(function (int $typeId, int $activityId) use ($sourceBp, $matABp, $matBBp, $matCBp) {
                if ($typeId === self::SOURCE_PRODUCT && $activityId === 1) {
                    return $sourceBp;
                }
                if ($typeId === self::BUILDABLE_MAT_A && $activityId === 1) {
                    return $matABp;
                }
                if ($typeId === self::BUILDABLE_MAT_B && $activityId === 1) {
                    return $matBBp;
                }
                if ($typeId === self::BUILDABLE_MAT_C && $activityId === 1) {
                    return $matCBp;
                }

                return null;
            });
    }

    /**
     * Setup the buildable material check: A, B, C are buildable, RAW_MAT is not.
     */
    private function setupBuildableMaterialCheck(): void
    {
        // Already handled via setupBlueprintLookup - materials with blueprints are buildable
    }

    private const int REACTION_CANDIDATE = 22462;
    private const int REACTION_CANDIDATE_FORMULA = 22463;

    public function testCandidateMaterialQuantitiesOfAT1ProductApplyMe10RoundedUpPerMaterial(): void
    {
        $candidate = $this->candidateOf(self::CANDIDATE_1, $this->analyzeT1T2AndReactionCandidates());

        $this->assertSame([self::BUILDABLE_MAT_A => 30], $this->missingQuantitiesOf($candidate));
        $this->assertSame(39000.0, $candidate['additionalCost']);
        $this->assertSame(53758.0, $candidate['profitPerUnit']);
    }

    public function testCandidateMaterialQuantitiesOfAT2ProductApplyMe2RoundedUpPerMaterial(): void
    {
        $candidate = $this->candidateOf(self::CANDIDATE_2, $this->analyzeT1T2AndReactionCandidates());

        $this->assertSame([self::BUILDABLE_MAT_A => 147], $this->missingQuantitiesOf($candidate));
        $this->assertSame(191100.0, $candidate['additionalCost']);
        $this->assertSame(179902.0, $candidate['profitPerUnit']);
    }

    #[Group('issue-124')]
    public function testCandidateT2ProfitPerUnitPaysTheExpectedInventionCostPerRun(): void
    {
        $this->inventionCostPerRun = ['cost' => 1000.0, 'unknownReason' => null];

        $candidate = $this->candidateOf(self::CANDIDATE_2, $this->analyzeT1T2AndReactionCandidates());

        $this->assertSame(178902.0, $candidate['profitPerUnit']);
        $this->assertNull($candidate['unknownReason']);
    }

    #[Group('issue-124')]
    public function testCandidateT2WithAnUnknownInventionCostHasUnknownMarginProfitAndScoreWithTheInventionReason(): void
    {
        $this->inventionCostPerRun = ['cost' => null, 'unknownReason' => 'missing_invention_probability'];

        $candidate = $this->candidateOf(self::CANDIDATE_2, $this->analyzeT1T2AndReactionCandidates());

        $this->assertNull($candidate['marginPercent']);
        $this->assertNull($candidate['profitPerUnit']);
        $this->assertNull($candidate['score']);
        $this->assertSame('missing_invention_probability', $candidate['unknownReason']);
    }

    #[Group('issue-124')]
    public function testInventionCostIsAskedOnlyForTheT2CandidateWithTheManufacturingSystemAndFacilityTax(): void
    {
        $this->analyzeT1T2AndReactionCandidates();

        $this->assertSame([[self::CANDIDATE_2, self::SOLAR_SYSTEM_ID, 0.25]], $this->inventionCostRequests);
    }

    #[Group('issue-124')]
    public function testSourceProductDeclaredT2MarginPaysTheExpectedInventionCostPerRun(): void
    {
        $this->inventionCostPerRun = ['cost' => 1000.0, 'unknownReason' => null];

        $result = $this->analyzeT1T2AndReactionCandidates(self::SOURCE_PRODUCT);

        $this->assertSame(350.57, $result['sourceProduct']['marginPercent']);
    }

    #[Group('issue-124')]
    public function testSourceProductDeclaredT2WithAnUnknownInventionCostHasAnUnknownMarginWithTheInventionReason(): void
    {
        $this->inventionCostPerRun = ['cost' => null, 'unknownReason' => 'missing_market_price'];

        $result = $this->analyzeT1T2AndReactionCandidates(self::SOURCE_PRODUCT);

        $this->assertNull($result['sourceProduct']['marginPercent']);
        $this->assertSame('missing_market_price', $result['sourceProduct']['unknownReason']);
    }

    public function testCandidateMaterialQuantitiesOfAReactionKeepTheBaseQuantities(): void
    {
        $candidate = $this->candidateOf(self::REACTION_CANDIDATE, $this->analyzeT1T2AndReactionCandidates());

        $this->assertSame([self::BUILDABLE_MAT_A => 33], $this->missingQuantitiesOf($candidate));
        $this->assertSame(42900.0, $candidate['additionalCost']);
        $this->assertSame(22018.0, $candidate['profitPerUnit']);
    }

    public function testSourceProductMarginAppliesMe10RoundedUpPerMaterial(): void
    {
        $result = $this->analyzeT1T2AndReactionCandidates();

        $this->assertSame(400.0, $result['sourceProduct']['marginPercent']);
    }

    #[Group('issue-293')]
    public function testSourceProductDeclaredInventedByTheInventedProductsHasAMarginApplyingMe2RoundedUpPerMaterial(): void
    {
        $result = $this->analyzeT1T2AndReactionCandidates(self::SOURCE_PRODUCT);

        $this->assertSame(399.03, $result['sourceProduct']['marginPercent']);
    }

    #[Group('issue-293')]
    public function testSourceProductBuiltFromRawMaterialsOnlyHasAMarginApplyingMe10WhenTheInventedProductsDoNotDeclareIt(): void
    {
        $result = $this->analyzeSourceProductBuiltFromRawMaterialsOnly();

        $this->assertSame(931.11, $result['sourceProduct']['marginPercent']);
    }

    #[Group('issue-293')]
    public function testSourceProductBuiltFromRawMaterialsOnlyDeclaredInventedByTheInventedProductsHasAMarginApplyingMe2(): void
    {
        $result = $this->analyzeSourceProductBuiltFromRawMaterialsOnly(self::SOURCE_PRODUCT);

        $this->assertSame(846.94, $result['sourceProduct']['marginPercent']);
    }

    private function analyzeSourceProductBuiltFromRawMaterialsOnly(int ...$productTypeIdsDeclaredT2): array
    {
        $sourceBlueprint = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => $typeId === self::SOURCE_PRODUCT && $activityId === 1 ? $sourceBlueprint : null,
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturn([
            self::SOURCE_BLUEPRINT => [['materialTypeId' => self::RAW_MAT, 'quantity' => 1000]],
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([]));
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::RAW_MAT => 5.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([self::SOURCE_PRODUCT => 10.0]);
        $this->connection->method('fetchAllAssociative')->willReturn([]);
        $this->givenAJobInstallCostPerRunOf(0.0);
        $this->givenProductTypeIdsDeclaredInventedByTheInventedProducts($productTypeIdsDeclaredT2);

        return $this->pivotAdvisorOnSdeKnowing([])->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );
    }

    private function givenProductTypeIdsDeclaredInventedByTheInventedProducts(array $productTypeIdsDeclaredT2): void
    {
        $this->inventionCostCalculator->method('of')->willReturnCallback(
            function (int $typeId, int $solarSystemId, ?float $facilityTaxPercent, ?ProductionStructure $structure, ?int $sourceBlueprintTypeId = null): array {
                $this->inventionCostStructureIds[] = $structure?->id;
                $this->inventionCostRequests[] = [$typeId, $solarSystemId, $facilityTaxPercent];

                return $this->inventionCostPerRun;
            },
        );
        $this->inventedProducts->method('contains')->willReturnCallback(
            static fn (int $productTypeId): bool => in_array($productTypeId, $productTypeIdsDeclaredT2, true),
        );
    }

    public function testInstallCostOfEveryActivityUsesTheNpcStationFacilityTaxWhenTheUserHasNoStructure(): void
    {
        $this->givenManufacturingAndReactionCandidatesOfAManufacturingSource();
        $installCostRequests = $this->givenJobInstallCostsRecorded();

        $this->pivotAdvisorOnSdeKnowing([])->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::SOLAR_SYSTEM_ID);

        $this->assertSame([['manufacturing', 0.25], ['manufacturing', 0.25], ['reaction', 0.25]], $this->sorted($installCostRequests));
    }

    public function testInstallCostOfEachActivityUsesTheFacilityTaxOfTheUserStructureAbleToRunIt(): void
    {
        $this->givenManufacturingAndReactionCandidatesOfAManufacturingSource();
        $installCostRequests = $this->givenJobInstallCostsRecorded();
        $productionStructures = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::tataraWithFacilityTax('tatara', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.02),
        ]]);

        $this->pivotAdvisorOnSdeKnowing([], $productionStructures)->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::SOLAR_SYSTEM_ID);

        $this->assertSame([['manufacturing', 0.25], ['manufacturing', 0.25], ['reaction', 2.0]], $this->sorted($installCostRequests));
    }

    #[Group('issue-526')]
    public function testInstallCostOfEachActivityIsAskedWithTheStructureThatRunsIt(): void
    {
        $this->givenManufacturingAndReactionCandidatesOfAManufacturingSource();
        $installCostRequests = $this->givenJobInstallCostsRecorded();
        $productionStructures = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::raitaruWithFacilityTax('raitaru', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.05),
            ProductionStructures::tataraWithFacilityTax('tatara', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.02),
        ]]);

        $this->pivotAdvisorOnSdeKnowing([], $productionStructures)->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::SOLAR_SYSTEM_ID);

        $structureIdsByActivity = $installCostRequests->structureIdsByActivity;
        sort($structureIdsByActivity);
        $this->assertSame([['manufacturing', 'raitaru'], ['manufacturing', 'raitaru'], ['reaction', 'tatara']], $structureIdsByActivity);
    }

    #[Group('issue-526')]
    public function testInventionCostIsAskedWithTheManufacturingStructure(): void
    {
        $this->structuresOfTheUser = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::raitaruWithFacilityTax('raitaru', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.05),
        ]]);

        $this->analyzeT1T2AndReactionCandidates();

        $this->assertSame(['raitaru'], $this->inventionCostStructureIds);
    }

    #[Group('issue-135')]
    public function testSourceProductIsPricedThroughTheOnDemandFallbackAndNeverFromTheCacheAlone(): void
    {
        $sourceFormula = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 11);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => self::SOURCE_PRODUCT === $typeId && 11 === $activityId ? $sourceFormula : null,
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturn([
            self::SOURCE_BLUEPRINT => [['materialTypeId' => self::RAW_MAT, 'quantity' => 33]],
        ]);
        $this->jitaMarketService->expects($this->never())->method('getPrices');
        $this->jitaMarketService->expects($this->atLeastOnce())->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([self::SOURCE_PRODUCT => 50000.0, self::RAW_MAT => 6.0]));
        $this->givenJobInstallCostsRecorded();

        $this->pivotAdvisorOnSdeKnowing([], new InMemoryUserProductionStructures())->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::SOLAR_SYSTEM_ID);
    }

    public function testInstallCostOfAReactionSourceProductUsesTheFacilityTaxOfTheUserRefinery(): void
    {
        $sourceFormula = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 11);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => self::SOURCE_PRODUCT === $typeId && 11 === $activityId ? $sourceFormula : null,
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturn([
            self::SOURCE_BLUEPRINT => [['materialTypeId' => self::RAW_MAT, 'quantity' => 33]],
        ]);
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([self::SOURCE_PRODUCT => 50000.0, self::RAW_MAT => 6.0]));
        $installCostRequests = $this->givenJobInstallCostsRecorded();
        $productionStructures = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::tataraWithFacilityTax('tatara', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.02),
        ]]);

        $this->pivotAdvisorOnSdeKnowing([], $productionStructures)->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::SOLAR_SYSTEM_ID);

        $this->assertSame([['reaction', 2.0]], $installCostRequests->requests);
    }

    #[Group('issue-128')]
    public function testInstallCostOfAReactionCandidateIsEstimatedInTheReactionSolarSystemAndOfAManufacturingCandidateInTheManufacturingOne(): void
    {
        $this->givenManufacturingAndReactionCandidatesOfAManufacturingSource();
        $installCostRequests = $this->givenJobInstallCostsRecorded();
        $productionStructures = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::tataraWithFacilityTax('tatara-manufacturing-system', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.07),
            ProductionStructures::tataraWithFacilityTax('tatara-reaction-system', SecurityClass::NullSec, self::REACTION_SOLAR_SYSTEM_ID, 0.02),
        ]]);

        $this->pivotAdvisorOnSdeKnowing([], $productionStructures)->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::REACTION_SOLAR_SYSTEM_ID);

        $this->assertSame(
            [[30000144, 'reaction', 2.0], [30002510, 'manufacturing', 0.25], [30002510, 'manufacturing', 0.25]],
            $this->sortedWithSolarSystem($installCostRequests),
        );
    }

    #[Group('issue-128')]
    public function testInstallCostOfAReactionSourceProductIsEstimatedInTheReactionSolarSystem(): void
    {
        $sourceFormula = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 11);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => self::SOURCE_PRODUCT === $typeId && 11 === $activityId ? $sourceFormula : null,
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturn([
            self::SOURCE_BLUEPRINT => [['materialTypeId' => self::RAW_MAT, 'quantity' => 33]],
        ]);
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([self::SOURCE_PRODUCT => 50000.0, self::RAW_MAT => 6.0]));
        $installCostRequests = $this->givenJobInstallCostsRecorded();
        $productionStructures = new InMemoryUserProductionStructures([self::USER_ID => [
            ProductionStructures::tataraWithFacilityTax('tatara-manufacturing-system', SecurityClass::NullSec, self::SOLAR_SYSTEM_ID, 0.07),
            ProductionStructures::tataraWithFacilityTax('tatara-reaction-system', SecurityClass::NullSec, self::REACTION_SOLAR_SYSTEM_ID, 0.02),
        ]]);

        $this->pivotAdvisorOnSdeKnowing([], $productionStructures)->analyze(self::SOURCE_PRODUCT, 1, self::SOLAR_SYSTEM_ID, new SalesFees(self::BROKER_FEE, self::SALES_TAX), $this->user, self::REACTION_SOLAR_SYSTEM_ID);

        $this->assertSame([[30000144, 'reaction', 2.0]], $installCostRequests->requestsWithSolarSystem);
    }

    private function analyzeT1T2AndReactionCandidates(int ...$productTypeIdsDeclaredT2): array
    {
        $sourceBlueprint = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $componentBlueprint = $this->createBlueprintProduct(99001, self::BUILDABLE_MAT_A, 1, 1);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => match (true) {
                $activityId !== 1 => null,
                $typeId === self::SOURCE_PRODUCT => $sourceBlueprint,
                $typeId === self::BUILDABLE_MAT_A => $componentBlueprint,
                default => null,
            },
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturnCallback(
            static fn (array $blueprintTypeIds): array => $blueprintTypeIds === [self::SOURCE_BLUEPRINT]
                ? [self::SOURCE_BLUEPRINT => [
                    ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 7],
                    ['materialTypeId' => self::RAW_MAT, 'quantity' => 33],
                ]]
                : [
                    self::CANDIDATE_1_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 33],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 7],
                    ],
                    self::CANDIDATE_2_BP => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 150],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 33],
                    ],
                    self::REACTION_CANDIDATE_FORMULA => [
                        ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 33],
                        ['materialTypeId' => self::RAW_MAT, 'quantity' => 7],
                    ],
                ],
        );
        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::CANDIDATE_2_BP, 'productTypeId' => self::CANDIDATE_2, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::REACTION_CANDIDATE_FORMULA, 'productTypeId' => self::REACTION_CANDIDATE, 'outputPerRun' => 1, 'activityId' => 11],
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([]));
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1300.0,
            self::RAW_MAT => 6.0,
            self::CANDIDATE_1 => 100000.0,
            self::CANDIDATE_2 => 400000.0,
            self::REACTION_CANDIDATE => 70000.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 12.0,
            self::CANDIDATE_1 => 9.0,
            self::CANDIDATE_2 => 3.0,
            self::REACTION_CANDIDATE => 40.0,
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([]);
        $this->givenAJobInstallCostPerRunOf(0.0);

        $this->inventedProducts = $this->createMock(InventedProducts::class);
        $this->inventedProducts->method('among')->willReturn([self::CANDIDATE_2 => true]);
        $this->inventionCostCalculator = $this->createMock(InventionCostPerRun::class);
        $this->givenProductTypeIdsDeclaredInventedByTheInventedProducts($productTypeIdsDeclaredT2);

        return $this->pivotAdvisorOnSdeKnowing([], $this->structuresOfTheUser ?? new InMemoryUserProductionStructures())->analyze(
            self::SOURCE_PRODUCT,
            1,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );
    }

    private function givenManufacturingAndReactionCandidatesOfAManufacturingSource(): void
    {
        $sourceBlueprint = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $componentBlueprint = $this->createBlueprintProduct(99001, self::BUILDABLE_MAT_A, 1, 1);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => match (true) {
                1 !== $activityId => null,
                self::SOURCE_PRODUCT === $typeId => $sourceBlueprint,
                self::BUILDABLE_MAT_A === $typeId => $componentBlueprint,
                default => null,
            },
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturnCallback(
            static fn (array $blueprintTypeIds): array => [self::SOURCE_BLUEPRINT] === $blueprintTypeIds
                ? [self::SOURCE_BLUEPRINT => [
                    ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 7],
                    ['materialTypeId' => self::RAW_MAT, 'quantity' => 33],
                ]]
                : [
                    self::CANDIDATE_1_BP => [['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 33]],
                    self::REACTION_CANDIDATE_FORMULA => [['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 41]],
                ],
        );
        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => 1, 'activityId' => 1],
            ['blueprintTypeId' => self::REACTION_CANDIDATE_FORMULA, 'productTypeId' => self::REACTION_CANDIDATE, 'outputPerRun' => 1, 'activityId' => 11],
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([]));
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 50000.0,
            self::BUILDABLE_MAT_A => 1300.0,
            self::RAW_MAT => 6.0,
            self::CANDIDATE_1 => 100000.0,
            self::REACTION_CANDIDATE => 70000.0,
        ]));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 12.0,
            self::CANDIDATE_1 => 9.0,
            self::REACTION_CANDIDATE => 40.0,
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([]);
    }

    private function givenJobInstallCostsRecorded(): object
    {
        $recorder = new class {
            public array $requests = [];
            public array $requestsWithSolarSystem = [];
            public array $structureIdsByActivity = [];
        };
        $this->jobInstallCostEstimates->method('estimate')->willReturnCallback(
            function (array $materials, int $runs, int $solarSystemId, ActivityKind $activityKind, ?float $facilityTaxPercent, ?ProductionStructure $structure = null) use ($recorder): array {
                $activity = strtolower($activityKind->name);
                $recorder->structureIdsByActivity[] = [$activity, $structure?->id];
                $recorder->requests[] = [$activity, $facilityTaxPercent];
                $recorder->requestsWithSolarSystem[] = [$solarSystemId, $activity, $facilityTaxPercent];

                return ['cost' => 0.0, 'unknownReason' => null, 'missingAdjustedPriceTypeIds' => []];
            },
        );

        return $recorder;
    }

    private function sortedWithSolarSystem(object $installCostRequests): array
    {
        $requests = $installCostRequests->requestsWithSolarSystem;
        sort($requests);

        return $requests;
    }

    private function sorted(object $installCostRequests): array
    {
        $requests = $installCostRequests->requests;
        sort($requests);

        return $requests;
    }

    private function givenAJobInstallCostPerRunOf(float $jobInstallCostPerRun): void
    {
        $this->jobInstallCostEstimates->method('estimate')->willReturn(
            ['cost' => $jobInstallCostPerRun, 'unknownReason' => null, 'missingAdjustedPriceTypeIds' => []],
        );
    }

    #[Group('issue-123')]
    public function testEstimatedProfitCoversTheRequestedRunsOfACandidateProducingManyUnitsPerRun(): void
    {
        $result = $this->analyzeCandidateProducing(100, 10, 91379.0, self::COMPONENT_STOCK);

        $candidate = $this->candidateOf(self::CANDIDATE_1, $result);
        $this->assertSame(5.0, $candidate['profitPerUnit']);
        $this->assertSame(5000.0, $candidate['estimatedProfit']);
    }

    #[Group('issue-123')]
    public function testEstimatedProfitOfACandidateProducingOneUnitPerRunIsTheProfitPerUnitTimesTheRuns(): void
    {
        $result = $this->analyzeCandidateProducing(1, 10, 2.0, self::COMPONENT_STOCK);

        $candidate = $this->candidateOf(self::CANDIDATE_1, $result);
        $this->assertSame(5.0, $candidate['profitPerUnit']);
        $this->assertSame(50.0, $candidate['estimatedProfit']);
    }

    #[Group('issue-123')]
    public function testMissingComponentsAndCoverageOfACandidateCoverTheRequestedRuns(): void
    {
        $result = $this->analyzeCandidateProducing(100, 10, 91379.0, self::COMPONENT_STOCK);

        $candidate = $this->candidateOf(self::CANDIDATE_1, $result);
        $this->assertSame(
            [['typeId' => self::BUILDABLE_MAT_A, 'typeName' => null, 'quantity' => 60, 'cost' => 6000.0]],
            $candidate['missingComponents'],
        );
        $this->assertSame(6000.0, $candidate['additionalCost']);
        $this->assertSame(33.33, $candidate['coveragePercent']);
    }

    #[Group('issue-123')]
    public function testMissingComponentsAndCoverageOfACandidateForOneRunKeepTheMe10Quantity(): void
    {
        $result = $this->analyzeCandidateProducing(100, 1, 91379.0, self::COMPONENT_STOCK);

        $candidate = $this->candidateOf(self::CANDIDATE_1, $result);
        $this->assertSame([], $candidate['missingComponents']);
        $this->assertSame(0.0, $candidate['additionalCost']);
        $this->assertSame(100.0, $candidate['coveragePercent']);
    }

    #[Group('issue-123')]
    public function testEstimatedProfitOfACandidateWithAnUnknownProfitPerUnitStaysUnknownForTheRequestedRuns(): void
    {
        $result = $this->analyzeCandidateProducing(100, 10, 91379.0, self::COMPONENT_STOCK, withRawMaterialPrice: false);

        $candidate = $this->candidateOf(self::CANDIDATE_1, $result);
        $this->assertNull($candidate['profitPerUnit']);
        $this->assertNull($candidate['estimatedProfit']);
    }

    private const int COMPONENT_STOCK = 30;

    private function analyzeCandidateProducing(int $outputPerRun, int $runs, float $jobInstallCostPerRun, int $componentStock, bool $withRawMaterialPrice = true): array
    {
        $sourceBlueprint = $this->createBlueprintProduct(self::SOURCE_BLUEPRINT, self::SOURCE_PRODUCT, 1, 1);
        $componentBlueprint = $this->createBlueprintProduct(99001, self::BUILDABLE_MAT_A, 1, 1);
        $this->productRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $typeId, int $activityId): ?IndustryActivityProduct => match (true) {
                $activityId !== 1 => null,
                $typeId === self::SOURCE_PRODUCT => $sourceBlueprint,
                $typeId === self::BUILDABLE_MAT_A => $componentBlueprint,
                default => null,
            },
        );
        $this->materialRepository->method('findMaterialsForBlueprints')->willReturnCallback(
            static fn (array $blueprintTypeIds): array => $blueprintTypeIds === [self::SOURCE_BLUEPRINT]
                ? [self::SOURCE_BLUEPRINT => [
                    ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 7],
                    ['materialTypeId' => self::RAW_MAT, 'quantity' => 20],
                ]]
                : [self::CANDIDATE_1_BP => [
                    ['materialTypeId' => self::BUILDABLE_MAT_A, 'quantity' => 10],
                    ['materialTypeId' => self::RAW_MAT, 'quantity' => 3],
                ]],
        );
        $this->materialRepository->method('findProductsUsingMaterials')->willReturn([
            ['blueprintTypeId' => self::CANDIDATE_1_BP, 'productTypeId' => self::CANDIDATE_1, 'outputPerRun' => $outputPerRun, 'activityId' => 1],
        ]);
        $this->assetRepository->method('getQuantitiesByUserWithLocations')->willReturn(LocatedQuantities::ofTotals([self::BUILDABLE_MAT_A => $componentStock]));
        $this->jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(SellQuoteCallbacks::completeQuotesAt([
            self::SOURCE_PRODUCT => 900000.0,
            self::BUILDABLE_MAT_A => 100.0,
            self::CANDIDATE_1 => 1000.0,
        ] + ($withRawMaterialPrice ? [self::RAW_MAT => 7.0] : [])));
        $this->jitaMarketService->method('getCachedDailyVolumes')->willReturn([
            self::SOURCE_PRODUCT => 12.0,
            self::CANDIDATE_1 => 9.0,
        ]);
        $this->connection->method('fetchAllAssociative')->willReturn([]);
        $this->givenAJobInstallCostPerRunOf($jobInstallCostPerRun);

        return $this->service->analyze(
            self::SOURCE_PRODUCT,
            $runs,
            self::SOLAR_SYSTEM_ID,
            new SalesFees(self::BROKER_FEE, self::SALES_TAX),
            $this->user,
            self::SOLAR_SYSTEM_ID,
        );
    }

    private function candidateOf(int $typeId, array $result): array
    {
        foreach ($result['candidates'] as $candidate) {
            if ($candidate['typeId'] === $typeId) {
                return $candidate;
            }
        }

        $this->fail("Candidate {$typeId} is missing from the pivot analysis");
    }

    private function missingQuantitiesOf(array $candidate): array
    {
        return array_column($candidate['missingComponents'], 'quantity', 'typeId');
    }

    private function withoutPriceSources(array $row): array
    {
        return array_diff_key($row, ['priceSources' => true]);
    }
}
