<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2300')]
final class CachedAssetRepositoryContentsReadTest extends IntegrationTestCase
{
    private const int CORPORATION_ID = 98_230_001;
    private const int OTHER_CORPORATION_ID = 98_230_002;
    private const int OFFICE_ITEM_ID = 1_230_000_000_000;
    private const int CONTAINER_ITEM_ID = 1_230_000_000_001;
    private const int NESTED_CONTAINER_ITEM_ID = 1_230_000_000_002;
    private const int DEEP_CONTAINER_ITEM_ID = 1_230_000_000_003;
    private const int TRITANIUM_ITEM_ID = 1_230_000_000_010;
    private const int PYERITE_ITEM_ID = 1_230_000_000_011;
    private const int MEXALLON_ITEM_ID = 1_230_000_000_012;
    private const int DEEP_ITEM_ID = 1_230_000_000_013;
    private const int OTHER_CORPORATION_ITEM_ID = 1_230_000_000_020;
    private const int PERSONAL_ITEM_ID = 1_230_000_000_021;
    private const int SHIP_ITEM_ID = 1_230_000_000_022;
    private const int SECURE_CONTAINER_TYPE_ID = 17_366;

    private CachedAssetRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CachedAssetRepository::class);

        $this->persistAsset(self::CONTAINER_ITEM_ID, self::SECURE_CONTAINER_TYPE_ID, 'Secure Container', self::OFFICE_ITEM_ID, 'item', 'CorpSAG1', 'Stock alpha');
        $this->persistAsset(self::NESTED_CONTAINER_ITEM_ID, self::SECURE_CONTAINER_TYPE_ID, 'Secure Container', self::CONTAINER_ITEM_ID, 'item', 'Unlocked');
        $this->persistAsset(self::DEEP_CONTAINER_ITEM_ID, self::SECURE_CONTAINER_TYPE_ID, 'Secure Container', self::NESTED_CONTAINER_ITEM_ID, 'item', 'Unlocked');
        $this->persistAsset(self::TRITANIUM_ITEM_ID, 34, 'Tritanium', self::CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 1_500_000);
        $this->persistAsset(self::PYERITE_ITEM_ID, 35, 'Pyerite', self::NESTED_CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 800);
        $this->persistAsset(self::MEXALLON_ITEM_ID, 36, 'Mexallon', self::CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 40);
        $this->persistAsset(self::DEEP_ITEM_ID, 37, 'Isogen', self::DEEP_CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 5);
        $this->persistAsset(self::OTHER_CORPORATION_ITEM_ID, 34, 'Tritanium', self::CONTAINER_ITEM_ID, 'item', 'Unlocked', null, 9, self::OTHER_CORPORATION_ID);
        $this->persistAsset(self::SHIP_ITEM_ID, 587, 'Rifter', self::CONTAINER_ITEM_ID, 'station', 'Hangar');
        $this->em->persist((new CachedAsset())
            ->setItemId(self::PERSONAL_ITEM_ID)
            ->setTypeId(34)
            ->setTypeName('Tritanium')
            ->setQuantity(3)
            ->setLocationId(self::CONTAINER_ITEM_ID)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('item')
            ->setLocationFlag('Unlocked')
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(false)
            ->setCachedAt(new \DateTimeImmutable('2026-12-30 08:15:42')));
        $this->flushAndClear();
    }

    public function testTheContentsWalkEveryNestingLevelOfTheContainerInDepthThenTypeNameOrder(): void
    {
        $contents = $this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID]);

        self::assertSame(
            [self::MEXALLON_ITEM_ID, self::NESTED_CONTAINER_ITEM_ID, self::TRITANIUM_ITEM_ID, self::PYERITE_ITEM_ID, self::DEEP_CONTAINER_ITEM_ID, self::DEEP_ITEM_ID],
            $this->itemIdsOf($contents),
        );
    }

    public function testTheWalkStopsAfterTheRequestedNumberOfLevels(): void
    {
        self::assertSame([], $this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID], 0));
        self::assertSame(
            [self::MEXALLON_ITEM_ID, self::NESTED_CONTAINER_ITEM_ID, self::TRITANIUM_ITEM_ID],
            $this->itemIdsOf($this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID], 1)),
        );
        self::assertSame(
            [self::MEXALLON_ITEM_ID, self::NESTED_CONTAINER_ITEM_ID, self::TRITANIUM_ITEM_ID, self::PYERITE_ITEM_ID, self::DEEP_CONTAINER_ITEM_ID],
            $this->itemIdsOf($this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID], 2)),
        );
    }

    public function testNoContainerReadsNothing(): void
    {
        self::assertSame([], $this->repository->findContentsOfContainers(self::CORPORATION_ID, []));
    }

    public function testAssetsOfAnotherCorporationPersonalAssetsAndAssetsNotStoredInAContainerAreIgnored(): void
    {
        $itemIds = $this->itemIdsOf($this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID]));

        self::assertNotContains(self::OTHER_CORPORATION_ITEM_ID, $itemIds);
        self::assertNotContains(self::PERSONAL_ITEM_ID, $itemIds);
        self::assertNotContains(self::SHIP_ITEM_ID, $itemIds);
        self::assertSame([], $this->repository->findContentsOfContainers(self::OTHER_CORPORATION_ID, [self::NESTED_CONTAINER_ITEM_ID]));
    }

    public function testTheContentsCarryEveryColumnOfTheStoredAsset(): void
    {
        $contents = $this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID]);
        $this->em->clear();

        self::assertCount(6, $contents);
        foreach ($contents as $read) {
            $stored = $this->em->getRepository(CachedAsset::class)->findOneBy(['itemId' => $read->getItemId()]);
            self::assertInstanceOf(CachedAsset::class, $stored);
            self::assertEquals($this->propertiesOf($stored), $this->propertiesOf($read), 'item '.$read->getItemId());
        }
    }

    public function testTheContentsLeaveNoAssetInTheUnitOfWork(): void
    {
        $contents = $this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID]);

        self::assertNotSame([], $contents);
        foreach ($contents as $asset) {
            self::assertFalse($this->em->contains($asset), 'item '.$asset->getItemId());
        }
    }

    public function testEditingAnAssetOfTheContentsWritesNothingOnFlush(): void
    {
        foreach ($this->repository->findContentsOfContainers(self::CORPORATION_ID, [self::CONTAINER_ITEM_ID]) as $asset) {
            $asset->setQuantity(7);
        }
        $this->em->flush();
        $this->em->clear();

        $tritanium = $this->em->getRepository(CachedAsset::class)->findOneBy(['itemId' => self::TRITANIUM_ITEM_ID]);
        self::assertInstanceOf(CachedAsset::class, $tritanium);
        self::assertSame(1_500_000, $tritanium->getQuantity());
    }

    private function persistAsset(
        int $itemId,
        int $typeId,
        string $typeName,
        int $locationId,
        string $locationType,
        string $locationFlag,
        ?string $itemName = null,
        int $quantity = 1,
        int $corporationId = self::CORPORATION_ID,
    ): void {
        $this->em->persist((new CachedAsset())
            ->setItemId($itemId)
            ->setTypeId($typeId)
            ->setTypeName($typeName)
            ->setQuantity($quantity)
            ->setLocationId($locationId)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType($locationType)
            ->setLocationFlag($locationFlag)
            ->setDivisionName('CorpSAG1' === $locationFlag ? 'Production Stock' : null)
            ->setSolarSystemId(30_000_142)
            ->setSolarSystemName('Jita')
            ->setItemName($itemName)
            ->setIsSingleton(null === $itemName ? null : true)
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true)
            ->setLocationOwnerCorporationId($corporationId)
            ->setCachedAt(new \DateTimeImmutable('2026-12-30 08:15:42')));
    }

    /**
     * @param CachedAsset[] $assets
     * @return list<int>
     */
    private function itemIdsOf(array $assets): array
    {
        return array_values(array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets));
    }

    /**
     * @return array<string, mixed>
     */
    private function propertiesOf(CachedAsset $asset): array
    {
        $properties = [];
        foreach ((new \ReflectionClass(CachedAsset::class))->getProperties() as $property) {
            $properties[$property->getName()] = $property->getValue($asset);
        }

        return $properties;
    }
}
