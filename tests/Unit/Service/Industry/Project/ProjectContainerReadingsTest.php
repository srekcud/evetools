<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\CachedAsset;
use App\Entity\CorpAssetVisibility;
use App\Entity\IndustryProject;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\Industry\Project\ProjectContainerContent;
use App\Service\Industry\Project\ProjectContainerReading;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStations;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationQuantityCalculator;
use App\Service\Industry\Project\Haul\HaulLegs;
use App\Service\Industry\Project\Haul\HaulLegsBuilder;
use App\Service\Industry\Project\Haul\HaulPlace;
use App\Service\Industry\Project\Haul\HaulReadings;
use App\Enum\StructureAccessStatus;
use App\Service\Industry\Project\StartedJobConsumption;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Service\ESI\BuildsCorporationDirectorAccess;
use App\Entity\Character;
use App\Entity\CharacterStructureAccess as CharacterStructureAccessRow;
use App\Entity\Sde\MapSolarSystem;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryProjectStationTransferRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\Courier\PurchaseOriginResolver;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectStationQuantities;
use App\Service\Industry\Project\Haul\ProjectHaulLegs;
use App\Service\Industry\Project\PurchasesToDeliverBuilder;
use App\Service\Industry\Project\StructureAccess\CharacterStructureAccess;
use App\Service\Industry\Project\StructureAccess\CharacterStructureProofs;
use App\Service\Industry\Project\Transfer\ProjectStationTransfers;
use App\Service\Industry\Project\Transfer\TransferLegStateCalculator;
use App\Industry\Application\ItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use Symfony\Component\Uid\Uuid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectContainerReadings::class)]
#[Group('issue-1293')]
#[Group('issue-1334')]
#[Group('issue-1713')]
final class ProjectContainerReadingsTest extends TestCase
{
    use BuildsChainBomLines;
    use BuildsCorporationDirectorAccess;
    use BuildsProjectContainerStations;
    use StubsPersonalStockReader;

    private const int CORPORATION_ID = 98_129_300;
    private const int STATION_A = 100;
    private const int STATION_B = 200;
    private const int STATION_C = 300;
    private const int ISHTAR_TYPE_ID = 12_005;
    private const int COMPONENT_TYPE_ID = 1_713_001;
    private const int STATION_D = 400;
    private const int REACTION_PRODUCT = 16_670;
    private const string STOCK_P = 'Stock P';
    private const string MAG_A = 'Mag A';
    private const int VIEWER_CHARACTER_ID = 2_171_300_001;
    private const int STATION_CONTAINER = 17_366;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int ZYDRINE = 39;
    private const string ISHTAR_A = 'Ishtar A';
    private const string ISHTAR_B = 'Ishtar B';
    private const int STALE_HOURS = 49;

    private array $cachedAssets = [];
    private int $nextItemId = 1_129_300_001_000;
    private array $visibleDivisions = [2];
    private ?\DateTimeImmutable $assetsSyncedAt;
    private bool $directorConnected = true;
    private bool $ownerHasCorporation = true;
    private int $officeAtStationA;
    private int $officeAtStationB;
    private int $itemIdLookups = 0;
    private ProjectContainerReadings $readings;
    private CachedAssetRepository $assetRepository;
    private ProjectContainerService $containerService;
    private VisibleCorporationAssetsFinder $visibleAssetsFinder;
    private IndustryStructureConfig $planStructureA;
    private IndustryStructureConfig $planStructureC;

