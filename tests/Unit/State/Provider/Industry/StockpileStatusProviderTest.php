<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry;

use ApiPlatform\Metadata\Get;
use App\Entity\Character;
use App\Entity\IndustryStockpileImport;
use App\Entity\IndustryStockpileTarget;
use App\Entity\User;
use App\Industry\Application\ProductionPlanning;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\IndustryStockpileImportRepository;
use App\Repository\IndustryStockpileTargetRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use App\Service\Industry\Stock\IncomingStockReader;
use App\Service\Industry\StockpileService;
use App\Service\Industry\StockpileStartingStockReducer;
use App\Service\JitaMarketService;
use App\State\Provider\Industry\StockpileStatusProvider;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use App\Tests\Unit\Service\Industry\Double\SellQuoteCallbacks;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use App\Tests\Unit\Service\Industry\ProducerOfStub;

#[CoversClass(StockpileStatusProvider::class)]
#[AllowMockObjectsWithoutExpectations]
final class StockpileStatusProviderTest extends TestCase
{
    use StubsPersonalStockReader;

    private const int TRITANIUM_TARGET = 1000;
    private const int PYERITE_TARGET = 600;
    private const int STALE_AFTER_HOURS = 48;
    private const int STALE_HOURS = 49;
    private const int FRESH_HOURS = 47;

    private Security $security;
    private StockpileStatusProvider $provider;
    private RequestStack $requestStack;
    private array $targets = [];
    private array $imports = [];
    private array $jitaPrices = [34 => 4.0, 35 => 9.5];
    private ?\Closure $sellQuotes = null;

    protected function setUp(): void
    {
        $this->targets = [(new IndustryStockpileTarget())
            ->setTypeId(34)
            ->setTypeName('Tritanium')
            ->setTargetQuantity(self::TRITANIUM_TARGET)
            ->setStage('raw_material')
            ->setSourceProductTypeId(4051)];
        $targetRepository = $this->createMock(IndustryStockpileTargetRepository::class);
        $targetRepository->method('findByUser')->willReturnCallback(fn (): array => $this->targets);
        $assetRepository = $this->createMock(CachedAssetRepository::class);
        $assetRepository->method('getQuantitiesByUserWithLocations')->willReturn([
            34 => ['total' => 400, 'locations' => []],
            35 => ['total' => 150, 'locations' => []],
        ]);
        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->method('getWeightedSellQuotesWithFallback')->willReturnCallback(
            fn (array $requests): array => ($this->sellQuotes ?? SellQuoteCallbacks::completeQuotesAt($this->jitaPrices))($requests),
        );
        $productionPlanning = new ProductionPlanning(new InMemoryBlueprintCatalog(), InMemorySystemCostIndices::none(), new InMemoryRigCategories());
        $userStructures = new InMemoryUserProductionStructures();
        $productRepository = $this->createStub(IndustryActivityProductRepository::class);
        ProducerOfStub::from($productRepository);
        $importRepository = $this->createMock(IndustryStockpileImportRepository::class);
        $importRepository->method('findByUserInCreationOrder')->willReturnCallback(fn (): array => $this->imports);

        $this->security = $this->createStub(Security::class);
        $this->requestStack = new RequestStack();
        $incomingStockReader = new IncomingStockReader(
            $this->createStub(CachedIndustryJobRepository::class),
            $this->createStub(CachedCharacterOrderRepository::class),
            $productRepository,
            $this->createStub(ProjectSellOrdersReader::class),
        );
        $this->provider = new StockpileStatusProvider(new AuthenticatedUser($this->security), new StockpileService(
            $targetRepository,
            $this->personalStockReaderOn($assetRepository),
            $jitaMarketService,
            $productionPlanning,
            $userStructures,
            $productRepository,
            $this->createMock(EntityManagerInterface::class),
            $importRepository,
            new StockpileStartingStockReducer($productionPlanning, $userStructures, $productRepository, new NullLogger(), $this->createStub(IndustryBlacklistService::class)),
            $this->createStub(IndustryBlacklistService::class),
        ), $incomingStockReader, $this->requestStack);
    }

