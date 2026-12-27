<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1828')]
final class CachedAssetRepositoryContainerRootLocationTest extends IntegrationTestCase
{
    private const int TRITANIUM = 34;
    private const int STATION_CONTAINER = 17_366;
    private const int JITA_STATION_ID = 60_003_760;
    private const string JITA_STATION_NAME = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';
    private const int PLAYER_STRUCTURE_ID = 1_035_466_617_946;
    private const string CONTAINER_NAME = 'Station Container';

    private static int $nextItemId = 1_041_828_000_001;

    public function testContainedAssetsAreAddedUpAtTheStationOfTheirOutermostContainer(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Ilyra Castell');
        $this->stationAsset($character, self::TRITANIUM, 100);
        $containerItemId = $this->stationAsset($character, self::STATION_CONTAINER, 1);
        $this->containedAsset($character, self::TRITANIUM, 5, $containerItemId);
        $subContainerItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $containerItemId);
        $this->containedAsset($character, self::TRITANIUM, 7, $subContainerItemId);
        $this->containedAsset($character, self::TRITANIUM, 3, self::PLAYER_STRUCTURE_ID);

        $locations = $this->locationsOf($user);

        self::assertSame([
            'total' => 115,
            'locations' => [
                $this->atJita(112),
                $this->atItem(self::PLAYER_STRUCTURE_ID, 3),
            ],
        ], $locations[self::TRITANIUM]);
        self::assertSame(['total' => 2, 'locations' => [$this->atJita(2)]], $locations[self::STATION_CONTAINER]);
    }

    public function testAContainerOfAnotherCharacterOfTheSameUserIsFollowed(): void
    {
        $user = $this->createUser();
        $containerItemId = $this->stationAsset($this->createCharacter($user, 'Ilyra Castell'), self::STATION_CONTAINER, 1);
        $this->containedAsset($this->createCharacter($user, 'Teo Varn'), self::TRITANIUM, 41, $containerItemId);

        self::assertSame(['total' => 41, 'locations' => [$this->atJita(41)]], $this->locationsOf($user)[self::TRITANIUM]);
    }

    public function testAContainerOfAnotherUserIsNotFollowed(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Ilyra Castell');
        $otherUserContainerItemId = $this->stationAsset($this->createCharacter(null, 'Someone Else'), self::STATION_CONTAINER, 1);
        $ownContainerItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $otherUserContainerItemId);
        $this->containedAsset($character, self::TRITANIUM, 23, $ownContainerItemId);

        self::assertSame(
            ['total' => 23, 'locations' => [$this->atItem($otherUserContainerItemId, 23)]],
            $this->locationsOf($user)[self::TRITANIUM],
        );
    }

    public function testTheClimbStopsAtTheMaximumContainerDepth(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Teo Varn');
        $outermostContainerItemId = $this->stationAsset($character, self::STATION_CONTAINER, 1);
        $parentItemId = $outermostContainerItemId;
        for ($level = 1; $level < CachedAssetRepository::MAX_CONTAINER_DEPTH; ++$level) {
            $parentItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $parentItemId);
        }
        $this->containedAsset($character, self::TRITANIUM, 13, $parentItemId);
        $deepestContainerItemId = $this->containedAsset($character, self::STATION_CONTAINER, 1, $parentItemId);
        $this->containedAsset($character, self::TRITANIUM, 11, $deepestContainerItemId);

        self::assertSame(
            ['total' => 24, 'locations' => [$this->atJita(13), $this->atItem($outermostContainerItemId, 11)]],
            $this->locationsOf($user)[self::TRITANIUM],
        );
    }

    public function testAssetsInACycleOfContainersAreCountedOnce(): void
    {
        $user = $this->createUser();
        $character = $this->createCharacter($user, 'Teo Varn');
        $firstContainerItemId = self::$nextItemId++;
        $secondContainerItemId = self::$nextItemId++;
        $this->containedAsset($character, self::STATION_CONTAINER, 1, $secondContainerItemId, $firstContainerItemId);
        $this->containedAsset($character, self::STATION_CONTAINER, 1, $firstContainerItemId, $secondContainerItemId);
        $this->containedAsset($character, self::TRITANIUM, 29, $firstContainerItemId);

        $tritanium = $this->locationsOf($user)[self::TRITANIUM];

        self::assertSame(29, $tritanium['total']);
        self::assertCount(1, $tritanium['locations']);
        self::assertSame(29, $tritanium['locations'][0]['quantity']);
        self::assertContains($tritanium['locations'][0]['locationId'], [$firstContainerItemId, $secondContainerItemId]);
    }

    private function atJita(int $quantity): array
    {
        return ['locationId' => self::JITA_STATION_ID, 'locationName' => self::JITA_STATION_NAME, 'systemName' => 'Jita', 'quantity' => $quantity];
    }

    private function atItem(int $locationId, int $quantity): array
    {
        return ['locationId' => $locationId, 'locationName' => self::CONTAINER_NAME, 'systemName' => null, 'quantity' => $quantity];
    }

    private function locationsOf(User $user): array
    {
        $this->flushAndClear();

        return self::getContainer()->get(CachedAssetRepository::class)
            ->getQuantitiesByUserWithLocations($this->em->find(User::class, $user->getId()));
    }

    private function stationAsset(Character $character, int $typeId, int $quantity): int
    {
        return $this->persistAsset(
            $this->personalAsset($character, $typeId, $quantity, self::$nextItemId++)
                ->setLocationId(self::JITA_STATION_ID)
                ->setLocationName(self::JITA_STATION_NAME)
                ->setSolarSystemName('Jita')
                ->setLocationType('station')
                ->setLocationFlag('Hangar'),
        );
    }

    private function containedAsset(Character $character, int $typeId, int $quantity, int $parentItemId, ?int $itemId = null): int
    {
        return $this->persistAsset(
            $this->personalAsset($character, $typeId, $quantity, $itemId ?? self::$nextItemId++)
                ->setLocationId($parentItemId)
                ->setLocationName(self::CONTAINER_NAME)
                ->setLocationType('item')
                ->setLocationFlag('Unlocked'),
        );
    }

    private function personalAsset(Character $character, int $typeId, int $quantity, int $itemId): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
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
}
