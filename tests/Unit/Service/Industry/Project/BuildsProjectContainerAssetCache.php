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
use App\Service\Industry\Project\StartedJobConsumption;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Service\Assets\ReadsNamedCorporationAssets;
use App\Tests\Unit\Service\ESI\BuildsCorporationDirectorAccess;

trait BuildsProjectContainerAssetCache
{
    use BuildsCorporationDirectorAccess;
    use BuildsProjectContainerStations;
    use ReadsNamedCorporationAssets;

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
    private int $hangarReads = 0;
    private int $namedReads = 0;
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
            function (int $corporationId, array $divisionNumbers): array {
                ++$this->hangarReads;

                return array_values(array_filter(
                    $this->cachedAssets,
                    static fn (CachedAsset $asset): bool => \in_array(
                        $asset->getLocationFlag(),
                        array_map(static fn (int $divisionNumber): string => 'CorpSAG'.$divisionNumber, $divisionNumbers),
                        true,
                    ),
                ));
            },
        );
        $cachedAssetRepository->method('findCorporationAssetsNamed')->willReturnCallback(
            function (int $corporationId, array $nameKeys): array {
                ++$this->namedReads;

                return self::namedAmong($this->cachedAssets, $corporationId, $nameKeys);
            },
        );
        $cachedAssetRepository->method('findContentsOfContainers')->willReturnCallback(
            fn (int $corporationId, array $containerItemIds, int $maxDepth = CachedAssetRepository::MAX_CONTAINER_DEPTH): array => $this->contentsOf($containerItemIds, $maxDepth),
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

    private function contentsOf(array $containerItemIds, int $maxDepth = CachedAssetRepository::MAX_CONTAINER_DEPTH): array
    {
        return self::contentsWithin($this->cachedAssets, $containerItemIds, $maxDepth);
    }
}
