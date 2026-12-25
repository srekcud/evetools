<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedAsset;
use App\Repository\CachedAssetRepository;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1569')]
final class CachedAssetRepositoryNamedAssetsTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const int CORPORATION_ID = 98_156_901;
    private const int OTHER_CORPORATION_ID = 98_156_902;
    private const int OFFICE_ITEM_ID = 1_156_900_000_001;
    private const int STATION_CONTAINER_TYPE_ID = 17_366;
    private const int TRITANIUM_TYPE_ID = 34;
    private const string NAME_INDEX = 'idx_cached_assets_corporation_item_name_key';

    private static int $nextItemId = 1_156_900_000_100;

    private CachedAssetRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CachedAssetRepository::class);
    }

    public function testKeyMatchesTheStoredNameWhateverItsCaseAndItsBorderWhitespace(): void
    {
        $padded = $this->namedContainer(self::CORPORATION_ID, "\t Mag Alpha \n");
        $upperCase = $this->namedContainer(self::CORPORATION_ID, 'MAG ALPHA');
        $this->namedContainer(self::CORPORATION_ID, 'Mag Beta');
        $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha Extra');
        $this->flushAndClear();

        $found = $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['mag alpha']);

        self::assertEqualsCanonicalizing([$padded, $upperCase], $this->itemIdsOf($found));
    }

    public function testSeveralKeysReturnTheContainersOfEachKey(): void
    {
        $alpha = $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $beta = $this->namedContainer(self::CORPORATION_ID, 'MAG BETA');
        $this->namedContainer(self::CORPORATION_ID, 'Mag Gamma');
        $this->flushAndClear();

        $found = $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['mag alpha', 'mag beta']);

        self::assertEqualsCanonicalizing([$alpha, $beta], $this->itemIdsOf($found));
    }

    public function testPersonalAssetAndAssetOfAnotherCorporationWithTheSameNameAreIgnored(): void
    {
        $corporationContainer = $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $this->namedContainer(self::OTHER_CORPORATION_ID, 'Mag Alpha');
        $this->em->persist($this->asset(self::CORPORATION_ID, 'Mag Alpha')->setIsCorporationAsset(false));
        $this->flushAndClear();

        $found = $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['mag alpha']);

        self::assertSame([$corporationContainer], $this->itemIdsOf($found));
    }

    public function testAssetWithoutNameIsNeverReturned(): void
    {
        $this->em->persist($this->asset(self::CORPORATION_ID, null));
        $this->flushAndClear();

        self::assertSame([], $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['']));
    }

    public function testWithoutKeyNoQueryIsSentAndNothingIsReturned(): void
    {
        $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $this->flushAndClear();

        $found = [];
        $queries = $this->sqlExecutedDuring(function () use (&$found): void {
            $found = $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, []);
        });

        self::assertSame([], $found);
        self::assertSame([], $queries);
    }

    public function testNamedReadReturnsTheContainerThroughTheNameIndexWhenSequentialScansAreOff(): void
    {
        $connection = $this->em->getConnection();
        $this->fillTheCorporationHangarWithNoise();
        $connection->executeStatement('SET LOCAL enable_seqscan = off');

        $plan = implode("\n", $connection->fetchFirstColumn(
            "EXPLAIN SELECT item_id FROM cached_assets WHERE corporation_id = 98156901 AND is_corporation_asset = true AND item_name IS NOT NULL AND LOWER(BTRIM(item_name, E' \\t\\n\\r\\x0B')) IN ('mag alpha')",
        ));

        self::assertStringContainsString(self::NAME_INDEX, $plan);
    }

    public function testNamesBorderedByCarriageReturnAndVerticalTabAreFound(): void
    {
        $carriageReturn = $this->namedContainer(self::CORPORATION_ID, "\rMag Alpha\r");
        $verticalTab = $this->namedContainer(self::CORPORATION_ID, "\x0BMag Alpha\x0B");
        $mixed = $this->namedContainer(self::CORPORATION_ID, " \r\x0B\tMAG ALPHA\n\x0B ");
        $this->namedContainer(self::CORPORATION_ID, "Mag\rAlpha");
        $this->flushAndClear();

        $found = $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['mag alpha']);

        self::assertEqualsCanonicalizing([$carriageReturn, $verticalTab, $mixed], $this->itemIdsOf($found));
    }

    public function testQueryProducedByTheRepositoryForSeveralKeysUsesTheNameIndexOnARealisticHangar(): void
    {
        $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $this->flushAndClear();
        $connection = $this->em->getConnection();
        $this->fillTheCorporationHangarWithNoise();
        $queries = $this->sqlExecutedDuring(fn () => $this->repository->findCorporationAssetsNamed(self::CORPORATION_ID, ['mag alpha', 'mag beta']));
        $named = $this->queriesMatching($queries, '/cached_assets.*btrim/is');
        self::assertCount(1, $named);

        $plan = implode("\n", $connection->fetchFirstColumn('EXPLAIN '.$named[0], [self::CORPORATION_ID, 'mag alpha', 'mag beta']));

        self::assertStringContainsString(self::NAME_INDEX, $plan);
    }

    public function testContentsStopAtTheRequestedDepth(): void
    {
        $root = $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $levelOne = $this->contentOf($root, 'Level One');
        $levelTwo = $this->contentOf($levelOne, 'Level Two');
        $levelThree = $this->contentOf($levelTwo, 'Level Three');
        $this->contentOf($levelThree, 'Level Four');
        $this->flushAndClear();

        $twoLevels = $this->repository->findContentsOfContainers(self::CORPORATION_ID, [$root], 2);

        self::assertEqualsCanonicalizing([$levelOne, $levelTwo], $this->itemIdsOf($twoLevels));
    }

    public function testContentsStopAtFiveLevelsWhenNoDepthIsGiven(): void
    {
        $root = $this->namedContainer(self::CORPORATION_ID, 'Mag Alpha');
        $parent = $root;
        $levels = [];
        for ($level = 1; $level <= 6; ++$level) {
            $parent = $this->contentOf($parent, 'Level '.$level);
            $levels[] = $parent;
        }
        $this->flushAndClear();

        $contents = $this->repository->findContentsOfContainers(self::CORPORATION_ID, [$root]);

        self::assertEqualsCanonicalizing(array_slice($levels, 0, CachedAssetRepository::MAX_CONTAINER_DEPTH), $this->itemIdsOf($contents));
    }

    private function fillTheCorporationHangarWithNoise(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement(
            "INSERT INTO cached_assets (id, item_id, type_id, quantity, location_id, location_name, location_type, location_flag, corporation_id, is_corporation_asset, cached_at, item_name)
             SELECT gen_random_uuid(), 1156900900000 + n, 17366, 1, 1156900000001, 'Jita', 'item', 'CorpSAG2', 98156901, true, now(), 'Noise ' || n FROM generate_series(1, 5000) AS n",
        );
        $connection->executeStatement('ANALYZE cached_assets');
    }

    private function namedContainer(int $corporationId, string $name): int
    {
        $asset = $this->asset($corporationId, $name)->setLocationId(self::OFFICE_ITEM_ID)->setLocationType('item')->setLocationFlag('CorpSAG2');
        $this->em->persist($asset);

        return $asset->getItemId();
    }

    private function contentOf(int $containerItemId, string $name): int
    {
        $asset = $this->asset(self::CORPORATION_ID, $name)->setLocationId($containerItemId)->setLocationType('item')->setLocationFlag('Unlocked');
        $this->em->persist($asset);

        return $asset->getItemId();
    }

    private function asset(int $corporationId, ?string $name): CachedAsset
    {
        return (new CachedAsset())
            ->setItemId(self::$nextItemId++)
            ->setTypeId(null === $name ? self::TRITANIUM_TYPE_ID : self::STATION_CONTAINER_TYPE_ID)
            ->setTypeName(null)
            ->setQuantity(1)
            ->setLocationId(self::OFFICE_ITEM_ID)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('item')
            ->setLocationFlag('CorpSAG2')
            ->setItemName($name)
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true);
    }

    private function itemIdsOf(array $assets): array
    {
        return array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $assets);
    }
}
