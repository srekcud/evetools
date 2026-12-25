<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Assets;

use App\Entity\CachedAsset;
use App\Entity\CorpAssetVisibility;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CorpAssetVisibilityRepository;
use App\Service\Assets\VisibleCorporationAssetsFinder;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(VisibleCorporationAssetsFinder::class)]
#[Group('issue-1569')]
final class VisibleCorporationAssetsFinderNamedContainersTest extends TestCase
{
    use ReadsNamedCorporationAssets;

    private const int CORPORATION_ID = 98_156_911;
    private const int VISIBLE_DIVISION = 2;
    private const int HIDDEN_DIVISION = 5;
    private const int OFFICE_ITEM_ID = 5_001;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int PROJECT_CONTAINER = 6_001;
    private const int SUB_CONTAINER = 6_002;
    private const string PROJECT_CONTAINER_NAME = 'Proj';
    private const string SUB_CONTAINER_NAME = 'Sub';

    private array $cachedAssets = [];
    private int $namedReads = 0;
    private int $parentReads = 0;
    private int $contentReads = 0;
    private int $hangarReads = 0;
    private bool $visibilityConfigured = true;
    private array $visibleDivisions = [self::VISIBLE_DIVISION];
    private ReadScopeMemory $memory;
    private VisibleCorporationAssetsFinder $finder;

    protected function setUp(): void
    {
        $repository = $this->createStub(CachedAssetRepository::class);
        $repository->method('findCorporationAssetsNamed')->willReturnCallback(function (int $corporationId, array $nameKeys): array {
            ++$this->namedReads;

            return self::namedAmong($this->cachedAssets, $corporationId, $nameKeys);
        });
        $repository->method('findCorporationByItemIds')->willReturnCallback(function (int $corporationId, array $itemIds): array {
            ++$this->parentReads;
            $found = [];
            foreach ($this->cachedAssets as $asset) {
                if (\in_array($asset->getItemId(), $itemIds, true)) {
                    $found[$asset->getItemId()] = $asset;
                }
            }

            return $found;
        });
        $repository->method('findContentsOfContainers')->willReturnCallback(function (int $corporationId, array $containerItemIds, int $maxDepth = CachedAssetRepository::MAX_CONTAINER_DEPTH): array {
            ++$this->contentReads;

            return self::contentsWithin($this->cachedAssets, $containerItemIds, $maxDepth);
        });
        $repository->method('findByCorporationAndDivisions')->willReturnCallback(function (): array {
            ++$this->hangarReads;

            return [];
        });

        $visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibilityRepository->method('findByCorporationId')->willReturnCallback(
            fn (int $corporationId): ?CorpAssetVisibility => $this->visibilityConfigured
                ? (new CorpAssetVisibility())->setCorporationId($corporationId)->setVisibleDivisions($this->visibleDivisions)
                : null,
        );

        $this->memory = new ReadScopeMemory();
        $this->finder = new VisibleCorporationAssetsFinder($repository, $visibilityRepository, $this->memory);
    }

