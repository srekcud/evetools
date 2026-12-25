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
final class VisibleCorporationAssetsFinderNamedReadTest extends TestCase
{
    use ReadsNamedCorporationAssets;

    private const int CORPORATION_ID = 98_156_921;
    private const int OTHER_CORPORATION_ID = 98_156_922;
    private const int VISIBLE_DIVISION = 2;
    private const int OFFICE_ITEM_ID = 5_001;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;

    private array $cachedAssets = [];
    private array $candidatesReturnedByTheRepository = [];
    private array $namedReadCorporationIds = [];
    private array $contentReads = [];
    private ReadScopeMemory $memory;
    private VisibleCorporationAssetsFinder $finder;

    protected function setUp(): void
    {
        $repository = $this->createStub(CachedAssetRepository::class);
        $repository->method('findCorporationAssetsNamed')->willReturnCallback(function (int $corporationId, array $nameKeys): array {
            $this->namedReadCorporationIds[] = $corporationId;

            return [] !== $this->candidatesReturnedByTheRepository
                ? $this->candidatesReturnedByTheRepository
                : self::namedAmong($this->cachedAssets, $corporationId, $nameKeys);
        });
        $repository->method('findCorporationByItemIds')->willReturnCallback(function (int $corporationId, array $itemIds): array {
            $found = [];
            foreach ($this->cachedAssets as $asset) {
                if (\in_array($asset->getItemId(), $itemIds, true) && $corporationId === $asset->getCorporationId()) {
                    $found[$asset->getItemId()] = $asset;
                }
            }

            return $found;
        });
        $repository->method('findContentsOfContainers')->willReturnCallback(function (int $corporationId, array $containerItemIds, int $maxDepth = CachedAssetRepository::MAX_CONTAINER_DEPTH): array {
            $this->contentReads[] = [$containerItemIds, $maxDepth];

            return self::contentsWithin(array_values(array_filter($this->cachedAssets, static fn (CachedAsset $asset): bool => $corporationId === $asset->getCorporationId())), $containerItemIds, $maxDepth);
        });

        $visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibilityRepository->method('findByCorporationId')->willReturnCallback(
            static fn (int $corporationId): CorpAssetVisibility => (new CorpAssetVisibility())->setCorporationId($corporationId)->setVisibleDivisions([self::VISIBLE_DIVISION]),
        );

        $this->memory = new ReadScopeMemory();
        $this->finder = new VisibleCorporationAssetsFinder($repository, $visibilityRepository, $this->memory);
    }

    public function testCandidateWhoseKeyIsNotAWantedKeyIsDroppedEvenWhenTheRepositoryReturnsIt(): void
    {
        $wanted = $this->hangarContainer(6_001, 'Proj');
        $longer = $this->hangarContainer(6_002, 'Proj2');
        $dotted = $this->hangarContainer(6_003, 'İProj');
        $this->cachedAssets = [$wanted, $longer, $dotted, $this->item(7_001, self::TRITANIUM_TYPE_ID, 5, 6_002)];
        $this->candidatesReturnedByTheRepository = [$wanted, $longer, $dotted];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $this->viewer());

