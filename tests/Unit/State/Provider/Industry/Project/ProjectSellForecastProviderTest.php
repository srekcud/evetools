<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Industry\Project\ProjectSellForecastResource;
use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectSale;
use App\Entity\User;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Industry\Application\CourierHub;
use App\Industry\Application\SellTransportRoute;
use App\Service\Industry\Project\ProductPackagedVolumes;
use App\Service\Industry\Project\ProjectSellForecast;
use App\Service\Industry\Project\ProjectSellTransport;
use App\Service\Industry\Project\RemainingBomCost;
use App\Service\Industry\Project\SellStructure;
use App\Service\Industry\Project\UnsoldProductsOfProject;
use App\Service\Industry\SellMarkets\ImmediateSale;
use App\Service\Industry\SellMarkets\SellMarketComparison;
use App\Service\Industry\SellMarkets\SellMarketComparisonResult;
use App\Service\Industry\SellMarkets\SellMarketRow;
use App\Service\Memory\ReadScopeMemory;
use App\State\Provider\Industry\Project\ProjectSellForecastProvider;
use App\Tests\Unit\Service\Industry\Project\BuildsLaunchedJobNeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectSellForecastProvider::class)]
#[Group('issue-50')]
final class ProjectSellForecastProviderTest extends TestCase
{
    use GroupProjectAccessProfiles;
    use BuildsLaunchedJobNeeds;

    private const int HAMMERHEAD_TYPE_ID = 2185;
    private const int SABRE_TYPE_ID = 22456;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int SELL_STRUCTURE_ID = 1_040_000_000_001;
    private const string SELL_STRUCTURE_NAME = 'Ishtar Citadel';
    private const string JITA_NAME = 'Jita IV - Moon 4';
    private const string NOT_A_UUID = 'not-a-uuid';
    private const int HUB_SOLAR_SYSTEM_ID = 30000772;

