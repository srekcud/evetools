<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1827')]
final class CachedAssetRepositoryAssetSafetyTest extends IntegrationTestCase
{
    private const int TRITANIUM = 34;
    private const int ASSET_SAFETY_WRAP = 60;
    private const int STATION_CONTAINER = 17_366;
    private const int JITA_STATION_ID = 60_003_760;
    private const string JITA_STATION_NAME = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';

    private static int $nextItemId = 1_041_827_000_001;

    public function testAggregatedQuantitiesExcludingAssetSafetyLeaveOutTheWrapEverythingInItAndLooseAssetSafetyItems(): void
    {
        $user = $this->createUser();
        $this->stageSpecificationAssets($this->createCharacter($user, 'Ilyra Castell'));
        $this->flushAndClear();

        $quantities = $this->repository()->getAggregatedQuantitiesByUser($this->reload($user), true);
        ksort($quantities);

        self::assertSame([self::TRITANIUM => 105, self::STATION_CONTAINER => 1], $quantities);
    }

    public function testAggregatedQuantitiesStillCountAssetSafetyByDefault(): void
    {
        $user = $this->createUser();
        $this->stageSpecificationAssets($this->createCharacter($user, 'Ilyra Castell'));
        $this->flushAndClear();

        $quantities = $this->repository()->getAggregatedQuantitiesByUser($this->reload($user));
        ksort($quantities);

        self::assertSame([self::TRITANIUM => 352, self::ASSET_SAFETY_WRAP => 1, self::STATION_CONTAINER => 2], $quantities);
    }

    public function testQuantitiesByLocationExcludeAssetSafetyAndItsContents(): void
    {
        $user = $this->createUser();
        $hangarContainerItemId = $this->stageSpecificationAssets($this->createCharacter($user, 'Ilyra Castell'));
        $this->flushAndClear();

        $locations = $this->repository()->getQuantitiesByUserWithLocations($this->reload($user));
        ksort($locations);

        self::assertSame([self::TRITANIUM, self::STATION_CONTAINER], array_keys($locations));
        self::assertSame([
            'total' => 105,
            'locations' => [
                ['locationId' => self::JITA_STATION_ID, 'locationName' => self::JITA_STATION_NAME, 'systemName' => 'Jita', 'quantity' => 100],
                ['locationId' => $hangarContainerItemId, 'locationName' => 'Station Container', 'systemName' => null, 'quantity' => 5],
            ],
        ], $locations[self::TRITANIUM]);
        self::assertSame(1, $locations[self::STATION_CONTAINER]['total']);
    }

    public function testAnItemNestedAsDeepAsTheMaximumContainerDepthInAssetSafetyIsExcluded(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Teo Varn');
        $parentItemId = $this->stationAsset($character, self::ASSET_SAFETY_WRAP, 1, 'AssetSafety');
        for ($level = 1; $level < CachedAssetRepository::MAX_CONTAINER_DEPTH; ++$level) {
            $parentItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $parentItemId);
        }
        $this->containedAsset($character, self::TRITANIUM, 3, $parentItemId);
        $this->stationAsset($character, self::TRITANIUM, 11, 'Hangar');
        $this->flushAndClear();

        $user = $this->reload($user);

        self::assertSame([self::TRITANIUM => 11], $this->repository()->getAggregatedQuantitiesByUser($user, true));
        $locations = $this->repository()->getQuantitiesByUserWithLocations($user);
        self::assertSame([self::TRITANIUM], array_keys($locations));
        self::assertSame(11, $locations[self::TRITANIUM]['total']);
    }

    public function testAnAssetWithoutLocationFlagIsStillCounted(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Teo Varn');
        $unflaggedContainerItemId = $this->stationAsset($character, self::STATION_CONTAINER, 1, null);
        $this->containedAsset($character, self::TRITANIUM, 13, $unflaggedContainerItemId);
        $this->stationAsset($character, self::TRITANIUM, 17, null);
        $this->stationAsset($character, self::TRITANIUM, 19, 'AssetSafety');
        $this->flushAndClear();

        $user = $this->reload($user);
        $quantities = $this->repository()->getAggregatedQuantitiesByUser($user, true);
        ksort($quantities);

        self::assertSame([self::TRITANIUM => 30, self::STATION_CONTAINER => 1], $quantities);
        self::assertSame(30, $this->repository()->getQuantitiesByUserWithLocations($user)[self::TRITANIUM]['total']);
    }

    public function testAssetSafetyOfAnotherUserHasNoEffectOnTheStock(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Ilyra Castell');
        $otherUserPilot = $this->createCharacter(null, 'Someone Else');
        $otherUserWrapItemId = $this->stationAsset($otherUserPilot, self::ASSET_SAFETY_WRAP, 1, 'AssetSafety');
        $this->containedAsset($character, self::TRITANIUM, 23, $otherUserWrapItemId);
        $this->flushAndClear();

        $user = $this->reload($user);

        self::assertSame([self::TRITANIUM => 23], $this->repository()->getAggregatedQuantitiesByUser($user, true));
        self::assertSame(23, $this->repository()->getQuantitiesByUserWithLocations($user)[self::TRITANIUM]['total']);
    }

    private function stageSpecificationAssets(Character $character): int
    {
        $this->stationAsset($character, self::TRITANIUM, 100, 'Hangar');
        $wrapItemId = $this->stationAsset($character, self::ASSET_SAFETY_WRAP, 1, 'AssetSafety');
        $this->containedAsset($character, self::TRITANIUM, 200, $wrapItemId);
        $wrappedContainerItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $wrapItemId);
        $this->containedAsset($character, self::TRITANIUM, 40, $wrappedContainerItemId);
        $this->stationAsset($character, self::TRITANIUM, 7, 'AssetSafety');
        $hangarContainerItemId = $this->stationAsset($character, self::STATION_CONTAINER, 1, 'Hangar');
        $this->containedAsset($character, self::TRITANIUM, 5, $hangarContainerItemId);

        return $hangarContainerItemId;
    }

    private function stationAsset(Character $character, int $typeId, int $quantity, ?string $locationFlag): int
    {
        return $this->persistAsset(
            $this->personalAsset($character, $typeId, $quantity)
                ->setLocationId(self::JITA_STATION_ID)
                ->setLocationName(self::JITA_STATION_NAME)
                ->setSolarSystemName('Jita')
                ->setLocationType('station')
                ->setLocationFlag($locationFlag),
        );
    }

    private function containedAsset(Character $character, int $typeId, int $quantity, int $parentItemId): int
    {
        return $this->persistAsset(
            $this->personalAsset($character, $typeId, $quantity)
                ->setLocationId($parentItemId)
                ->setLocationName('Station Container')
                ->setLocationType('item')
                ->setLocationFlag('Unlocked'),
        );
    }

    private function personalAsset(Character $character, int $typeId, int $quantity): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId(self::$nextItemId++)
            ->setTypeId($typeId)
            ->setTypeName(null)
            ->setQuantity($quantity)
            ->setCharacter($character)
            ->setIsCorporationAsset(false);
    }

    private function persistAsset(CachedAsset $asset): int
    {
        $this->em->persist($asset);

        return $asset->getItemId();
    }

    private function repository(): CachedAssetRepository
    {
        return self::getContainer()->get(CachedAssetRepository::class);
    }

    private function reload(User $user): User
    {
        return $this->em->find(User::class, $user->getId());
    }
}