    public function testContainerFlaggedInAVisibleDivisionIsReadWithItsContentsAndWithoutParentLookup(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 100, self::PROJECT_CONTAINER),
            $this->item(7_002, self::PYERITE_TYPE_ID, 50, self::PROJECT_CONTAINER),
            $this->namedItem(self::SUB_CONTAINER, self::STATION_CONTAINER_TYPE_ID, self::PROJECT_CONTAINER, self::SUB_CONTAINER_NAME),
            $this->item(7_003, self::TRITANIUM_TYPE_ID, 20, self::SUB_CONTAINER),
            $this->hangarContainer(6_100, 'Other container'),
            $this->item(7_100, self::TRITANIUM_TYPE_ID, 999, 6_100),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer());

        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, 7_001, 7_002, self::SUB_CONTAINER, 7_003], $this->itemIdsOf($found));
        self::assertSame(1, $this->namedReads);
        self::assertSame(0, $this->parentReads);
        self::assertSame(0, $this->hangarReads);
    }

    public function testNameIsMatchedWhateverItsCaseAndItsBorderWhitespace(): void
    {
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, ' PROJ ')];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['proj'], $this->viewer());

        self::assertSame([self::PROJECT_CONTAINER], $this->itemIdsOf($found));
    }

    public function testContainerStoredInAHangarContainerCostsOneParentLookupAndKeepsTheParentChain(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(6_050, 'Hangar box'),
            $this->namedItem(self::PROJECT_CONTAINER, self::STATION_CONTAINER_TYPE_ID, 6_050, self::PROJECT_CONTAINER_NAME),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 100, self::PROJECT_CONTAINER),
            $this->item(7_100, self::TRITANIUM_TYPE_ID, 999, 6_050),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer());

        self::assertEqualsCanonicalizing([6_050, self::PROJECT_CONTAINER, 7_001], $this->itemIdsOf($found));
        self::assertSame(1, $this->parentReads);
    }

    public function testContentsOfAContainerStoredInAHangarContainerStopAtTheFifthLevelBelowTheHangarObject(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(6_050, 'Hangar box'),
            $this->namedItem(self::PROJECT_CONTAINER, self::STATION_CONTAINER_TYPE_ID, 6_050, self::PROJECT_CONTAINER_NAME),
            $this->item(7_002, self::TRITANIUM_TYPE_ID, 2, self::PROJECT_CONTAINER, 'Level 2'),
            $this->item(7_003, self::TRITANIUM_TYPE_ID, 3, 7_002, 'Level 3'),
            $this->item(7_004, self::TRITANIUM_TYPE_ID, 4, 7_003, 'Level 4'),
            $this->item(7_005, self::TRITANIUM_TYPE_ID, 5, 7_004, 'Level 5'),
            $this->item(7_006, self::TRITANIUM_TYPE_ID, 6, 7_005, 'Level 6'),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer());

        self::assertEqualsCanonicalizing([6_050, self::PROJECT_CONTAINER, 7_002, 7_003, 7_004, 7_005], $this->itemIdsOf($found));
    }

    public function testContentsOfAContainerFlaggedInTheHangarStopAtTheFifthLevel(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 1, self::PROJECT_CONTAINER, 'Level 1'),
            $this->item(7_002, self::TRITANIUM_TYPE_ID, 2, 7_001, 'Level 2'),
            $this->item(7_003, self::TRITANIUM_TYPE_ID, 3, 7_002, 'Level 3'),
            $this->item(7_004, self::TRITANIUM_TYPE_ID, 4, 7_003, 'Level 4'),
            $this->item(7_005, self::TRITANIUM_TYPE_ID, 5, 7_004, 'Level 5'),
            $this->item(7_006, self::TRITANIUM_TYPE_ID, 6, 7_005, 'Level 6'),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer());

        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, 7_001, 7_002, 7_003, 7_004, 7_005], $this->itemIdsOf($found));
    }

    public function testNestedContainersOfTheSameNameAreReadOnce(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME),
            $this->namedItem(self::SUB_CONTAINER, self::STATION_CONTAINER_TYPE_ID, self::PROJECT_CONTAINER, 'proj'),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 100, self::SUB_CONTAINER),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer());

        self::assertCount(3, $found);
        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, self::SUB_CONTAINER, 7_001], $this->itemIdsOf($found));
    }

    public function testContainerFlaggedInAHiddenDivisionIsNotReturned(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME, 'CorpSAG'.self::HIDDEN_DIVISION),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 100, self::PROJECT_CONTAINER),
        ];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer()));
    }

    public function testContainerInAHangarWithoutCorporationDivisionFlagIsNotReturned(): void
    {
        $this->cachedAssets = [
            (new CachedAsset())
                ->setItemId(self::PROJECT_CONTAINER)->setTypeId(self::STATION_CONTAINER_TYPE_ID)->setQuantity(1)->setLocationId(60_003_760)
                ->setLocationName('Jita IV')->setLocationType('station')->setLocationFlag('Deliveries')->setItemName(self::PROJECT_CONTAINER_NAME)
                ->setCorporationId(self::CORPORATION_ID)->setIsCorporationAsset(true),
        ];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer()));
    }

    public function testContainerWhoseParentIsNotCachedIsNotReturned(): void
    {
        $this->cachedAssets = [
            $this->namedItem(self::PROJECT_CONTAINER, self::STATION_CONTAINER_TYPE_ID, 6_999, self::PROJECT_CONTAINER_NAME),
        ];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer()));
        self::assertSame(1, $this->parentReads);
    }

    public function testNothingIsReadWhenTheCorporationConfiguredNoVisibility(): void
    {
        $this->visibilityConfigured = false;
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME)];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer()));
        self::assertSame(0, $this->namedReads);
    }

    public function testNothingIsReadWhenNoDivisionIsVisible(): void
    {
        $this->visibleDivisions = [];
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME)];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $this->viewer()));
        self::assertSame(0, $this->namedReads);
    }

    public function testNothingIsReadWithoutContainerName(): void
    {
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME)];

        self::assertSame([], $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [], $this->viewer()));
        self::assertSame(0, $this->namedReads);
    }

    public function testWithinAScopeTheSameNamesInAnotherOrderAndCaseAreReadOnce(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME),
            $this->hangarContainer(self::SUB_CONTAINER, self::SUB_CONTAINER_NAME),
        ];
        $viewer = $this->viewer();

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj', 'Sub'], $viewer)),
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['SUB', ' proj', 'Sub'], $viewer)),
        ]);

        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, self::SUB_CONTAINER], $itemIds[0]);
        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, self::SUB_CONTAINER], $itemIds[1]);
        self::assertSame(1, $this->namedReads);
    }

    public function testOutsideAScopeEveryCallReadsAgain(): void
    {
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME)];
        $viewer = $this->viewer();

        $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $viewer);
        $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], $viewer);

        self::assertSame(2, $this->namedReads);
    }

    public function testWithinAScopeTwoViewersAndTwoNameSetsEachCostOneRead(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME),
            $this->hangarContainer(self::SUB_CONTAINER, self::SUB_CONTAINER_NAME),
        ];
        $firstViewer = $this->viewer();
        $secondViewer = $this->viewer();

        $this->memory->within(function () use ($firstViewer, $secondViewer): void {
            $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $firstViewer);
            $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $secondViewer);
            $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Sub'], $firstViewer);
            $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $firstViewer);
        });

        self::assertSame(3, $this->namedReads);
    }

    public function testContainersOfTheGivenDivisionsAreFoundWhateverTheViewerVisibility(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME, 'CorpSAG'.self::HIDDEN_DIVISION),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 100, self::PROJECT_CONTAINER),
            $this->hangarContainer(self::SUB_CONTAINER, self::PROJECT_CONTAINER_NAME),
        ];

        $inHiddenDivision = $this->finder->findNamedContainersInDivisions(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], [self::HIDDEN_DIVISION]);
        $inNoDivision = $this->finder->findNamedContainersInDivisions(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], [3, 4]);

        self::assertEqualsCanonicalizing([self::PROJECT_CONTAINER, 7_001], $this->itemIdsOf($inHiddenDivision));
        self::assertSame([], $inNoDivision);
        self::assertSame(0, $this->hangarReads);
    }

    public function testNoDivisionOrNoNameReadsNothing(): void
    {
        $this->cachedAssets = [$this->hangarContainer(self::PROJECT_CONTAINER, self::PROJECT_CONTAINER_NAME, 'CorpSAG'.self::HIDDEN_DIVISION)];

        self::assertSame([], $this->finder->findNamedContainersInDivisions(self::CORPORATION_ID, [self::PROJECT_CONTAINER_NAME], []));
        self::assertSame([], $this->finder->findNamedContainersInDivisions(self::CORPORATION_ID, [], [self::HIDDEN_DIVISION]));
        self::assertSame(0, $this->namedReads);
    }

    private function viewer(): User
    {
        return $this->createStub(User::class);
    }

    private function hangarContainer(int $itemId, string $name, string $flag = 'CorpSAG'.self::VISIBLE_DIVISION): CachedAsset
    {
        return $this->namedItem($itemId, self::STATION_CONTAINER_TYPE_ID, self::OFFICE_ITEM_ID, $name, $flag);
    }

    private function namedItem(int $itemId, int $typeId, int $locationId, string $name, string $flag = 'Unlocked'): CachedAsset
    {
        return $this->item($itemId, $typeId, 1, $locationId, null, $name, $flag);
    }

    private function item(int $itemId, int $typeId, int $quantity, int $locationId, ?string $typeName = null, ?string $itemName = null, string $flag = 'Unlocked'): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('item')
            ->setLocationFlag($flag)
            ->setItemName($itemName)
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true);
    }

    private function itemIdsOf(array $assets): array
    {
        return array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets);
    }
}
