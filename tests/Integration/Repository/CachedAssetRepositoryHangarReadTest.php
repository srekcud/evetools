<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2047')]
final class CachedAssetRepositoryHangarReadTest extends IntegrationTestCase
{
    private const int CORPORATION_ID = 98_000_001;
    private const int JITA_STATION_ID = 60_003_760;
    private const int NAMED_CONTAINER_ITEM_ID = 1_050_000_000_001;
    private const int PLAIN_ITEM_ID = 1_050_000_000_002;
    private const int ARMOURY_ITEM_ID = 1_050_000_000_003;

    private CachedAssetRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CachedAssetRepository::class);

        $this->em->persist((new CachedAsset())
            ->setItemId(self::NAMED_CONTAINER_ITEM_ID)
            ->setTypeId(17_366)
            ->setTypeName('Station Container')
            ->setQuantity(1)
            ->setLocationId(self::JITA_STATION_ID)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('station')
            ->setLocationFlag('CorpSAG1')
            ->setDivisionName('Production Stock')
            ->setSolarSystemId(30_000_142)
            ->setSolarSystemName('Jita')
            ->setItemName('Stock alpha')
            ->setIsSingleton(true)
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true)
            ->setLocationOwnerCorporationId(self::CORPORATION_ID)
            ->setCachedAt(new \DateTimeImmutable('2026-12-30 08:15:42')));
        $this->em->persist((new CachedAsset())
            ->setItemId(self::PLAIN_ITEM_ID)
            ->setTypeId(34)
            ->setTypeName(null)
            ->setQuantity(1_500_000)
            ->setLocationId(self::JITA_STATION_ID)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('station')
            ->setLocationFlag('CorpSAG1')
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true)
            ->setCachedAt(new \DateTimeImmutable('2026-12-30 08:15:42')));
        $this->em->persist((new CachedAsset())
            ->setItemId(self::ARMOURY_ITEM_ID)
            ->setTypeId(587)
            ->setTypeName('Rifter')
            ->setQuantity(1)
            ->setLocationId(self::JITA_STATION_ID)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('station')
            ->setLocationFlag('CorpSAG2')
            ->setDivisionName('Armoury')
            ->setCorporationId(self::CORPORATION_ID)
            ->setIsCorporationAsset(true)
            ->setCachedAt(new \DateTimeImmutable('2026-12-30 08:15:42')));
        $this->flushAndClear();
    }

    public function testTheHangarReadCarriesEveryColumnOfTheStoredAsset(): void
    {
        $hangar = $this->hangarByItemId($this->repository->findByCorporationAndDivisions(self::CORPORATION_ID, [1, 2]));
        $this->em->clear();

        self::assertCount(3, $hangar);
        foreach ($hangar as $itemId => $read) {
            $stored = $this->em->getRepository(CachedAsset::class)->findOneBy(['itemId' => $itemId]);
            self::assertInstanceOf(CachedAsset::class, $stored);
            self::assertEquals($this->propertiesOf($stored), $this->propertiesOf($read), "item {$itemId}");
        }
    }

    public function testTheNamedDivisionHangarReadCarriesEveryColumnOfTheStoredAsset(): void
    {
        $hangar = $this->hangarByItemId($this->repository->findByCorporationDivisionNameAndFlags(self::CORPORATION_ID, 'Production Stock', [1, 2]));
        $this->em->clear();

        self::assertSame([self::NAMED_CONTAINER_ITEM_ID], array_keys($hangar));
        $stored = $this->em->getRepository(CachedAsset::class)->findOneBy(['itemId' => self::NAMED_CONTAINER_ITEM_ID]);
        self::assertInstanceOf(CachedAsset::class, $stored);
        self::assertEquals($this->propertiesOf($stored), $this->propertiesOf($hangar[self::NAMED_CONTAINER_ITEM_ID]));
    }

    public function testTheHangarReadKeepsTheLocationThenTypeNameOrder(): void
    {
        $assets = $this->repository->findByCorporationAndDivisions(self::CORPORATION_ID, [1, 2]);

        self::assertSame(
            [self::ARMOURY_ITEM_ID, self::NAMED_CONTAINER_ITEM_ID, self::PLAIN_ITEM_ID],
            array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets),
        );
    }

    public function testTheHangarReadLeavesNoAssetInTheUnitOfWork(): void
    {
        $assets = [
            ...$this->repository->findByCorporationAndDivisions(self::CORPORATION_ID, [1, 2]),
            ...$this->repository->findByCorporationDivisionNameAndFlags(self::CORPORATION_ID, 'Production Stock', [1, 2]),
        ];

        self::assertNotSame([], $assets);
        foreach ($assets as $asset) {
            self::assertFalse($this->em->contains($asset), 'item '.$asset->getItemId());
        }
    }

    public function testEditingAnAssetOfTheHangarReadWritesNothingOnFlush(): void
    {
        $assets = $this->repository->findByCorporationAndDivisions(self::CORPORATION_ID, [1, 2]);
        foreach ($assets as $asset) {
            $asset->setQuantity(7);
        }
        $this->em->flush();
        $this->em->clear();

        $quantities = array_map(
            static fn (CachedAsset $asset): int => $asset->getQuantity(),
            $this->repository->findByCorporationAndDivisions(self::CORPORATION_ID, [1, 2]),
        );
        self::assertSame([1, 1, 1_500_000], $quantities);
    }

    /**
     * @param CachedAsset[] $assets
     * @return array<int, CachedAsset>
     */
    private function hangarByItemId(array $assets): array
    {
        $byItemId = [];
        foreach ($assets as $asset) {
            $byItemId[$asset->getItemId()] = $asset;
        }

        return $byItemId;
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
