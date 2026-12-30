<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Character;
use App\Entity\OwnedBlueprint;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\User;
use App\Repository\OwnedBlueprintRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\ProjectProductionPlanning;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Uid\Uuid;

#[Group('issue-2070')]
final class OwnedBlueprintRepositoryBestUsesTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private const int CORPORATION_ID = 98_000_001;
    private const int OTHER_CORPORATION_ID = 98_207_002;
    private const int HULL_BLUEPRINT = 972_001;
    private const int HULL = 972_002;
    private const int FRIGATE_BLUEPRINT = 972_003;
    private const int FRIGATE = 972_004;
    private const int MANUFACTURING = 1;
    private const int COPY = -2;
    private const int ORIGINAL = -1;
    private const string OWNED_BLUEPRINTS_TABLE = '/owned_blueprints/';

    private OwnedBlueprintRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(OwnedBlueprintRepository::class);
    }

    public function testKeepsOneRowPerTypeWithTheHighestEfficienciesThenTheOriginalThenTheLowestItemIdAcrossTheCharacters(): void
    {
        $user = $this->createUser();
        $aria = $this->createCharacter($user, 'Aria Solberg');
        $brann = $this->createCharacter($user, 'Brann Holt');
        $this->persistBlueprint(3_001, self::HULL_BLUEPRINT, self::ORIGINAL, 5, 10, $aria);
        $this->persistBlueprint(3_002, self::HULL_BLUEPRINT, self::COPY, 8, 16, $brann);
        $this->persistBlueprint(3_003, self::FRIGATE_BLUEPRINT, self::COPY, 4, 8, $aria);
        $this->persistBlueprint(3_004, self::FRIGATE_BLUEPRINT, self::ORIGINAL, 4, 8, $brann);
        $this->persistBlueprint(3_006, self::FRIGATE_BLUEPRINT, self::ORIGINAL, 4, 8, $aria);
        $this->flushAndClear();

        $rows = $this->indexedByType($this->repository->findBestUsesByCharacters($this->charactersOf($user)));

        self::assertSame([self::HULL_BLUEPRINT, self::FRIGATE_BLUEPRINT], array_keys($rows));
        self::assertSame([8, 16, false, $brann->getEveCharacterId()], $this->efficiencyOf($rows[self::HULL_BLUEPRINT]));
        self::assertSame([4, 8, true, $brann->getEveCharacterId()], $this->efficiencyOf($rows[self::FRIGATE_BLUEPRINT]));
    }

    public function testIgnoresTheBlueprintsOfCharactersOutsideTheGivenOnesAndOfCorporations(): void
    {
        $user = $this->createUser();
        $aria = $this->createCharacter($user, 'Aria Solberg');
        $stranger = $this->createCharacter(null, 'Cale Voss');
        $this->persistBlueprint(3_011, self::HULL_BLUEPRINT, self::ORIGINAL, 9, 18, $stranger);
        $this->persistBlueprint(3_012, self::HULL_BLUEPRINT, self::ORIGINAL, 9, 18, null, self::CORPORATION_ID, 1);
        $this->persistBlueprint(3_013, self::FRIGATE_BLUEPRINT, self::ORIGINAL, 1, 2, $aria);
        $this->flushAndClear();

        $rows = $this->repository->findBestUsesByCharacters($this->charactersOf($user));

        self::assertSame([self::FRIGATE_BLUEPRINT], array_keys($this->indexedByType($rows)));
        self::assertSame([], $this->repository->findBestUsesByCharacters([]));
    }

    public function testKeepsOneRowPerTypeAndDivisionOfTheCorporationOnly(): void
    {
        $this->persistBlueprint(3_021, self::HULL_BLUEPRINT, self::ORIGINAL, 2, 4, null, self::CORPORATION_ID, 1);
        $this->persistBlueprint(3_022, self::HULL_BLUEPRINT, self::COPY, 6, 12, null, self::CORPORATION_ID, 1);
        $this->persistBlueprint(3_023, self::HULL_BLUEPRINT, self::ORIGINAL, 1, 2, null, self::CORPORATION_ID, 3);
        $this->persistBlueprint(3_024, self::HULL_BLUEPRINT, self::ORIGINAL, 7, 14, null, self::CORPORATION_ID, null);
        $this->persistBlueprint(3_025, self::HULL_BLUEPRINT, self::ORIGINAL, 9, 18, null, self::OTHER_CORPORATION_ID, 1);
        $this->flushAndClear();

        $rows = $this->repository->findBestUsesByCorporationId(self::CORPORATION_ID);

        self::assertSame(
            [[self::HULL_BLUEPRINT, 1, 6, 12, false], [self::HULL_BLUEPRINT, 3, 1, 2, true], [self::HULL_BLUEPRINT, null, 7, 14, true]],
            array_map(static fn (array $row): array => [$row['typeId'], $row['divisionNumber'], $row['materialEfficiency'], $row['timeEfficiency'], $row['original']], $this->sortedByDivision($rows)),
        );
    }

    public function testListsTheTypesHoldingAnOriginalWithoutCountingCopies(): void
    {
        $user = $this->createUser();
        $aria = $this->createCharacter($user, 'Aria Solberg');
        $this->persistBlueprint(3_031, self::HULL_BLUEPRINT, self::COPY, 8, 16, $aria);
        $this->persistBlueprint(3_032, self::FRIGATE_BLUEPRINT, 2, 4, 8, $aria);
        $this->persistBlueprint(3_033, self::HULL_BLUEPRINT, self::COPY, 8, 16, null, self::CORPORATION_ID, 2);
        $this->persistBlueprint(3_034, self::FRIGATE_BLUEPRINT, self::ORIGINAL, 1, 2, null, self::CORPORATION_ID, 2);
        $this->persistBlueprint(3_035, self::FRIGATE_BLUEPRINT, self::ORIGINAL, 1, 2, null, self::CORPORATION_ID, 2);
        $this->flushAndClear();

        self::assertSame([self::FRIGATE_BLUEPRINT], $this->repository->findOriginalTypeIdsByCharacters($this->charactersOf($user)));
        self::assertSame([['typeId' => self::FRIGATE_BLUEPRINT, 'divisionNumber' => 2]], $this->repository->findOriginalTypeIdsByCorporationId(self::CORPORATION_ID));
    }

    public function testReadsTheBestUsesWithTheSameQueriesWhateverTheNumberOfBlueprints(): void
    {
        $userId = $this->createMainUser()->getId();
        $few = $this->queriesReadingBestUsesOf($userId, 2);
        $many = $this->queriesReadingBestUsesOf($userId, 60);

        self::assertSame(count($few), count($many));
        self::assertCount(4, $this->queriesMatching($many, self::OWNED_BLUEPRINTS_TABLE));
    }

    public function testHydratesNoBlueprintToReadTheBestUsesAndTheOriginalTypes(): void
    {
        $user = $this->createMainUser();
        $this->seedBlueprints($user, 30);
        $this->flushAndClear();
        $user = $this->em->find(User::class, $user->getId());
        $finder = self::getContainer()->get(OriginalBlueprintFinder::class);

        $uses = $finder->bestUsesOwnedBy($user);
        $originalTypeIds = $finder->typeIdsOwnedBy($user);

        self::assertSame([self::HULL_BLUEPRINT, self::FRIGATE_BLUEPRINT], array_keys($uses));
        self::assertSame([self::HULL_BLUEPRINT, self::FRIGATE_BLUEPRINT], $originalTypeIds);
        self::assertSame([], $this->em->getUnitOfWork()->getIdentityMap()[OwnedBlueprint::class] ?? []);
    }

    public function testTheBlueprintsOfAProductionPlanOwnerAreReadOncePerReadScope(): void
    {
        $user = $this->createMainUser();
        $this->seedBlueprints($user, 5);
        $this->em->persist((new IndustryActivityProduct())->setTypeId(self::HULL_BLUEPRINT)->setActivityId(self::MANUFACTURING)->setProductTypeId(self::HULL)->setQuantity(1));
        $this->em->persist((new IndustryActivityProduct())->setTypeId(self::FRIGATE_BLUEPRINT)->setActivityId(self::MANUFACTURING)->setProductTypeId(self::FRIGATE)->setQuantity(1));
        $this->flushAndClear();
        $user = $this->em->find(User::class, $user->getId());
        $planning = self::getContainer()->get(ProjectProductionPlanning::class);
        $memory = self::getContainer()->get(ReadScopeMemory::class);
        $products = [];

        $queries = $this->sqlExecutedDuring(function () use ($memory, $planning, $user, &$products): void {
            $memory->within(function () use ($planning, $user, &$products): void {
                $products = array_keys($planning->ownedBlueprintsOf($user));
                $planning->ownedBlueprintsOf($user);
                $planning->ownedBlueprintsOf($user);
            });
        });

        sort($products);
        self::assertSame([self::HULL, self::FRIGATE], $products);
        self::assertCount(2, $this->queriesMatching($queries, self::OWNED_BLUEPRINTS_TABLE));
        self::assertCount(1, $this->queriesMatching($queries, '/sde_industry_activity_products/'));
    }

    /** @return list<string> */
    private function queriesReadingBestUsesOf(Uuid $userId, int $blueprintCount): array
    {
        $this->seedBlueprints($this->em->find(User::class, $userId), $blueprintCount);
        $this->flushAndClear();
        $user = $this->em->find(User::class, $userId);
        $finder = self::getContainer()->get(OriginalBlueprintFinder::class);

        return $this->sqlExecutedDuring(static function () use ($finder, $user): void {
            $finder->bestUsesOwnedBy($user);
            $finder->typeIdsOwnedBy($user);
        });
    }

    private function createMainUser(): User
    {
        $user = $this->createUser();
        $user->setMainCharacter($this->createCharacter($user, 'Aria Solberg'));
        $this->em->flush();

        return $user;
    }

    private function seedBlueprints(User $user, int $count): void
    {
        $character = $user->getMainCharacter();
        $nextItemId = 4_000_000 + $count * 10;
        for ($index = 0; $index < $count; ++$index) {
            $typeId = 0 === $index % 2 ? self::HULL_BLUEPRINT : self::FRIGATE_BLUEPRINT;
            $this->persistBlueprint($nextItemId++, $typeId, self::ORIGINAL, $index % 11, 2 * ($index % 11), $character);
            $this->persistBlueprint($nextItemId++, $typeId, self::ORIGINAL, $index % 11, 2 * ($index % 11), null, self::CORPORATION_ID, 1 + $index % 7);
        }
    }

    /** @return list<Character> */
    private function charactersOf(User $user): array
    {
        return $this->em->find(User::class, $user->getId())->getCharacters()->getValues();
    }

    private function persistBlueprint(int $itemId, int $typeId, int $quantity, int $materialEfficiency, int $timeEfficiency, ?Character $character, ?int $corporationId = null, ?int $divisionNumber = null): void
    {
        $this->em->persist(
            (new OwnedBlueprint())
                ->setItemId($itemId)
                ->setTypeId($typeId)
                ->setLocationId(60_003_760)
                ->setLocationFlag(null === $corporationId ? 'Hangar' : 'CorpSAG1')
                ->setQuantity($quantity)
                ->setRuns(self::COPY === $quantity ? 12 : -1)
                ->setMaterialEfficiency($materialEfficiency)
                ->setTimeEfficiency($timeEfficiency)
                ->setCharacter($character)
                ->setCorporationId($corporationId)
                ->setDivisionNumber($divisionNumber)
                ->setSyncedAt(new \DateTimeImmutable('2026-11-07 02:00:00')),
        );
    }

    /**
     * @param list<array{typeId: int}> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    private function indexedByType(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$row['typeId']] = $row;
        }
        ksort($indexed);

        return $indexed;
    }

    /** @return array{int, int, bool, int} */
    private function efficiencyOf(array $row): array
    {
        return [$row['materialEfficiency'], $row['timeEfficiency'], $row['original'], $row['researcherEveCharacterId']];
    }

    /**
     * @param list<array{divisionNumber: int|null}> $rows
     *
     * @return list<array{divisionNumber: int|null}>
     */
    private function sortedByDivision(array $rows): array
    {
        usort($rows, static fn (array $left, array $right): int => ($left['divisionNumber'] ?? PHP_INT_MAX) <=> ($right['divisionNumber'] ?? PHP_INT_MAX));

        return $rows;
    }
}
