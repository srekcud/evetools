<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1786')]
final class CachedAssetRepositoryPersonalOfCharactersTest extends IntegrationTestCase
{
    private const int CORPORATION_ID = 98_178_601;
    private const int PILOT_CONTAINER_ITEM_ID = 1_178_600_000_001;
    private const int COLLEAGUE_CONTAINER_ITEM_ID = 1_178_600_000_002;
    private const int CORPORATION_CONTAINER_ITEM_ID = 1_178_600_000_003;
    private const int UNREQUESTED_ITEM_ID = 1_178_600_000_004;
    private const int PILOT_STRUCTURE_ID = 1_178_600_100_001;
    private const int COLLEAGUE_STRUCTURE_ID = 1_178_600_100_002;
    private const int CORPORATION_STRUCTURE_ID = 1_178_600_100_003;
    private const int UNREQUESTED_STRUCTURE_ID = 1_178_600_100_004;
    private const string PILOT_STRUCTURE_NAME = 'Generic Structure Hangar';
    private const string COLLEAGUE_STRUCTURE_NAME = 'Colleague Structure Hangar';

    private CachedAssetRepository $repository;
    private Character $pilot;
    private Character $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CachedAssetRepository::class);
        $this->pilot = $this->createCharacter(null, 'Generic Pilot');
        $this->colleague = $this->createCharacter(null, 'Generic Colleague');
    }

    public function testPersonalAssetsAreIndexedByCharacterThenItemIdAndOnlyOfTheRequestedCharacters(): void
    {
        $this->persistPersonal($this->pilot, self::PILOT_CONTAINER_ITEM_ID, self::PILOT_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->persistPersonal($this->colleague, self::COLLEAGUE_CONTAINER_ITEM_ID, self::COLLEAGUE_STRUCTURE_ID, self::COLLEAGUE_STRUCTURE_NAME);
        $this->flushAndClear();

        $found = $this->repository->findPersonalOfCharactersByItemIds(
            [$this->em->find(Character::class, $this->pilot->getId())],
            [self::PILOT_CONTAINER_ITEM_ID, self::COLLEAGUE_CONTAINER_ITEM_ID],
        );

        self::assertSame([$this->pilot->getId()->toRfc4122()], array_keys($found));
        self::assertSame([self::PILOT_CONTAINER_ITEM_ID], array_keys($found[$this->pilot->getId()->toRfc4122()]));
    }

    public function testSeveralCharactersAreReadTogetherAndOnlyTheRequestedItemIdsAreReturned(): void
    {
        $this->persistPersonal($this->pilot, self::PILOT_CONTAINER_ITEM_ID, self::PILOT_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->persistPersonal($this->colleague, self::COLLEAGUE_CONTAINER_ITEM_ID, self::COLLEAGUE_STRUCTURE_ID, self::COLLEAGUE_STRUCTURE_NAME);
        $this->persistPersonal($this->pilot, self::UNREQUESTED_ITEM_ID, self::UNREQUESTED_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->flushAndClear();

        $found = $this->repository->findPersonalOfCharactersByItemIds(
            [$this->em->find(Character::class, $this->pilot->getId()), $this->em->find(Character::class, $this->colleague->getId())],
            [self::PILOT_CONTAINER_ITEM_ID, self::COLLEAGUE_CONTAINER_ITEM_ID],
        );

        self::assertSame([self::PILOT_CONTAINER_ITEM_ID], array_keys($found[$this->pilot->getId()->toRfc4122()]));
        self::assertSame([self::COLLEAGUE_CONTAINER_ITEM_ID], array_keys($found[$this->colleague->getId()->toRfc4122()]));
    }

    public function testCorporationAssetIsNeverReturnedAsAPersonalAsset(): void
    {
        $this->em->persist($this->asset(self::CORPORATION_CONTAINER_ITEM_ID, self::CORPORATION_STRUCTURE_ID, 'Corporation Structure Hangar')
            ->setCharacter($this->pilot)
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true));
        $this->flushAndClear();

        $pilot = $this->em->find(Character::class, $this->pilot->getId());

        self::assertSame([], $this->repository->findPersonalOfCharactersByItemIds([$pilot], [self::CORPORATION_CONTAINER_ITEM_ID]));
        self::assertSame([], $this->repository->findPersonalLocationNamesOfCharacters([$pilot], [self::CORPORATION_STRUCTURE_ID]));
    }

    public function testWithoutCharacterOrItemIdNothingIsReturned(): void
    {
        $this->persistPersonal($this->pilot, self::PILOT_CONTAINER_ITEM_ID, self::PILOT_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->flushAndClear();

        $pilot = $this->em->find(Character::class, $this->pilot->getId());

        self::assertSame([], $this->repository->findPersonalOfCharactersByItemIds([], [self::PILOT_CONTAINER_ITEM_ID]));
        self::assertSame([], $this->repository->findPersonalOfCharactersByItemIds([$pilot], []));
        self::assertSame([], $this->repository->findPersonalLocationNamesOfCharacters([], [self::PILOT_STRUCTURE_ID]));
        self::assertSame([], $this->repository->findPersonalLocationNamesOfCharacters([$pilot], []));
    }

    public function testLocationNamesAreIndexedByCharacterThenLocationIdWithOneNamePerLocation(): void
    {
        $this->persistPersonal($this->pilot, self::PILOT_CONTAINER_ITEM_ID, self::PILOT_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->persistPersonal($this->pilot, self::UNREQUESTED_ITEM_ID, self::PILOT_STRUCTURE_ID, self::PILOT_STRUCTURE_NAME);
        $this->persistPersonal($this->pilot, self::UNREQUESTED_ITEM_ID + 1, self::UNREQUESTED_STRUCTURE_ID, 'Unrequested Hangar');
        $this->persistPersonal($this->colleague, self::COLLEAGUE_CONTAINER_ITEM_ID, self::COLLEAGUE_STRUCTURE_ID, self::COLLEAGUE_STRUCTURE_NAME);
        $this->flushAndClear();

        $found = $this->repository->findPersonalLocationNamesOfCharacters(
            [$this->em->find(Character::class, $this->pilot->getId())],
            [self::PILOT_STRUCTURE_ID, self::COLLEAGUE_STRUCTURE_ID],
        );

        self::assertSame(
            [$this->pilot->getId()->toRfc4122() => [self::PILOT_STRUCTURE_ID => self::PILOT_STRUCTURE_NAME]],
            $found,
        );
    }

    private function persistPersonal(Character $character, int $itemId, int $locationId, string $locationName): void
    {
        $this->em->persist($this->asset($itemId, $locationId, $locationName)->setCharacter($character));
    }

    private function asset(int $itemId, int $locationId, string $locationName): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId(17_366)
            ->setTypeName('Station Container')
            ->setQuantity(1)
            ->setLocationId($locationId)
            ->setLocationName($locationName)
            ->setLocationType('item')
            ->setLocationFlag('Hangar')
            ->setIsCorporationAsset(false);
    }
}