    public function testExposesTheStockpileStatusOfTheConnectedPilot(): void
    {
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        $tritanium = [
            'id' => (string) $this->targets[0]->getId(),
            'typeId' => 34,
            'typeName' => 'Tritanium',
            'targetQuantity' => 1000,
            'remainingTargetQuantity' => 1000,
            'stock' => 400,
            'percent' => 40.0,
            'status' => 'critical',
            'unitPrice' => 4.0,
            'stockValue' => 1600.0,
            'deficit' => 600,
            'deficitCost' => 2400.0,
            'stage' => 'raw_material',
            'sourceProductTypeId' => 4051,
            'inProduction' => 0,
            'onSale' => 0,
            'locations' => [],
            'suggestedProjectRuns' => null,
        ];
        self::assertSame(1, $resource->targetCount);
        self::assertSame(
            [
                'raw_material' => ['items' => [$tritanium], 'totalValue' => 1600.0, 'healthPercent' => 0.0],
                'intermediate' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
                'component' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
                'final_product' => ['items' => [], 'totalValue' => 0.0, 'healthPercent' => 100.0],
            ],
            array_map(static fn (array $stage): array => ['items' => self::withoutPriceSources($stage['items'])] + $stage, $resource->stages),
        );
        self::assertSame(
            [
                'pipelineHealth' => 0.0,
                'totalInvested' => 1600.0,
                'bottleneck' => ['typeId' => 34, 'typeName' => 'Tritanium', 'percent' => 40.0, 'blocksProducts' => 0],
                'estOutput' => ['ready' => 0, 'total' => 0, 'readyNames' => []],
            ],
            $resource->kpis,
        );
        self::assertSame([$tritanium], self::withoutPriceSources($resource->shoppingList));
        $fullSource = ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null];
        self::assertSame(['stock' => $fullSource, 'deficit' => $fullSource], $resource->shoppingList[0]['priceSources']);
        self::assertSame([4051], $resource->importsWithoutPlan);
        self::assertSame([], $resource->failedProducts);
        self::assertSame([], $resource->missingPriceTypeIds);
    }

    #[Group('issue-8')]
    public function testExposesTheTypesWithoutJitaPriceAndTheUnknownAmountsOfTheConnectedPilot(): void
    {
        $this->targets[] = (new IndustryStockpileTarget())
            ->setTypeId(35)
            ->setTypeName('Pyerite')
            ->setTargetQuantity(self::PYERITE_TARGET)
            ->setStage('raw_material');
        $this->jitaPrices = [34 => 4.0];
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertSame([35], $resource->missingPriceTypeIds);
        self::assertSame(
            [34 => 1600.0, 35 => null],
            array_column($resource->stages['raw_material']['items'], 'stockValue', 'typeId'),
        );
        self::assertNull($resource->stages['raw_material']['totalValue']);
        self::assertNull($resource->kpis['totalInvested']);
    }

    #[Group('issue-538')]
    public function testExposesTheCompleteWeightedPriceSourceOfTheStockValueAndTheDeficitCost(): void
    {
        $this->security->method('getUser')->willReturn($this->createMock(User::class));
        $completeJitaSell = ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null];

        $resource = $this->provider->provide(new Get());

        self::assertSame(['stockValue' => $completeJitaSell, 'deficitCost' => $completeJitaSell], $resource->priceSources);
    }

    #[Group('issue-538')]
    public function testExposesThePartialCoverageOfTheDeficitCostAndNoCoverageForTheCompleteStockValue(): void
    {
        $this->sellQuotes = SellQuoteCallbacks::weighedFrom([34 => [[4.0, 400], [5.0, 50]]]);
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertSame(
            [
                'stockValue' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => null],
                'deficitCost' => ['market' => 'jita', 'side' => 'sell', 'method' => 'weighted', 'coveragePercent' => 75.0],
            ],
            $resource->priceSources,
        );
    }

    #[Group('issue-538')]
    public function testExposesNoPriceSourceForAPilotWithoutTarget(): void
    {
        $this->targets = [];
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertSame(['stockValue' => null, 'deficitCost' => null], $resource->priceSources);
    }

    #[Group('issue-2216')]
    public function testCountsNoIncomingSourceWithoutTheQueryParameters(): void
    {
        $this->security->method('getUser')->willReturn($this->createMock(User::class));
        $this->requestStack->push(new Request());

        $resource = $this->provider->provide(new Get());

        self::assertSame(
            ['runningJobs' => false, 'sellOrders' => false, 'charactersToReconnect' => [], 'jobsWithUnknownOutput' => 0],
            $resource->incomingSources,
        );
    }

    #[Group('issue-2216')]
    public function testReportsTheIncomingSourcesAskedByTheQueryParameters(): void
    {
        $this->security->method('getUser')->willReturn($this->createMock(User::class));
        $this->requestStack->push(new Request(['runningJobs' => '1', 'sellOrders' => '1']));

        $resource = $this->provider->provide(new Get());

        self::assertSame(
            ['runningJobs' => true, 'sellOrders' => true, 'charactersToReconnect' => [], 'jobsWithUnknownOutput' => 0],
            $resource->incomingSources,
        );
    }

    public function testExposesTheRemainingTargetEqualToTheTargetQuantityAndNoImportWarningWithoutReduction(): void
    {
        $this->targets = [(new IndustryStockpileTarget())
            ->setTypeId(35)
            ->setTypeName('Pyerite')
            ->setTargetQuantity(self::PYERITE_TARGET)
            ->setStage('raw_material')];
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertSame(
            [35 => 600],
            array_column($resource->stages['raw_material']['items'], 'remainingTargetQuantity', 'typeId'),
        );
        self::assertSame([35 => 600], array_column($resource->shoppingList, 'remainingTargetQuantity', 'typeId'));
        self::assertSame([], $resource->importsWithoutPlan);
        self::assertSame([], $resource->failedProducts);
    }

    #[Group('issue-258')]
    public function testExposesTheReasonCodeOfAnImportedProductWithoutBlueprintNorReaction(): void
    {
        $pilot = $this->createMock(User::class);
        $this->imports = [new IndustryStockpileImport($pilot, 4051, 3, 10)];
        $this->security->method('getUser')->willReturn($pilot);

        $resource = $this->provider->provide(new Get());

        self::assertSame([], $resource->importsWithoutPlan);
        self::assertSame([['typeId' => 4051, 'reason' => 'no_blueprint']], $resource->failedProducts);
    }

    #[Group('issue-2006')]
    public function testExposesTheNeverSyncedAssetsReadStateOfAPilotWhoseAssetsWereNeverRead(): void
    {
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertSame('never_synced', $resource->assetsReadState);
    }

    #[Group('issue-2006')]
    public function testExposesTheStaleAssetsReadStateWhenTheLastSyncIsOlderThanTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('stale', $resource->assetsReadState);
    }

    #[Group('issue-2006')]
    public function testExposesTheOkAssetsReadStateWhenTheLastSyncIsWithinTheThreshold(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::FRESH_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame('ok', $resource->assetsReadState);
    }

    #[Group('issue-2006')]
    public function testExposesTheStaleThresholdInHoursNextToTheReadState(): void
    {
        $this->security->method('getUser')->willReturn(self::pilotSyncedHoursAgo(self::STALE_HOURS));

        $resource = $this->provider->provide(new Get());

        self::assertSame(self::STALE_AFTER_HOURS, $resource->assetsStaleAfterHours);
    }

    #[Group('issue-2006')]
    public function testExposesNoAssetsReadStateForAPilotWithoutTargetBecauseNoStockFigureIsComputed(): void
    {
        $this->targets = [];
        $this->security->method('getUser')->willReturn($this->createMock(User::class));

        $resource = $this->provider->provide(new Get());

        self::assertNull($resource->assetsReadState);
    }

    public function testRejectsAnAnonymousRequest(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $this->expectException(UnauthorizedHttpException::class);

        $this->provider->provide(new Get());
    }

    private static function pilotSyncedHoursAgo(int $hours): User
    {
        $pilot = new User();
        $pilot->addCharacter(
            (new Character())
                ->setEveCharacterId(2_132_400_001)
                ->setName('Perso A')
                ->setLastSyncAt(new \DateTimeImmutable('-'.$hours.' hours')),
        );

        return $pilot;
    }

    private static function withoutPriceSources(array $items): array
    {
        return array_map(static fn (array $item): array => array_diff_key($item, ['priceSources' => true]), $items);
    }
}