    protected function setUp(): void
    {
        $this->assetsSyncedAt = new \DateTimeImmutable('-1 hour');

        $cachedAssetRepository = $this->createStub(CachedAssetRepository::class);
        $this->assetRepository = $cachedAssetRepository;
        $cachedAssetRepository->method('hasCorporationAssets')->willReturnCallback(fn (): bool => $this->cachedAssets !== []);
        $cachedAssetRepository->method('lastCachedAtOfCorporationAssets')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->assetsSyncedAt);
        $cachedAssetRepository->method('findByCorporationAndDivisions')->willReturnCallback(
            fn (int $corporationId, array $divisionNumbers): array => array_values(array_filter(
                $this->cachedAssets,
                static fn (CachedAsset $asset): bool => \in_array(
                    $asset->getLocationFlag(),
                    array_map(static fn (int $divisionNumber): string => 'CorpSAG'.$divisionNumber, $divisionNumbers),
                    true,
                ),
            )),
        );
        $cachedAssetRepository->method('findContentsOfContainers')->willReturnCallback(
            fn (int $corporationId, array $containerItemIds): array => $this->contentsOf($containerItemIds),
        );
        $cachedAssetRepository->method('findCorporationByItemIds')->willReturnCallback(
            function (int $corporationId, array $itemIds): array {
                ++$this->itemIdLookups;
                $found = [];
                foreach ($this->cachedAssets as $asset) {
                    if (\in_array($asset->getItemId(), $itemIds, true)) {
                        $found[$asset->getItemId()] = $asset;
                    }
                }

                return $found;
            },
        );

        $visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibilityRepository->method('findByCorporationId')->willReturnCallback(
            fn (): CorpAssetVisibility => (new CorpAssetVisibility())->setCorporationId(self::CORPORATION_ID)->setVisibleDivisions($this->visibleDivisions),
        );

        $consumptionReader = $this->createStub(StartedJobConsumptionReader::class);
        $consumptionReader->method('of')->willReturn(StartedJobConsumption::none());

        $this->officeAtStationA = $this->cacheOffice(self::STATION_A);
        $this->officeAtStationB = $this->cacheOffice(self::STATION_B);
        $this->planStructureA = $this->structure('Structure A', self::STATION_A, 30_000_001);
        $this->planStructureC = $this->structure('Structure C', self::STATION_C, 30_000_003);