        self::assertSame([6_001], $this->itemIdsOf($found));
    }

    public function testCandidateWhoseNameDiffersByTheSpecialCasingOfAWantedNameIsDropped(): void
    {
        $wanted = $this->hangarContainer(6_001, 'İdle');
        $postgresLowercase = $this->hangarContainer(6_002, 'idle');
        $this->cachedAssets = [$wanted, $postgresLowercase];
        $this->candidatesReturnedByTheRepository = [$wanted, $postgresLowercase];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['İdle'], $this->viewer());

        self::assertSame([6_001], $this->itemIdsOf($found));
    }

    public function testCandidateWithoutNameReturnedByTheRepositoryIsDropped(): void
    {
        $wanted = $this->hangarContainer(6_001, 'Proj');
        $unnamed = $this->item(6_002, self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_ITEM_ID, 'CorpSAG'.self::VISIBLE_DIVISION);
        $this->cachedAssets = [$wanted, $unnamed];
        $this->candidatesReturnedByTheRepository = [$unnamed, $wanted];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $this->viewer());

        self::assertSame([6_001], $this->itemIdsOf($found));
    }

    public function testTwoCorporationsInTheSameScopeAreEachReadOnce(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(6_001, 'Proj'),
            $this->hangarContainer(6_101, 'Proj', self::OTHER_CORPORATION_ID),
        ];
        $viewer = $this->viewer();

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj'], $viewer)),
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::OTHER_CORPORATION_ID, ['Proj'], $viewer)),
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['proj'], $viewer)),
            $this->itemIdsOf($this->finder->findVisibleNamedContainers(self::OTHER_CORPORATION_ID, ['proj'], $viewer)),
        ]);

        self::assertSame([[6_001], [6_101], [6_001], [6_101]], $itemIds);
        self::assertSame([self::CORPORATION_ID, self::OTHER_CORPORATION_ID], $this->namedReadCorporationIds);
    }

    public function testContentsOfEachNamedContainerStopAtTheFifthLevelBelowItsOwnHangarObject(): void
    {
        $this->cachedAssets = [
            $this->hangarContainer(6_001, 'Proj'),
            $this->item(7_001, self::TRITANIUM_TYPE_ID, 1, 6_001),
            $this->item(7_002, self::TRITANIUM_TYPE_ID, 2, 7_001),
            $this->item(7_003, self::TRITANIUM_TYPE_ID, 3, 7_002),
            $this->item(7_004, self::TRITANIUM_TYPE_ID, 4, 7_003),
            $this->item(7_005, self::TRITANIUM_TYPE_ID, 5, 7_004),
            $this->item(7_006, self::TRITANIUM_TYPE_ID, 6, 7_005),
            $this->hangarContainer(6_050, 'Hangar object'),
            $this->item(6_051, self::STATION_CONTAINER_TYPE_ID, 1, 6_050, 'Unlocked', 'Box'),
            $this->item(6_052, self::STATION_CONTAINER_TYPE_ID, 1, 6_051, 'Unlocked', 'Sub'),
            $this->item(8_001, self::TRITANIUM_TYPE_ID, 1, 6_052),
            $this->item(8_002, self::TRITANIUM_TYPE_ID, 2, 8_001),
            $this->item(8_003, self::TRITANIUM_TYPE_ID, 3, 8_002),
            $this->item(8_004, self::TRITANIUM_TYPE_ID, 4, 8_003),
        ];

        $found = $this->finder->findVisibleNamedContainers(self::CORPORATION_ID, ['Proj', 'Sub'], $this->viewer());

        self::assertEqualsCanonicalizing(
            [6_001, 7_001, 7_002, 7_003, 7_004, 7_005, 6_050, 6_051, 6_052, 8_001, 8_002, 8_003],
            $this->itemIdsOf($found),
        );
        self::assertSame([[[6_001], 5], [[6_052], 3]], $this->contentReads);
    }

    private function viewer(): User
    {
        return $this->createStub(User::class);
    }

    private function hangarContainer(int $itemId, string $name, int $corporationId = self::CORPORATION_ID): CachedAsset
    {
        return $this->item($itemId, self::STATION_CONTAINER_TYPE_ID, 1, self::OFFICE_ITEM_ID, 'CorpSAG'.self::VISIBLE_DIVISION, $name, $corporationId);
    }

    private function item(int $itemId, int $typeId, int $quantity, int $locationId, string $flag = 'Unlocked', ?string $itemName = null, int $corporationId = self::CORPORATION_ID): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('item')
            ->setLocationFlag($flag)
            ->setItemName($itemName)
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true);
    }

    private function itemIdsOf(array $assets): array
    {
        return array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets);
    }
}
