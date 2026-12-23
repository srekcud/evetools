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
use Symfony\Component\Uid\Uuid;

#[CoversClass(VisibleCorporationAssetsFinder::class)]
#[Group('issue-1542')]
final class VisibleCorporationAssetsFinderReadScopeTest extends TestCase
{
    private const int FIRST_CORPORATION_ID = 98_154_301;
    private const int SECOND_CORPORATION_ID = 98_154_302;
    private const int ALL_MEMBERS_DIVISION = 2;
    private const int RESTRICTED_DIVISION = 1;
    private const string RESTRICTED_VIEWER_ID = '0199a1f0-0000-7000-8000-000000154311';
    private const string OTHER_VIEWER_ID = '0199a1f0-0000-7000-8000-000000154312';
    private const string MAIN_HANGAR = 'Main hangar';
    private const string BUILD_HANGAR = 'Build hangar';

    private int $readsByDivisions = 0;
    private int $readsByDivisionName = 0;
    private ReadScopeMemory $memory;
    private VisibleCorporationAssetsFinder $finder;

    protected function setUp(): void
    {
        $visibilityRepository = $this->createStub(CorpAssetVisibilityRepository::class);
        $visibilityRepository->method('findByCorporationId')->willReturnCallback(
            static fn (int $corporationId): CorpAssetVisibility => (new CorpAssetVisibility())
                ->setCorporationId($corporationId)
                ->setVisibleDivisions([self::ALL_MEMBERS_DIVISION])
                ->setRestrictedDivisions([self::RESTRICTED_DIVISION => [self::RESTRICTED_VIEWER_ID]]),
        );

        $cachedAssetRepository = $this->createStub(CachedAssetRepository::class);
        $cachedAssetRepository->method('findByCorporationAndDivisions')->willReturnCallback(function (int $corporationId, array $divisionNumbers): array {
            ++$this->readsByDivisions;

            return [$this->assetOf($corporationId * 100 + array_sum($divisionNumbers))];
        });
        $cachedAssetRepository->method('findByCorporationDivisionNameAndFlags')->willReturnCallback(function (int $corporationId, string $divisionName, array $divisionNumbers): array {
            ++$this->readsByDivisionName;

            return [$this->assetOf($corporationId * 100 + (self::MAIN_HANGAR === $divisionName ? 11 : 22))];
        });
        $cachedAssetRepository->method('findContentsOfContainers')->willReturn([]);

        $this->memory = new ReadScopeMemory();
        $this->finder = new VisibleCorporationAssetsFinder($cachedAssetRepository, $visibilityRepository, $this->memory);
    }

    public function testWithinAScopeEachCorporationOfTheSameViewerIsReadOnceWithItsOwnAssets(): void
    {
        $viewer = $this->userWithId(self::OTHER_VIEWER_ID);

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::SECOND_CORPORATION_ID, null, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::SECOND_CORPORATION_ID, null, $viewer)),
        ]);

        self::assertSame([[9_815_430_102], [9_815_430_202], [9_815_430_102], [9_815_430_202]], $itemIds);
        self::assertSame(2, $this->readsByDivisions);
    }

    public function testWithinAScopeEachDivisionNameOfTheSameCorporationAndViewerIsReadOnceWithItsOwnAssets(): void
    {
        $viewer = $this->userWithId(self::OTHER_VIEWER_ID);

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, self::MAIN_HANGAR, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, self::BUILD_HANGAR, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, self::MAIN_HANGAR, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, self::BUILD_HANGAR, $viewer)),
        ]);

        self::assertSame([[9_815_430_111], [9_815_430_122], [9_815_430_111], [9_815_430_122]], $itemIds);
        self::assertSame(2, $this->readsByDivisionName);
        self::assertSame(0, $this->readsByDivisions);
    }

    public function testWithinAScopeTheReadOfAllDivisionsAndTheReadOfOneDivisionNameAreKeptApart(): void
    {
        $viewer = $this->userWithId(self::OTHER_VIEWER_ID);

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $viewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, self::MAIN_HANGAR, $viewer)),
        ]);

        self::assertSame([[9_815_430_102], [9_815_430_111]], $itemIds);
        self::assertSame([1, 1], [$this->readsByDivisions, $this->readsByDivisionName]);
    }

    public function testWithinAScopeEachViewerOfTheSameCorporationKeepsItsOwnAssets(): void
    {
        $restrictedViewer = $this->userWithId(self::RESTRICTED_VIEWER_ID);
        $otherViewer = $this->userWithId(self::OTHER_VIEWER_ID);

        $itemIds = $this->memory->within(fn (): array => [
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $restrictedViewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $otherViewer)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, null)),
            $this->itemIdsOf($this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID, null, $restrictedViewer)),
        ]);

        self::assertSame([[9_815_430_103], [9_815_430_102], [9_815_430_102], [9_815_430_103]], $itemIds);
        self::assertSame(3, $this->readsByDivisions);
    }

    public function testOutsideAScopeTwoReadsOfTheSameCorporationAreTwoReads(): void
    {
        $this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID);
        $this->finder->findVisibleAssets(self::FIRST_CORPORATION_ID);

        self::assertSame(2, $this->readsByDivisions);
    }

    private function assetOf(int $itemId): CachedAsset
    {
        return (new CachedAsset())->setItemId($itemId)->setCorporationId(self::FIRST_CORPORATION_ID)->setIsCorporationAsset(true);
    }

    private function userWithId(string $userId): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::fromString($userId));

        return $user;
    }

    private function itemIdsOf(array $assets): array
    {
        return array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets);
    }
}