        $visibleAssetsFinder = new VisibleCorporationAssetsFinder($cachedAssetRepository, $visibilityRepository, new ReadScopeMemory());
        $this->visibleAssetsFinder = $visibleAssetsFinder;
        $this->containerService = new ProjectContainerService(
                $visibleAssetsFinder,
                $this->createStub(IndustryProjectBomLineRepository::class),
                $cachedAssetRepository,
                $visibilityRepository,
                $this->corporationDirectorAccess(),
                $consumptionReader,
            );
        $this->readings = new ProjectContainerReadings(
            new ProjectContainerService(
                $visibleAssetsFinder,
                $this->createStub(IndustryProjectBomLineRepository::class),
                $cachedAssetRepository,
                $visibilityRepository,
                $this->corporationDirectorAccess(),
                $consumptionReader,
            ),
            $visibleAssetsFinder,
            $cachedAssetRepository,
            $this->stationsOf(
                [$this->planStructureA, $this->planStructureC],
                [$this->planStructureA->getId()->toRfc4122(), $this->planStructureC->getId()->toRfc4122()],
            ),
        );
    }

    public function testContainerAtItsStationIsKnownWithItsContentsByType(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $this->cacheItem(self::PYERITE, 10, $ishtarA, 'Pyerite');
        $project = $this->project();
        $container = $project->addContainerAt(self::ISHTAR_A, self::STATION_A);

        $readings = $this->readings->of($project);

        self::assertCount(1, $readings);
        self::assertSame(
            [$container->getId()->toRfc4122(), self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null],
            [$readings[0]->containerId, $readings[0]->containerName, $readings[0]->locationId, $readings[0]->status, $readings[0]->unknownReason],
        );
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50], [self::PYERITE, 'Pyerite', 10]], $this->articlesOf($readings[0]));
        self::assertEquals($this->assetsSyncedAt, $readings[0]->assetsSyncedAt);
    }

    public function testEmptyContainerAtItsStationIsKnownWithNoArticle(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_KNOWN, null, []], [$reading->status, $reading->unknownReason, $reading->contents]);
    }

    public function testSubContainerContentsCountButTheSubContainerIsNotAnArticle(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $bulk = $this->cacheItem(self::STATION_CONTAINER, 1, $ishtarA, 'Station Container', 'Vrac');
        $this->cacheItem(self::ZYDRINE, 5, $bulk, 'Zydrine');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::ZYDRINE, 'Zydrine', 5]], $this->articlesOf($reading));
    }

    public function testContainerAtAnotherStationIsUnknownWithoutAnyContents(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationB);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station', null, self::STATION_A],
            [$reading->status, $reading->unknownReason, $reading->contents, $reading->locationId],
        );
    }

    public function testOnlyTheContentsOfTheAssetAtTheContainerStationAreRead(): void
    {
        $atStationA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $atStationA, 'Tritanium');
        $atStationB = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationB);
        $this->cacheItem(self::PYERITE, 700, $atStationB, 'Pyerite');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50]], $this->articlesOf($reading));
    }

    public function testSameNamedAssetsOfSeveralVisibleDivisionsAtTheStationAreAddedUp(): void
    {
        $this->visibleDivisions = [2, 3];
        $inDivisionTwo = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA, 'CorpSAG2');
        $this->cacheItem(self::TRITANIUM, 10, $inDivisionTwo, 'Tritanium');
        $inDivisionThree = $this->cacheContainer('  ISHTAR a ', $this->officeAtStationA, 'CorpSAG3');
        $this->cacheItem(self::TRITANIUM, 5, $inDivisionThree, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 15]], $this->articlesOf($reading));
    }

    public function testContainerWhoseOfficeIsNotCachedHasAnUnresolvedStation(): void
    {
        $this->cacheContainer(self::ISHTAR_A, 1_129_399_999_999);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOfficeStoredInAnItemLeavesTheStationUnresolved(): void
    {
        $wrapper = $this->cacheItem(self::STATION_CONTAINER, 1, $this->officeAtStationA, 'Station Container', 'Wrapper', 'CorpSAG4');
        $officeInsideAnItem = $this->cacheOffice($wrapper, 'item');
        $this->cacheContainer(self::ISHTAR_A, $officeInsideAnItem);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testContainerInAnOfficeOfACorporationStructureIsReadAtTheStructure(): void
    {
        $structure = $this->cacheStructure();
        $office = $this->cacheOffice($structure, 'item');
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $office);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, $structure));

        self::assertSame(
            [ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
            [$reading->status, $reading->unknownReason, $this->articlesOf($reading)],
        );
    }

    public function testContainerInAnOfficeOfACorporationStructureIsNotReadAtAnotherStation(): void
    {
        $structure = $this->cacheStructure();
        $office = $this->cacheOffice($structure, 'item');
        $this->cacheContainer(self::ISHTAR_A, $office);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station'], [$reading->status, $reading->unknownReason]);
    }

    public function testOfficeInAStructureAbsentFromTheCorporationAssetsLeavesTheStationUnresolved(): void
    {
        $office = $this->cacheOffice(1_129_399_999_998, 'item');
        $this->cacheContainer(self::ISHTAR_A, $office);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, 1_129_399_999_998));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testStructureParentsOfOfficesAreReadInOneLookup(): void
    {
        $structure = $this->cacheStructure();
        $this->cacheContainer(self::ISHTAR_A, $this->cacheOffice($structure, 'item'));
        $this->cacheContainer(self::ISHTAR_B, $this->cacheOffice($structure, 'item'));
        $project = $this->project();
        $project->addContainerAt(self::ISHTAR_A, $structure);
        $project->addContainerAt(self::ISHTAR_B, $structure);
        $this->itemIdLookups = 0;

        $this->readings->of($project);

        self::assertLessThanOrEqual(2, $this->itemIdLookups);
    }

    public function testCyclicStorageChainLeavesTheStationUnresolved(): void
    {
        $first = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $second = $this->cacheContainer('Loop', $first);
        $this->relocate($first, $second);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testResolvedAssetAtTheStationWinsOverASameNamedAssetWithAnUnresolvedStation(): void
    {
        $resolved = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $resolved, 'Tritanium');
        $unresolved = $this->cacheContainer(self::ISHTAR_A, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 700, $unresolved, 'Pyerite');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50]], $this->articlesOf($reading));
    }

    public function testArticleWithoutATypeNameKeepsANullTypeName(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::ZYDRINE, 8, $ishtarA, null);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([[self::ZYDRINE, null, 8]], $this->articlesOf($reading));
    }

    public function testContainerWithoutAnyVisibleAssetOfThatNameIsNotFound(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_not_found', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testContainerInADivisionTheOwnerCannotSeeIsReportedAsHidden(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA, 'CorpSAG5');
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testMissingContainerIsReportedStaleWhenTheCorporationAssetsAreOlderThan48Hours(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'corporation_assets_stale', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOwnerWithoutCorporationMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->ownerHasCorporation = false;

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'owner_without_corporation', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testCorporationWithoutConnectedDirectorMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->directorConnected = false;

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'no_director', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testCorporationAssetsNeverSynchronizedMakeTheReadingUnknown(): void
    {
        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A, withoutAssets: true));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'corporation_assets_not_synced', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOwnerSeeingNoDivisionMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->visibleDivisions = [];

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'no_visible_division', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testEachContainerOfTheProjectIsReadAtItsOwnStationInNameOrder(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $ishtarB = $this->cacheContainer(self::ISHTAR_B, $this->officeAtStationB);
        $this->cacheItem(self::PYERITE, 12, $ishtarB, 'Pyerite');
        $project = $this->project();
        $project->addContainerAt(self::ISHTAR_B, self::STATION_B);
        $project->addContainerAt(self::ISHTAR_A, self::STATION_A);

        $readings = $this->readings->of($project);

        self::assertSame(
            [
                [self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::ISHTAR_B, self::STATION_B, ProjectContainerReading::STATUS_KNOWN, [[self::PYERITE, 'Pyerite', 12]]],
            ],
            array_map(fn (ProjectContainerReading $reading): array => [$reading->containerName, $reading->locationId, $reading->status, $this->articlesOf($reading)], $readings),
        );
    }

    public function testContainerWithoutLocationIsReadByNameWhateverTheStation(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $bulk = $this->cacheContainer('Vrac', $this->officeAtStationA);
        $this->cacheItem(self::PYERITE, 3, $bulk, 'Pyerite');
        $project = $this->project();
        $project->addContainerAt(self::ISHTAR_A, self::STATION_A);
        $project->setContainerNames([self::ISHTAR_A, 'Vrac']);

        $readings = $this->readings->of($project);

        self::assertSame(
            [
                [self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, [[self::TRITANIUM, 'Tritanium', 50]]],
                ['Vrac', null, ProjectContainerReading::STATUS_KNOWN, [[self::PYERITE, 'Pyerite', 3]]],
            ],
            array_map(fn (ProjectContainerReading $reading): array => [$reading->containerName, $reading->locationId, $reading->status, $this->articlesOf($reading)], $readings),
        );
    }

    public function testProjectWithoutContainerHasNoReading(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);

        self::assertSame([], $this->readings->of($this->project()));
    }

    public function testUnlocatedContainerIsReadAtEachStationHoldingAssetsOfItsNameAndEmptyAtTheOtherPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
        self::assertSame([self::STOCK_P, self::STOCK_P, self::STOCK_P], array_map(static fn (ProjectContainerReading $reading): string => $reading->containerName, $readings));
    }

    public function testContainerReadingsEndpointKeepsOneReadingWithoutLocationForTheWholeStock(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $readings = $this->readings->of($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 80]]]], $this->summaryOf($readings));
    }

    public function testStockOfAnUnlocatedContainerAtThreeStationsGivesOneReadingPerStationAndTheEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $this->cacheStockP(self::STATION_D, [self::TRITANIUM => 10], $this->cacheOffice(self::STATION_D));

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
                [self::STATION_D, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 10]]],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testSameNamedAssetsOfTwoVisibleDivisionsAtOneStationAreAddedUpInTheStationReading(): void
    {
        $this->visibleDivisions = [2, 3];
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10], null, 'CorpSAG2');
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 5], null, 'CorpSAG3');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 15]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testAssetWhoseStationIsUnresolvedGivesAnUnknownReadingWithoutLocationAndNoEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $unresolved = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $unresolved, 'Pyerite');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [null, ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testUnlocatedContainerWithoutAnyAssetOfItsNameGivesNoReading(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);

        self::assertSame([], $this->readings->byStation($this->projectWithUnlocatedStockP()));
    }

    public function testUnlocatedContainerIsStillUnknownWithoutLocationWhenNoDirectorIsConnected(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->directorConnected = false;

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'no_director', null]], $this->summaryOf($readings));
    }

    public function testUnlocatedContainerInAHiddenDivisionStaysUnknownWithoutLocation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30], null, 'CorpSAG5');
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null]], $this->summaryOf($readings));
    }

    public function testLocatedContainerAtAStationAddsUpTheUnlocatedContainerShareOfThatStation(): void
    {
        $magA = $this->cacheContainer(self::MAG_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 20, $magA, 'Tritanium');
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithUnlocatedStockP();
        $project->addContainerAt(self::MAG_A, self::STATION_A);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testStationOfALocatedContainerThatIsAtAnotherStationKeepsItsReasonWhateverTheUnlocatedShare(): void
    {
        $this->cacheContainer(self::MAG_A, $this->officeAtStationB);
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10]);
        $project = $this->projectWithUnlocatedStockP();
        $project->addContainerAt(self::MAG_A, self::STATION_A);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station', null],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testProjectWithoutUnlocatedContainerIsReadByStationExactlyAsByContainer(): void
    {
        $magA = $this->cacheContainer(self::MAG_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 20, $magA, 'Tritanium');
        $project = $this->projectWithContainerAt(self::MAG_A, self::STATION_A);

        self::assertEquals($this->readings->of($project), $this->readings->byStation($project));
        self::assertSame([[self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 20]]]], $this->summaryOf($this->readings->byStation($project)));
    }

    public function testUnlocatedContainerNotFoundNextToOneFoundStillFillsTheEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $project = $this->projectWithUnlocatedStockP();
        $project->setContainerNames([self::STOCK_P, 'Absent']);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testStockArrivedAtTheStationIsReadAsTheWholeContentsOfThatStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 80]);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 80]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testStockAtAnotherStationOfTheUnlocatedContainerIsOutAndTheNeedOfTheJobStationIsToBring(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()));

        self::assertSame(
            [
                [self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null],
                [self::STATION_B, 0, 0, 0, 0, 50, 0, 0, null],
            ],
            $this->rowsOfType($entries, self::TRITANIUM),
        );
    }

    public function testStationWithAnUnresolvedAssetIsReportedUnreadableByTheQuantitiesOfTheStationsWithoutReading(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $unresolved = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $unresolved, 'Pyerite');

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()), true);

        self::assertSame([[self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null]], $this->rowsOfType($entries, self::TRITANIUM));
        self::assertSame([[self::STATION_C, 40, 0, 0, null, null, null, 0, 'container_location_unknown']], $this->rowsOfType($entries, self::ZYDRINE));
    }

    public function testStationWithoutAssetOfTheUnlocatedContainerReceivesItsWholeNeedFromTheStationHoldingTheStock(): void
    {
        $this->cacheStockP(self::STATION_A, [self::REACTION_PRODUCT => 40]);

        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()), false, true);

        self::assertSame(
            [
                [self::STATION_A, 0, 0, 0, 0, 40, 0, 0, null],
                [self::STATION_C, 40, 0, 0, 0, 0, 40, 0, null],
            ],
            $this->rowsOfType($entries, self::REACTION_PRODUCT),
        );
        self::assertSame([['100>300', [[self::REACTION_PRODUCT, 40, 'ready', 'project']]]], $this->legsSummaryOf($this->haulLegsOfQuantities($entries)));
    }

    public function testHaulLegsTakeTheStockOfAStationOutsideThePlanToTheStationThatNeedsIt(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $entries = $this->quantitiesOf($this->readings->byStation($this->projectWithUnlocatedStockP()));
        $legs = $this->haulLegsOfQuantities($entries);

        self::assertSame([['200>100', [[self::TRITANIUM, 50, 'ready', 'project']]]], $this->legsSummaryOf($legs));
        self::assertSame([], $legs->unreadable);
    }

    public function testStationQuantitiesReadTheUnlocatedContainerByStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithJobAtStationA();

        $entries = $this->wiredStationQuantities()->of($project);

        self::assertSame(
            [
                [self::STATION_A, 100, 0, 0, 30, 0, 70, 0, null],
                [self::STATION_B, 0, 0, 0, 0, 50, 0, 0, null],
            ],
            $this->rowsOfType($entries, self::TRITANIUM),
        );
    }

    public function testHaulLegsOfAProjectWithAnUnlocatedContainerTakeTheStockOfStationBToStationA(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithJobAtStationA();
        $viewer = new User();
        $character = (new Character())->setEveCharacterId(self::VIEWER_CHARACTER_ID);
        (new \ReflectionProperty(Character::class, 'id'))->setValue($character, Uuid::v7());
        $viewer->addCharacter($character);

        $legs = $this->wiredHaulLegs()->of($project, $viewer);

        self::assertSame(
            [['200>100', [[self::TRITANIUM, 50, 'ready', 'project']]]],
            $this->legsSummaryOf($legs),
        );
        self::assertSame([], $legs->unreadable);
    }

    private function haulLegsOfQuantities(array $entries): HaulLegs
    {
        $places = [
            self::STATION_A => new HaulPlace(self::STATION_A, 'Structure A', 30_000_001, 'Alpha'),
            self::STATION_B => new HaulPlace(self::STATION_B, 'Structure B', 30_000_002, 'Beta'),
            self::STATION_C => new HaulPlace(self::STATION_C, 'Structure C', 30_000_003, 'Gamma'),
        ];
        $access = [];
        foreach (array_keys($places) as $locationId) {
            $access[self::VIEWER_CHARACTER_ID][$locationId] = StructureAccessStatus::Granted;
        }

        return (new HaulLegsBuilder())->build(new HaulReadings(
            $entries,
            [],
            [],
            [],
            null,
            null,
            [],
            $places,
            $access,
            [self::VIEWER_CHARACTER_ID],
            [self::TRITANIUM => 0.01, self::REACTION_PRODUCT => 0.5],
            [self::STATION_A, self::STATION_C],
        ));
    }

    private function legsSummaryOf(HaulLegs $legs): array
    {
        return array_map(
            static fn ($leg): array => [$leg->key, array_map(static fn ($line): array => [$line->typeId, $line->quantity, $line->state->value, $line->source->value], $leg->lines)],
            $legs->legs,
        );
    }

    private function projectWithJobAtStationA(): IndustryProject
    {
        $project = $this->projectWithUnlocatedStockP();
        $job = $this->jobLine(self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 4)
            ->setPlannedStructureId($this->planStructureA->getId()->toRfc4122())
            ->setMeLevel(0)
            ->setTeLevel(0);
        $project->addBomItem($this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0));
        $project->addBomItem($job);

        return $project;
    }

    private function wiredStationQuantities(): ProjectStationQuantities
    {
        $planStructures = [$this->planStructureA, $this->planStructureC];
        $structureRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureRepository->method('findByUser')->willReturn($planStructures);
        $plannedIds = [$this->planStructureA->getId()->toRfc4122()];
        $containerStations = $this->stationsOf($planStructures, $plannedIds);

        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn(new PlannedProduction(new Plan([
            new Job(self::ISHTAR_TYPE_ID, ActivityKind::Manufacturing, new Runs(4), new MaterialEfficiency(0), new TimeEfficiency(0), [self::TRITANIUM => new Quantity(100)]),
        ], [], []), []));

        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([]);

        return new ProjectStationQuantities(
            new ProjectJobMaterialNeedsLoader($projectService, new ReadScopeMemory()),
            $this->readingsOver($containerStations),
            $containerStations,
            $structureRepository,
            new StationQuantityCalculator(),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), $this->createStub(ItemVolumes::class)),
        );
    }

    private function wiredHaulLegs(): ProjectHaulLegs
    {
        $planStructures = [$this->planStructureA, $this->planStructureC];
        $structureRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureRepository->method('findByUser')->willReturn($planStructures);
        $structureRepository->method('findByLocationId')->willReturn(null);
        $containerStations = $this->stationsOf($planStructures, [$this->planStructureA->getId()->toRfc4122()]);

        $transferRepository = $this->createStub(IndustryProjectStationTransferRepository::class);
        $transferRepository->method('findByProject')->willReturn([]);
        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn(new ProjectLineFulfillments(ContainerStockState::Known, []));
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturnCallback(
            static fn (int $solarSystemId): MapSolarSystem => (new MapSolarSystem())->setSolarSystemId($solarSystemId)->setSolarSystemName('System '.$solarSystemId),
        );
        $originResolver = new PurchaseOriginResolver($this->createStub(StaStationRepository::class), $this->createStub(CachedStructureRepository::class), $structureRepository);
        $structureAccess = $this->createStub(CharacterStructureAccess::class);
        $structureAccess->method('proofsOf')->willReturn(new CharacterStructureProofs([], []));
        $volumes = new InMemoryItemVolumes([self::TRITANIUM => 0.01]);

        return new ProjectHaulLegs(
            $this->wiredStationQuantities(),
            new PurchasesToDeliverBuilder($containerFulfillment, $originResolver, $solarSystemRepository),
            new ProjectStationTransfers($transferRepository, new TransferLegStateCalculator(), $volumes),
            $this->readingsOver($containerStations),
            $containerStations,
            $this->personalStockReaderOn($this->assetRepository),
            $this->assetRepository,
            $structureAccess,
            $volumes,
            $originResolver,
            $solarSystemRepository,
            $structureRepository,
            new HaulLegsBuilder(),
        );
    }

    private function readingsOver(ProjectContainerStations $containerStations): ProjectContainerReadings
    {
        return new ProjectContainerReadings($this->containerService, $this->visibleAssetsFinder, $this->assetRepository, $containerStations);
    }

    private function cacheStockP(int $stationLocationId, array $quantitiesByTypeId, ?int $officeItemId = null, string $locationFlag = 'CorpSAG2'): int
    {
        $office = $officeItemId ?? match ($stationLocationId) {
            self::STATION_A => $this->officeAtStationA,
            self::STATION_B => $this->officeAtStationB,
            default => $this->cacheOffice($stationLocationId),
        };
        $container = $this->cacheContainer(self::STOCK_P, $office, $locationFlag);
        foreach ($quantitiesByTypeId as $typeId => $quantity) {
            $this->cacheItem($typeId, $quantity, $container, [self::TRITANIUM => 'Tritanium', self::PYERITE => 'Pyerite', self::REACTION_PRODUCT => 'Reaction product'][$typeId]);
        }

        return $container;
    }

    private function projectWithUnlocatedStockP(): IndustryProject
    {
        $project = $this->project();
        $project->setContainerNames([self::STOCK_P]);

        return $project;
    }

    private function summaryOf(array $readings): array
    {
        return array_map(
            fn (ProjectContainerReading $reading): array => [$reading->locationId, $reading->status, $reading->unknownReason, null === $reading->contents ? null : $this->articlesOf($reading)],
            $readings,
        );
    }

    private function quantitiesOf(array $readings, bool $withZydrineAtStationC = false, bool $reactionProductAtStationC = false): array
    {
        $structureByStation = [
            $this->planStructureA->getId()->toRfc4122() => self::STATION_A,
            $this->planStructureC->getId()->toRfc4122() => self::STATION_C,
        ];
        $stationNames = [self::STATION_A => 'Structure A', self::STATION_C => 'Structure C'];
        $materialLine = $this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0);
        $jobAtA = $this->jobLine(self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 10)
            ->setPlannedStructureId($this->planStructureA->getId()->toRfc4122());
        $lines = [$materialLine, $jobAtA];
        $needs = [self::lineId($jobAtA) => [self::TRITANIUM => 100]];
        if ($withZydrineAtStationC) {
            $jobAtC = $this->jobLine(self::COMPONENT_TYPE_ID, 'Composant', 'component', self::ISHTAR_TYPE_ID, 8)
                ->setPlannedStructureId($this->planStructureC->getId()->toRfc4122());
            $lines[] = $this->materialLine(self::ZYDRINE, 'Zydrine', 40, 0);
            $lines[] = $jobAtC;
            $needs[self::lineId($jobAtC)] = [self::ZYDRINE => 40];
        }
        if ($reactionProductAtStationC) {
            $jobAtC = $this->jobLine(self::COMPONENT_TYPE_ID, 'Composant', 'component', self::ISHTAR_TYPE_ID, 8)
                ->setPlannedStructureId($this->planStructureC->getId()->toRfc4122());
            $lines = [$this->materialLine(self::REACTION_PRODUCT, 'Reaction product', 40, 0), $jobAtC];
            $needs = [self::lineId($jobAtC) => [self::REACTION_PRODUCT => 40]];
        }

        return (new StationQuantityCalculator())->compute($lines, $needs, $readings, $structureByStation, $stationNames);
    }

    private function rowsOfType(array $entries, int $typeId): array
    {
        foreach ($entries as $entry) {
            if ($entry->typeId === $typeId) {
                $rows = array_map(
                    static fn (StationQuantity $station): array => [$station->locationId, $station->needed, $station->consumed, $station->inProduction, $station->onSite, $station->out, $station->toBring, $station->inTransit, $station->unknownReason],
                    $entry->stations ?? [],
                );
                usort($rows, static fn (array $left, array $right): int => $left[0] <=> $right[0]);

                return $rows;
            }
        }

        self::fail(\sprintf('No entry for type %d.', $typeId));
    }

    private function project(): IndustryProject
    {
        $owner = $this->createStub(User::class);
        $owner->method('getCorporationId')->willReturnCallback(fn (): ?int => $this->ownerHasCorporation ? self::CORPORATION_ID : null);
        if ($this->directorConnected) {
            $this->corporationMember(self::CORPORATION_ID, ['Director']);
        }

        return (new IndustryProject())->setOwner($owner);
    }

    private function projectWithContainerAt(string $name, int $locationId, bool $withoutAssets = false): IndustryProject
    {
        if ($withoutAssets) {
            $this->cachedAssets = [];
        }
        $project = $this->project();
        $project->addContainerAt($name, $locationId);

        return $project;
    }

    private function soleReading(IndustryProject $project): ProjectContainerReading
    {
        $readings = $this->readings->of($project);
        self::assertCount(1, $readings);

        return $readings[0];
    }

    private function articlesOf(ProjectContainerReading $reading): array
    {
        $articles = array_map(
            static fn (ProjectContainerContent $content): array => [$content->typeId, $content->typeName, $content->quantity],
            $reading->contents ?? [],
        );
        usort($articles, static fn (array $left, array $right): int => $left[0] <=> $right[0]);

        return $articles;
    }

    private function cacheOffice(int $locationId, string $locationType = 'station'): int
    {
        $itemId = $this->nextItemId++;
        $this->cachedAssets[] = $this->asset($itemId, 27, 1, $locationId, $locationType, EveConstants::OFFICE_LOCATION_FLAG, null, null);

        return $itemId;
    }

    private function cacheStructure(): int
    {
        $itemId = $this->nextItemId++;
        $this->cachedAssets[] = $this->asset($itemId, 35_825, 1, 30_000_142, 'solar_system', 'AutoFit', null, null);

        return $itemId;
    }

    private function cacheContainer(string $name, int $locationId, string $locationFlag = 'CorpSAG2'): int
    {
        return $this->cacheItem(self::STATION_CONTAINER, 1, $locationId, 'Station Container', $name, $locationFlag);
    }

    private function cacheItem(int $typeId, int $quantity, int $locationId, ?string $typeName, ?string $itemName = null, string $locationFlag = 'Unlocked'): int
    {
        $itemId = $this->nextItemId++;
        $this->cachedAssets[] = $this->asset($itemId, $typeId, $quantity, $locationId, 'item', $locationFlag, $itemName, $typeName);

        return $itemId;
    }

    private function relocate(int $itemId, int $locationId): void
    {
        foreach ($this->cachedAssets as $asset) {
            if ($asset->getItemId() === $itemId) {
                $asset->setLocationId($locationId);
            }
        }
    }

    private function asset(int $itemId, int $typeId, int $quantity, int $locationId, string $locationType, string $locationFlag, ?string $itemName, ?string $typeName): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType($locationType)
            ->setLocationFlag($locationFlag)
            ->setItemName($itemName)
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true);
    }

    private function contentsOf(array $containerItemIds): array
    {
        $contents = [];
        $seenItemIds = [];
        while ($containerItemIds !== []) {
            $level = array_values(array_filter(
                $this->cachedAssets,
                static fn (CachedAsset $asset): bool => \in_array($asset->getLocationId(), $containerItemIds, true) && !isset($seenItemIds[$asset->getItemId()]),
            ));
            foreach ($level as $asset) {
                $seenItemIds[$asset->getItemId()] = true;
            }
            $contents = [...$contents, ...$level];
            $containerItemIds = array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $level);
        }

        return $contents;
    }
}