    private Security&Stub $security;
    private SellMarketComparison&MockObject $comparison;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->comparison = $this->createMock(SellMarketComparison::class);
        $this->clock = new MockClock('2026-11-09 08:30:00');
    }

    public function testForecastWithoutConnectedUserIsUnauthorized(): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn(null);

        self::assertSame(self::UNAUTHORIZED, $this->readForecastOf($this->sabreBatch->getId()->toRfc4122()));
    }

    public function testForecastOfAnUnknownProjectIsNotFound(): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));

        self::assertSame(self::PROJECT_NOT_FOUND, $this->readForecastOf(Uuid::v4()->toRfc4122()));
    }

    public function testForecastOfAProjectIdentifiedByANonUuidIsNotFound(): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));

        self::assertSame(self::PROJECT_NOT_FOUND, $this->readForecastOf(self::NOT_A_UUID));
    }

    public function testForecastIsRefusedToAStrangerAndToAPendingMemberWithoutAnyMarketLookup(): void
    {
        $this->createSabreBatch();
        $this->stockSabreBatch();
        $this->comparison->expects(self::never())->method('compareAt');
        $this->security->method('getUser')->willReturnOnConsecutiveCalls(
            $this->userWithProfile(self::STRANGER),
            $this->userWithProfile(self::PENDING_MEMBER),
            $this->userWithProfile(self::OWNER_CORPORATION_NON_MEMBER),
        );

        self::assertSame(
            [self::NO_ACCESS, self::NO_ACCESS, self::NO_ACCESS],
            [
                $this->readForecastOf($this->sabreBatch->getId()->toRfc4122()),
                $this->readForecastOf($this->sabreBatch->getId()->toRfc4122()),
                $this->readForecastOf($this->sabreBatch->getId()->toRfc4122()),
            ],
        );
    }

    public function testOwnerAndAcceptedMemberReadTheSameForecast(): void
    {
        $this->createSabreBatch();
        $this->stockSabreBatch();
        $this->comparisonPricesTheSabreBatch();
        $this->security->method('getUser')->willReturnOnConsecutiveCalls($this->sabreBatchOwner, $this->userWithProfile(self::ACCEPTED_MEMBER));

        $forOwner = $this->provider()->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);
        $forMember = $this->provider()->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertEquals($forOwner, $forMember);
    }

    public function testForecastIsMappedWithSellStructureProductsSortedByNameAndTotals(): void
    {
        $this->createSabreBatch();
        $this->stockSabreBatch();
        $this->security->method('getUser')->willReturn($this->sabreBatchOwner);
        $calls = [];
        $this->comparison->method('compareAt')->willReturnCallback(
            function (User $seller, ?SellStructure $structure, int $typeId, int $quantity, \DateTimeImmutable $today) use (&$calls): SellMarketComparisonResult {
                $calls[] = [$seller, $structure, $typeId, $quantity, $today];

                return $this->pricedSabreBatchComparison($typeId, $quantity);
            },
        );

        $forecast = $this->provider()->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertInstanceOf(ProjectSellForecastResource::class, $forecast);
        self::assertSame([
            'projectId' => $this->sabreBatch->getId()->toRfc4122(),
            'sellStructure' => ['id' => self::SELL_STRUCTURE_ID, 'name' => self::SELL_STRUCTURE_NAME],
            'products' => [
                [
                    'typeId' => self::HAMMERHEAD_TYPE_ID,
                    'typeName' => 'Hammerhead II',
                    'quantity' => 6,
                    'structure' => [
                        'name' => self::SELL_STRUCTURE_NAME,
                        'unitPrice' => 800_000.0,
                        'coveragePercent' => null,
                        'feeRate' => 0.04755,
                        'netUnitPrice' => 761_960.0,
                        'netRevenue' => 4_571_760.0,
                        'transportCost' => 0.0,
                        'daysToSell' => 250.0,
                    ],
                    'jita' => [
                        'name' => self::JITA_NAME,
                        'unitPrice' => 752_500.0,
                        'coveragePercent' => 60.0,
                        'feeRate' => 0.04755,
                        'netUnitPrice' => 716_000.0,
                        'netRevenue' => 4_296_000.0,
                        'transportCost' => 48_000.0,
                        'daysToSell' => 12.5,
                    ],
                ],
                [
                    'typeId' => self::SABRE_TYPE_ID,
                    'typeName' => 'Sabre',
                    'quantity' => 3,
                    'structure' => [
                        'name' => self::SELL_STRUCTURE_NAME,
                        'unitPrice' => null,
                        'coveragePercent' => null,
                        'feeRate' => 0.04755,
                        'netUnitPrice' => null,
                        'netRevenue' => null,
                        'transportCost' => 0.0,
                        'daysToSell' => null,
                    ],
                    'jita' => [
                        'name' => self::JITA_NAME,
                        'unitPrice' => 1_250_000.0,
                        'coveragePercent' => null,
                        'feeRate' => 0.04755,
                        'netUnitPrice' => 1_190_550.0,
                        'netRevenue' => 3_571_650.0,
                        'transportCost' => 24_000.0,
                        'daysToSell' => 30.0,
                    ],
                ],
            ],
            'totals' => [
                'structureNetRevenue' => null,
                'jitaNetRevenue' => 7_867_650.0,
                'structureUnknownProductCount' => 1,
                'jitaUnknownProductCount' => 0,
                'remainingCost' => 3_300.0,
                'remainingCostUnknownLineCount' => 0,
                'structureProfit' => null,
                'jitaProfit' => 7_792_350.0,
                'undeclaredConsumptionValue' => 0.0,
                'undeclaredConsumption' => [],
                'structureTransportCost' => 0.0,
                'jitaTransportCost' => 72_000.0,
                'structureTransportUnknownProductCount' => 0,
                'jitaTransportUnknownProductCount' => 0,
            ],
        ], get_object_vars($forecast));
        self::assertSame($this->sabreBatchOwner, $calls[0][0]);
        self::assertEquals(new SellStructure(self::SELL_STRUCTURE_ID, self::SELL_STRUCTURE_NAME), $calls[0][1]);
        self::assertEquals($this->clock->now(), $calls[0][4]);
    }

    public function testProjectWithoutSellStructureIsMappedOnJitaOnly(): void
    {
        $this->createSabreBatch();
        $this->stockSabreBatch(withSellStructure: false);
        $this->security->method('getUser')->willReturn($this->sabreBatchOwner);
        $this->comparison->method('compareAt')->willReturnCallback(
            fn (User $seller, ?SellStructure $structure, int $typeId, int $quantity): SellMarketComparisonResult => $this->pricedSabreBatchComparison($typeId, $quantity, withStructure: null !== $structure),
        );

        $forecast = $this->provider()->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertArrayHasKey('sellStructure', get_object_vars($forecast));
        self::assertNull($forecast->sellStructure);
        self::assertSame([null, null], array_map(static fn (array $product): ?array => $product['structure'], $forecast->products));
        self::assertSame(
            ['structureNetRevenue' => null, 'jitaNetRevenue' => 7_867_650.0],
            ['structureNetRevenue' => $forecast->totals['structureNetRevenue'], 'jitaNetRevenue' => $forecast->totals['jitaNetRevenue']],
        );
        self::assertSame(1_250_000.0, $forecast->products[1]['jita']['unitPrice']);
        self::assertSame(3_300.0, $forecast->totals['remainingCost']);
        self::assertNull($forecast->totals['structureProfit']);
        self::assertSame(7_792_350.0, $forecast->totals['jitaProfit']);
        self::assertNull($forecast->totals['structureTransportCost']);
        self::assertSame(72_000.0, $forecast->totals['jitaTransportCost']);
    }

    public function testProjectWithNothingLeftToSellIsMappedWithoutProductAndWithUnknownTotals(): void
    {
        $this->createSabreBatch();
        $this->stockSabreBatch();
        $this->sabreBatch->recordSale($this->sale(self::HAMMERHEAD_TYPE_ID, 6));
        $this->sabreBatch->recordSale($this->sale(self::SABRE_TYPE_ID, 3));
        $this->security->method('getUser')->willReturn($this->sabreBatchOwner);
        $this->comparison->expects(self::never())->method('compareAt');

        $forecast = $this->provider()->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame([], $forecast->products);
        self::assertSame(
            [
                'structureNetRevenue' => null,
                'jitaNetRevenue' => null,
                'structureUnknownProductCount' => 0,
                'jitaUnknownProductCount' => 0,
                'remainingCost' => 3_300.0,
                'remainingCostUnknownLineCount' => 0,
                'structureProfit' => null,
                'jitaProfit' => null,
                'undeclaredConsumptionValue' => 0.0,
                'undeclaredConsumption' => [],
                'structureTransportCost' => null,
                'jitaTransportCost' => null,
                'structureTransportUnknownProductCount' => 0,
                'jitaTransportUnknownProductCount' => 0,
            ],
            $forecast->totals,
        );
        self::assertSame(['id' => self::SELL_STRUCTURE_ID, 'name' => self::SELL_STRUCTURE_NAME], $forecast->sellStructure);
    }

    private function readForecastOf(string $projectId): string
    {
        return $this->outcomeOf(fn () => $this->provider()->provide(new Get(), ['projectId' => $projectId]));
    }

    #[Group('issue-2161')]
    public function testUndeclaredConsumptionOfDeliveredJobsIsMappedLineByLine(): void
    {
        $this->createSabreBatch();
        $this->sabreBatchOwner->method('getId')->willReturn(Uuid::fromString('01970000-0000-7000-8000-000000000001'));
        $this->security->method('getUser')->willReturn($this->sabreBatchOwner);
        $pyerite = $this->materialLine(self::PYERITE_TYPE_ID, 40, 0, 1.0)->setTypeName('Pyerite')->setEstimatedPrice(null);
        $sabre = $this->finalJobLine(self::SABRE_TYPE_ID, 'Sabre', 3)->setActivityType('manufacturing')->setMeLevel(10)->setTeLevel(20)
            ->addJobMatch((new IndustryProjectJobMatch())->setStatus(CachedIndustryJob::STATUS_DELIVERED)->setRuns(3));
        (new \ReflectionProperty(IndustryProjectBomLine::class, 'id'))->setValue($sabre, Uuid::fromString('01970000-0000-7000-8000-000000002161'));
        $this->sabreBatch->addBomLine($sabre);
        $this->sabreBatch->addBomLine($this->materialLine(self::TRITANIUM_TYPE_ID, 1_000, 400, 5.5));
        $this->sabreBatch->addBomLine($pyerite);
        $this->sabreBatch->recordSale($this->sale(self::SABRE_TYPE_ID, 3));
        $service = $this->createStub(IndustryProjectService::class);
        $service->method('planOf')->willReturn(new PlannedProduction(new Plan([
            new Job(self::SABRE_TYPE_ID, ActivityKind::Manufacturing, new Runs(3), new MaterialEfficiency(10), new TimeEfficiency(20), [self::TRITANIUM_TYPE_ID => new Quantity(600), self::PYERITE_TYPE_ID => new Quantity(40)]),
        ], [], []), []));

        $forecast = $this->provider(new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory(), $this->launchedJobNeeds()))->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(0.0, $forecast->totals['remainingCost']);
        self::assertNull($forecast->totals['undeclaredConsumptionValue']);
        self::assertSame(
            [
                ['typeId' => self::TRITANIUM_TYPE_ID, 'typeName' => 'Tritanium', 'quantity' => 600, 'value' => 3_300.0],
                ['typeId' => self::PYERITE_TYPE_ID, 'typeName' => 'Pyerite', 'quantity' => 40, 'value' => null],
            ],
            $forecast->totals['undeclaredConsumption'],
        );
    }

    private function unknownPlanNeedsLoader(): ProjectJobMaterialNeedsLoader
    {
        $service = $this->createStub(IndustryProjectService::class);
        $service->method('planOf')->willThrowException(new \RuntimeException('plan unknown'));

        return new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory(), $this->launchedJobNeeds());
    }

    private function provider(?ProjectJobMaterialNeedsLoader $needsLoader = null): ProjectSellForecastProvider
    {
        return new ProjectSellForecastProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            new ProjectSellForecast($this->comparison, new UnsoldProductsOfProject(), new RemainingBomCost(), $needsLoader ?? $this->unknownPlanNeedsLoader(), $this->sellTransportAtJita(), $this->packagedVolumesOfTen()),
            $this->clock);
    }

    private function sellTransportAtJita(): ProjectSellTransport
    {
        $transport = $this->createStub(ProjectSellTransport::class);
        $transport->method('routeOf')->willReturn(new SellTransportRoute(new CourierHub(self::HUB_SOLAR_SYSTEM_ID, 800.0, 0.0), self::HUB_SOLAR_SYSTEM_ID, self::HUB_SOLAR_SYSTEM_ID));

        return $transport;
    }

    private function packagedVolumesOfTen(): ProductPackagedVolumes
    {
        $volumes = $this->createStub(ProductPackagedVolumes::class);
        $volumes->method('volumeOf')->willReturn(10.0);

        return $volumes;
    }

    private function comparisonPricesTheSabreBatch(): void
    {
        $this->comparison->method('compareAt')->willReturnCallback(
            fn (User $seller, ?SellStructure $structure, int $typeId, int $quantity): SellMarketComparisonResult => $this->pricedSabreBatchComparison($typeId, $quantity),
        );
    }

    private function pricedSabreBatchComparison(int $typeId, int $quantity, bool $withStructure = true): SellMarketComparisonResult
    {
        $rows = match ($typeId) {
            self::HAMMERHEAD_TYPE_ID => [
                new SellMarketRow('jita', self::JITA_NAME, 752_500.0, 0.6, 8.0, 'region_history', 0.04755, 716_000.0, 12.5),
                new SellMarketRow('capital', self::SELL_STRUCTURE_NAME, 800_000.0, null, 0.024, 'structure_estimate', 0.04755, 761_960.0, 250.0),
            ],
            self::SABRE_TYPE_ID => [
                new SellMarketRow('jita', self::JITA_NAME, 1_250_000.0, null, 1.0, 'region_history', 0.04755, 1_190_550.0, 30.0),
                new SellMarketRow('capital', self::SELL_STRUCTURE_NAME, null, null, null, 'structure_estimate', 0.04755, null, null),
            ],
        };

        return new SellMarketComparisonResult($typeId, $quantity, $withStructure ? $rows : [$rows[0]], new ImmediateSale(null, null, null));
    }

    private function stockSabreBatch(bool $withSellStructure = true): void
    {
        if ($withSellStructure) {
            $this->sabreBatch->changeSaleSettings($this->sabreBatch->getSaleSettings()->sellingAt(self::SELL_STRUCTURE_ID, self::SELL_STRUCTURE_NAME));
        }
        $this->sabreBatch->addBomLine($this->finalJobLine(self::SABRE_TYPE_ID, 'Sabre', 3));
        $this->sabreBatch->addBomLine($this->finalJobLine(self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 10));
        $this->sabreBatch->addBomLine($this->materialLine(self::TRITANIUM_TYPE_ID, 1_000, 400, 5.5));
        $this->sabreBatch->recordSale($this->sale(self::HAMMERHEAD_TYPE_ID, 4));
    }

    private function materialLine(int $typeId, int $requiredQuantity, int $fulfilledQuantity, float $estimatedPrice): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName('Tritanium')
            ->setRequiredQuantity($requiredQuantity)
            ->setFulfilledQuantity($fulfilledQuantity)
            ->setEstimatedPrice($estimatedPrice)
            ->setIsJob(false);
    }

    private function finalJobLine(int $typeId, string $typeName, int $requiredQuantity): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setRequiredQuantity($requiredQuantity)
            ->setIsJob(true)
            ->setJobGroup('final')
            ->setRuns($requiredQuantity);
    }

    private function sale(int $typeId, int $quantity): IndustryProjectSale
    {
        return (new IndustryProjectSale())
            ->setTypeId($typeId)
            ->setTypeName('Sold type')
            ->setQuantity($quantity)
            ->setUnitPrice(1_000.0)
            ->setTotalPrice($quantity * 1_000.0)
            ->setSoldAt(new \DateTimeImmutable('2026-11-01 10:00:00'));
    }
}
