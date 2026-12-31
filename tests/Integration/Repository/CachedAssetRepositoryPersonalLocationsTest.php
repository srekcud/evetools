<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2198')]
final class CachedAssetRepositoryPersonalLocationsTest extends IntegrationTestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int ISHTAR = 12_005;
    private const int STATION_CONTAINER = 17_366;
    private const int ASSET_SAFETY_WRAP = 60;
    private const int JITA_STATION_ID = 60_003_760;
    private const int AMARR_STATION_ID = 60_008_494;
    private const int RENS_STATION_ID = 60_004_588;
    private const int SAFETY_STATION_ID = 60_005_686;

    private static int $nextItemId = 1_042_198_000_001;

    public function testLocationsAreDistinctAcrossAssetsAndCharactersAndSortedByName(): void
    {
        $user = $this->createUser();
        $firstPilot = $this->createCharacter($user, 'Ilyra Castell');
        $secondPilot = $this->createCharacter($user, 'Teo Varn');
        $this->assetAt($firstPilot, self::TRITANIUM, 100, self::JITA_STATION_ID, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Jita');
        $this->assetAt($firstPilot, self::PYERITE, 30, self::JITA_STATION_ID, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Jita');
        $this->assetAt($secondPilot, self::TRITANIUM, 40, self::JITA_STATION_ID, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Jita');
        $this->assetAt($secondPilot, self::TRITANIUM, 12, self::AMARR_STATION_ID, 'Amarr VIII (Oris) - Emperor Family Academy', 'Amarr');
        $this->flushAndClear();

        $locations = $this->repository()->getPersonalLocationsOfUser($this->reload($user));

        self::assertSame(
            [
                ['locationId' => self::AMARR_STATION_ID, 'locationName' => 'Amarr VIII (Oris) - Emperor Family Academy', 'systemName' => 'Amarr'],
                ['locationId' => self::JITA_STATION_ID, 'locationName' => 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'systemName' => 'Jita'],
            ],
            $locations,
        );
    }

    public function testAssetSafetyAndItsContentsDoNotMakeALocation(): void
    {
        $user = $this->createUser();
        $pilot = $this->createCharacter($user, 'Ilyra Castell');
        $this->assetAt($pilot, self::TRITANIUM, 100, self::JITA_STATION_ID, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Jita');
        $wrapItemId = $this->assetAt($pilot, self::ASSET_SAFETY_WRAP, 1, self::SAFETY_STATION_ID, 'Rens VI - Brutor Tribe Treasury', 'Rens', 'AssetSafety');
        $this->containedAsset($pilot, self::TRITANIUM, 200, $wrapItemId);
        $this->assetAt($pilot, self::PYERITE, 7, self::RENS_STATION_ID, 'Rens VI - Moon 8 - Brutor Tribe Treasury', 'Rens', 'AssetSafety');
        $this->flushAndClear();

        $locations = $this->repository()->getPersonalLocationsOfUser($this->reload($user));

        self::assertSame([self::JITA_STATION_ID], array_column($locations, 'locationId'));
    }

    public function testAShipWithCargoMooredAtAStationMakesThatStationALocation(): void
    {
        $user = $this->createUser();
        $pilot = $this->createCharacter($user, 'Ilyra Castell');
        $shipItemId = $this->assetAt($pilot, self::ISHTAR, 1, self::AMARR_STATION_ID, 'Amarr VIII (Oris) - Emperor Family Academy', 'Amarr', 'Hangar');
        $cargoContainerItemId = $this->containedAsset($pilot, self::STATION_CONTAINER, 1, $shipItemId);
        $this->containedAsset($pilot, self::TRITANIUM, 500, $cargoContainerItemId);
        $this->flushAndClear();

        $locations = $this->repository()->getPersonalLocationsOfUser($this->reload($user));

        self::assertSame(
            [['locationId' => self::AMARR_STATION_ID, 'locationName' => 'Amarr VIII (Oris) - Emperor Family Academy', 'systemName' => 'Amarr']],
            $locations,
        );
    }

    public function testCorporationAssetsAndAnotherUsersAssetsAreNotLocationsOfTheUser(): void
    {
        $user = $this->createUser();
        $pilot = $this->createCharacter($user, 'Ilyra Castell');
        $otherPilot = $this->createCharacter(null, 'Someone Else');
        $this->assetAt($pilot, self::TRITANIUM, 100, self::JITA_STATION_ID, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Jita');
        $this->assetAt($otherPilot, self::TRITANIUM, 9, self::RENS_STATION_ID, 'Rens VI - Moon 8 - Brutor Tribe Treasury', 'Rens');
        $this->em->persist(
            (new CachedAsset())
                ->setItemId(self::$nextItemId++)
                ->setTypeId(self::TRITANIUM)
                ->setQuantity(3)
                ->setLocationId(self::AMARR_STATION_ID)
                ->setLocationName('Amarr VIII (Oris) - Emperor Family Academy')
                ->setSolarSystemName('Amarr')
                ->setLocationType('station')
                ->setLocationFlag('CorpSAG2')
                ->setCorporationId(98_000_001)
                ->setIsCorporationAsset(true),
        );
        $this->flushAndClear();

        $locations = $this->repository()->getPersonalLocationsOfUser($this->reload($user));

        self::assertSame([self::JITA_STATION_ID], array_column($locations, 'locationId'));
    }

    private function assetAt(Character $character, int $typeId, int $quantity, int $stationId, string $stationName, string $systemName, string $locationFlag = 'Hangar'): int
    {
        $asset = $this->personalAsset($character, $typeId, $quantity)
            ->setLocationId($stationId)
            ->setLocationName($stationName)
            ->setSolarSystemName($systemName)
            ->setLocationType('station')
            ->setLocationFlag($locationFlag);
        $this->em->persist($asset);

        return $asset->getItemId();
    }

    private function containedAsset(Character $character, int $typeId, int $quantity, int $parentItemId): int
    {
        $asset = $this->personalAsset($character, $typeId, $quantity)
            ->setLocationId($parentItemId)
            ->setLocationName('Unresolved container')
            ->setLocationType('item')
            ->setLocationFlag('Unlocked');
        $this->em->persist($asset);

        return $asset->getItemId();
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

    private function repository(): CachedAssetRepository
    {
        return self::getContainer()->get(CachedAssetRepository::class);
    }

    private function reload(User $user): User
    {
        return $this->em->find(User::class, $user->getId());
    }
}
