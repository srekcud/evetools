<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Account;

use App\Dto\AssetQuantityChange;
use App\Entity\AssetSyncChange;
use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\CorpAssetVisibility;
use App\Entity\CorporationMiningExtraction;
use App\Entity\CorporationMiningSyncState;
use App\Entity\CorporationStructure;
use App\Entity\CorporationWalletDonation;
use App\Entity\Escalation;
use App\Entity\EveToken;
use App\Entity\IndustryStructureConfig;
use App\Entity\MiningEntry;
use App\Entity\MiningOperationRecurrence;
use App\Entity\MoonComposition;
use App\Entity\MoonObserverRecord;
use App\Entity\MoonRefineryFollow;
use App\Entity\MoonTaxRefinerySetting;
use App\Entity\MoonTaxStatement;
use App\Entity\MoonTaxSyncState;
use App\Entity\OwnedBlueprint;
use App\Entity\PveExpense;
use App\Entity\PveIncome;
use App\Entity\User;
use App\Entity\UserPveSettings;
use App\Enum\MiningOperationRecurrenceKind;
use App\Enum\PveIncomeType;
use App\Repository\CharacterRepository;
use App\Repository\UserRepository;
use App\Service\Account\AccountDeletionService;
use App\Service\Account\InactiveAccountPurger;
use App\Service\Account\InactiveAccountPurgeReport;
use App\Service\Account\OrphanedCorporationDataPurger;
use App\Service\Demo\DemoCast;
use App\Service\ESI\EveSsoTokenRevoker;
use App\Service\ESI\TokenManager;
use App\Service\Industry\Project\DerivedContributionService;
use App\Service\Industry\Project\LineReservationService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\NotificationDispatcher;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Messenger\MessageBus;

#[CoversClass(InactiveAccountPurger::class)]
#[Group('issue-1990')]
final class InactiveAccountPurgerTest extends IntegrationTestCase
{
    private const int UNCOVERED_CORPORATION_ID = 98_200_001;
    private const int COVERED_CORPORATION_ID = 98_200_002;
    private const int INVALID_TOKEN_CORPORATION_ID = 98_200_003;
    private const int INACTIVE_OWNER_CORPORATION_ID = 98_200_004;
    private const int TOKENLESS_CORPORATION_ID = 98_200_005;
    private const int PERSONAL_CORPORATION_ID = 98_100_001;

    private const array CORPORATION_ROW_ENTITIES = [
        CorpAssetVisibility::class,
        CorporationMiningExtraction::class,
        CorporationMiningSyncState::class,
        CorporationStructure::class,
        CorporationWalletDonation::class,
        MoonObserverRecord::class,
        MoonTaxRefinerySetting::class,
        MoonTaxStatement::class,
        MoonTaxSyncState::class,
        CachedAsset::class,
        AssetSyncChange::class,
        OwnedBlueprint::class,
    ];

    private const array PERSONAL_FAMILIES = [
        'CachedAsset' => [CachedAsset::class, 'character'],
        'AssetSyncChange' => [AssetSyncChange::class, 'character'],
        'OwnedBlueprint' => [OwnedBlueprint::class, 'character'],
        'MiningEntry' => [MiningEntry::class, 'user'],
        'MiningOperationRecurrence' => [MiningOperationRecurrence::class, 'owner'],
        'MoonRefineryFollow' => [MoonRefineryFollow::class, 'user'],
        'Escalation' => [Escalation::class, 'user'],
        'IndustryStructureConfig' => [IndustryStructureConfig::class, 'user'],
        'PveExpense' => [PveExpense::class, 'user'],
        'PveIncome' => [PveIncome::class, 'user'],
        'UserPveSettings' => [UserPveSettings::class, 'user'],
    ];

    public function testAccountWithoutLoginForSevenMonthsIsDeletedWhileOneLoggedInFiveMonthsAgoIsKept(): void
    {
        $sevenMonthsOld = $this->createAccount('Aldous Verrin', new \DateTimeImmutable('-7 months'));
        $fiveMonthsOld = $this->createAccount('Brisa Tolland', new \DateTimeImmutable('-5 months'));
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame([$this->idOf($sevenMonthsOld)], array_map(static fn ($account): string => $account->userId, $report->inactiveAccounts));
        self::assertSame(1, $report->deletedAccounts);
        self::assertSame(0, $report->failedAccounts);
        self::assertSame(0, $this->countUsers($this->idOf($sevenMonthsOld)));
        self::assertSame(1, $this->countUsers($this->idOf($fiveMonthsOld)));
    }

    public function testNeverLoggedInAccountIsJudgedOnItsCreationDate(): void
    {
        $createdSevenMonthsAgo = $this->createAccount('Corvin Halsey', null);
        $this->forceCreatedAt($createdSevenMonthsAgo, new \DateTimeImmutable('-7 months'));
        $createdYesterday = $this->createAccount('Dessa Quill', null);
        $this->forceCreatedAt($createdYesterday, new \DateTimeImmutable('-1 day'));
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame([$this->idOf($createdSevenMonthsAgo)], array_map(static fn ($account): string => $account->userId, $report->inactiveAccounts));
        self::assertSame(0, $this->countUsers($this->idOf($createdSevenMonthsAgo)));
        self::assertSame(1, $this->countUsers($this->idOf($createdYesterday)));
    }

    public function testLoginDateWinsOverAnOldCreationDate(): void
    {
        $oldAccountRecentlyLoggedIn = $this->createAccount('Edrin Sable', new \DateTimeImmutable('-2 days'));
        $this->forceCreatedAt($oldAccountRecentlyLoggedIn, new \DateTimeImmutable('-3 years'));
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame([], $report->inactiveAccounts);
        self::assertSame(1, $this->countUsers($this->idOf($oldAccountRecentlyLoggedIn)));
    }

    public function testDemoAccountIsNeverDeletedEvenWhenOlderThanSixMonths(): void
    {
        $demoAccount = $this->createAccount('Fenwick Ardel', new \DateTimeImmutable('-2 years'));
        $this->mainCharacterOf($demoAccount)->setEveCharacterId(DemoCast::characterIds()[0]);
        $this->forceCreatedAt($demoAccount, new \DateTimeImmutable('-3 years'));
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame([], $report->inactiveAccounts);
        self::assertSame(0, $report->deletedAccounts);
        self::assertSame(1, $this->countUsers($this->idOf($demoAccount)));
    }

    public function testDryRunDeletesNothingButReportsTheInactiveAccountAndTheCorporationRowsToDelete(): void
    {
        $loggedInAt = new \DateTimeImmutable('-8 months');
        $inactiveAccount = $this->createAccount('Galen Ostrow', $loggedInAt, self::PERSONAL_CORPORATION_ID);
        $this->addCharacterWithToken($inactiveAccount, 'Galen Ostrow Alt', 'refresh-alt-galen', self::PERSONAL_CORPORATION_ID);
        $inactiveCharacter = $this->mainCharacterOf($inactiveAccount);
        $this->seedPersonalData($inactiveAccount, $inactiveCharacter, 1);
        $this->seedCorporationData(self::UNCOVERED_CORPORATION_ID, 3);
        $this->flushAndClear();

        $report = $this->purger()->purge(true);

        self::assertTrue($report->dryRun);
        self::assertSame(0, $report->deletedAccounts);
        self::assertSame(0, $report->failedAccounts);
        self::assertCount(1, $report->inactiveAccounts);
        self::assertSame($this->idOf($inactiveAccount), $report->inactiveAccounts[0]->userId);
        self::assertSame(2, $report->inactiveAccounts[0]->characterCount);
        self::assertSame($loggedInAt->format('Y-m-d H:i:s'), $report->inactiveAccounts[0]->lastActivityAt->format('Y-m-d H:i:s'));
        self::assertSame(\count(self::CORPORATION_ROW_ENTITIES), $report->corporationRowsTotal());
        self::assertEquals($this->rowsOfEachEntity(1), $report->corporationRowsByEntity);
        self::assertSame(1, $this->countUsers($this->idOf($inactiveAccount)));
        self::assertSame($this->familiesWith(1), $this->personalRowsOf($inactiveAccount, $inactiveCharacter));
        self::assertSame($this->rowsByShortName(1), $this->corporationRows(self::UNCOVERED_CORPORATION_ID));
    }

    public function testPersonalDataOfAnInactiveAccountIsDeletedWithItWhileAnActiveAccountKeepsAllOfIt(): void
    {
        $inactiveAccount = $this->createAccount('Hesper Dunmore', new \DateTimeImmutable('-7 months'), self::PERSONAL_CORPORATION_ID);
        $activeAccount = $this->createAccount('Ilsa Marrow', new \DateTimeImmutable('-3 days'), self::PERSONAL_CORPORATION_ID);
        $this->seedPersonalData($inactiveAccount, $this->mainCharacterOf($inactiveAccount), 1);
        $this->seedPersonalData($activeAccount, $this->mainCharacterOf($activeAccount), 2);
        $inactiveCharacter = $this->mainCharacterOf($inactiveAccount);
        $activeCharacter = $this->mainCharacterOf($activeAccount);
        $this->flushAndClear();
        $this->purger()->purge(false);

        self::assertSame($this->familiesWith(0), $this->personalRowsOf($inactiveAccount, $inactiveCharacter));
        self::assertSame($this->familiesWith(1), $this->personalRowsOf($activeAccount, $activeCharacter));
    }

    public function testCorporationRowsAreDeletedOnlyForCorporationsWithoutAnActiveCharacter(): void
    {
        $activeAccount = $this->createAccount('Jorun Fell', new \DateTimeImmutable('-1 month'), self::COVERED_CORPORATION_ID);
        $this->seedCorporationData(self::UNCOVERED_CORPORATION_ID, 1);
        $this->seedCorporationData(self::COVERED_CORPORATION_ID, 2);
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame(\count(self::CORPORATION_ROW_ENTITIES), $report->corporationRowsTotal());
        self::assertSame($this->rowsByShortName(0), $this->corporationRows(self::UNCOVERED_CORPORATION_ID));
        self::assertSame($this->rowsByShortName(1), $this->corporationRows(self::COVERED_CORPORATION_ID));
        self::assertSame(1, $this->countUsers($this->idOf($activeAccount)));
    }

    public function testMoonCompositionsAreKeptWhateverTheirCorporation(): void
    {
        $this->seedCorporationData(self::UNCOVERED_CORPORATION_ID, 4);
        $this->flushAndClear();

        $this->purger()->purge(false);

        self::assertSame(1, $this->countMoonCompositions(self::UNCOVERED_CORPORATION_ID));
    }

    public function testDemoCorporationRowsAreKept(): void
    {
        $this->seedCorporationData(DemoCast::CORPORATION_ID, 5);
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame(0, $report->corporationRowsTotal());
        self::assertSame($this->rowsByShortName(1), $this->corporationRows(DemoCast::CORPORATION_ID));
    }

    public function testCharacterWithInvalidAuthStatusDoesNotProtectItsCorporation(): void
    {
        $account = $this->createAccount('Kestrel Bowen', new \DateTimeImmutable('-1 week'), self::INVALID_TOKEN_CORPORATION_ID);
        $this->mainCharacterOf($account)->markAuthInvalid();
        $this->seedCorporationData(self::INVALID_TOKEN_CORPORATION_ID, 6);
        $this->flushAndClear();

        $this->purger()->purge(false);

        self::assertSame($this->rowsByShortName(0), $this->corporationRows(self::INVALID_TOKEN_CORPORATION_ID));
        self::assertSame(1, $this->countUsers($this->idOf($account)));
    }

    public function testValidCharacterWithoutEveTokenDoesNotProtectItsCorporation(): void
    {
        $account = $this->createUser();
        $this->createCharacter($account, 'Lyra Pennant')->setCorporationId(self::TOKENLESS_CORPORATION_ID);
        $account->setLastLoginAt(new \DateTimeImmutable('-1 week'));
        $this->seedCorporationData(self::TOKENLESS_CORPORATION_ID, 7);
        $this->flushAndClear();

        $this->purger()->purge(false);

        self::assertSame($this->rowsByShortName(0), $this->corporationRows(self::TOKENLESS_CORPORATION_ID));
    }

    public function testValidCharacterOfAnInactiveAccountDoesNotProtectItsCorporation(): void
    {
        $inactiveAccount = $this->createAccount('Marek Sandoval', new \DateTimeImmutable('-9 months'), self::INACTIVE_OWNER_CORPORATION_ID);
        $this->seedCorporationData(self::INACTIVE_OWNER_CORPORATION_ID, 8);
        $this->flushAndClear();

        $report = $this->purger()->purge(false);

        self::assertSame(1, $report->deletedAccounts);
        self::assertSame(0, $this->countUsers($this->idOf($inactiveAccount)));
        self::assertSame($this->rowsByShortName(0), $this->corporationRows(self::INACTIVE_OWNER_CORPORATION_ID));
    }

    public function testFailedDeletionDoesNotStopTheOtherAccountsFromBeingDeleted(): void
    {
        $first = $this->createAccount('Nerys Calloway', new \DateTimeImmutable('-7 months'));
        $failing = $this->createAccount('Oswin Thackeray', new \DateTimeImmutable('-8 months'));
        $third = $this->createAccount('Perrin Aldecott', new \DateTimeImmutable('-9 months'));
        $kept = $this->createAccount('Quilla Brandt', new \DateTimeImmutable('-1 month'));
        $this->flushAndClear();

        $report = $this->purger($this->failingDeletionFor($this->idOf($failing)))->purge(false);

        self::assertSame(3, \count($report->inactiveAccounts));
        self::assertSame(2, $report->deletedAccounts);
        self::assertSame(1, $report->failedAccounts);
        self::assertSame(0, $this->countUsers($this->idOf($first)));
        self::assertSame(1, $this->countUsers($this->idOf($failing)));
        self::assertSame(0, $this->countUsers($this->idOf($third)));
        self::assertSame(1, $this->countUsers($this->idOf($kept)));
        self::assertSame('2 account(s) deleted, 1 failed, 0 corporation row(s) deleted', $report->summary());
    }

    private function purger(?AccountDeletionService $accountDeletionService = null): InactiveAccountPurger
    {
        $userRepository = $this->em->getRepository(User::class);
        $characterRepository = $this->em->getRepository(Character::class);
        $managerRegistry = self::getContainer()->get('doctrine');
        \assert($userRepository instanceof UserRepository);
        \assert($characterRepository instanceof CharacterRepository);
        \assert($managerRegistry instanceof ManagerRegistry);

        return new InactiveAccountPurger(
            $userRepository,
            $characterRepository,
            $accountDeletionService ?? $this->accountDeletionService(),
            new OrphanedCorporationDataPurger($this->em),
            $managerRegistry,
            new NullLogger(),
        );
    }

    private function accountDeletionService(): AccountDeletionService
    {
        $ssoHttpClient = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 200]));
        $esiCache = self::getContainer()->get('esi.cache');
        \assert($esiCache instanceof TagAwareAdapterInterface);

        return new AccountDeletionService(
            messageBus: new MessageBus(),
            logger: new NullLogger(),
            entityManager: $this->em,
            tokenRevoker: new EveSsoTokenRevoker($ssoHttpClient, new NullLogger(), 'evetools-client-id', 'evetools-client-secret'),
            tokenManager: $this->tokenManager(),
            esiCache: $esiCache,
            derivedContributionService: new DerivedContributionService(
                $this->em,
                new MercurePublisherService($this->createStub(HubInterface::class), new NullLogger()),
                $this->createStub(NotificationDispatcher::class),
                $this->createStub(LineReservationService::class),
            ),
        );
    }

    private function failingDeletionFor(string $failingUserId): AccountDeletionService
    {
        return new class($this->accountDeletionService(), $failingUserId) extends AccountDeletionService {
            public function __construct(
                private readonly AccountDeletionService $realService,
                private readonly string $failingUserId,
            ) {
            }

            public function delete(User $user): void
            {
                if ($user->getId()?->toRfc4122() === $this->failingUserId) {
                    throw new \RuntimeException('Deletion refused for this account.');
                }

                $this->realService->delete($user);
            }
        };
    }

    private function tokenManager(): TokenManager
    {
        $tokenManager = self::getContainer()->get(TokenManager::class);
        \assert($tokenManager instanceof TokenManager);

        return $tokenManager;
    }

    private function createAccount(string $mainCharacterName, ?\DateTimeImmutable $lastLoginAt, int $corporationId = 98_000_001): User
    {
        $user = $this->createUser();
        $mainCharacter = $this->addCharacterWithToken($user, $mainCharacterName, 'refresh-token-of-' . $mainCharacterName, $corporationId);
        $user->setMainCharacter($mainCharacter);
        $user->setLastLoginAt($lastLoginAt);

        return $user;
    }

    private function addCharacterWithToken(User $user, string $name, string $refreshToken, int $corporationId): Character
    {
        $character = $this->createCharacter($user, $name);
        $character->setCorporationId($corporationId)->setCorporationName('Fictional Corp ' . $corporationId);
        $character->setEveToken(
            (new EveToken())
                ->setAccessToken('access-token-of-' . $refreshToken)
                ->setRefreshTokenEncrypted($this->tokenManager()->encryptRefreshToken($refreshToken))
                ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
                ->setScopes([]),
        );

        return $character;
    }

    private function mainCharacterOf(User $user): Character
    {
        $mainCharacter = $user->getMainCharacter();
        \assert($mainCharacter instanceof Character);

        return $mainCharacter;
    }

    private function forceCreatedAt(User $user, \DateTimeImmutable $createdAt): void
    {
        (new \ReflectionProperty(User::class, 'createdAt'))->setValue($user, $createdAt);
    }

    private function idOf(User|Character $entity): string
    {
        $this->em->flush();
        $id = $entity->getId();
        \assert($id !== null);

        return $id->toRfc4122();
    }

    private function countUsers(string $userId): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(u) FROM ' . User::class . ' u WHERE u.id = :id')
            ->setParameter('id', $userId)
            ->getSingleScalarResult();
    }

    private function countMoonCompositions(int $corporationId): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(m) FROM ' . MoonComposition::class . ' m WHERE m.corporationId = :corporationId')
            ->setParameter('corporationId', $corporationId)
            ->getSingleScalarResult();
    }

    private function personalRowsOf(User $user, Character $character): array
    {
        $rows = [];
        foreach (self::PERSONAL_FAMILIES as $family => [$entityClass, $ownerField]) {
            $ownerId = $ownerField === 'character' ? $this->idOf($character) : $this->idOf($user);
            $rows[$family] = (int) $this->em
                ->createQuery(sprintf('SELECT COUNT(e) FROM %s e WHERE IDENTITY(e.%s) = :ownerId', $entityClass, $ownerField))
                ->setParameter('ownerId', $ownerId)
                ->getSingleScalarResult();
        }

        return $rows;
    }

    private function familiesWith(int $rowsPerFamily): array
    {
        return array_map(static fn (): int => $rowsPerFamily, self::PERSONAL_FAMILIES);
    }

    private function corporationRows(int $corporationId): array
    {
        $rows = [];
        foreach (self::CORPORATION_ROW_ENTITIES as $entityClass) {
            $rows[(new \ReflectionClass($entityClass))->getShortName()] = (int) $this->em
                ->createQuery(sprintf('SELECT COUNT(e) FROM %s e WHERE e.corporationId = :corporationId', $entityClass))
                ->setParameter('corporationId', $corporationId)
                ->getSingleScalarResult();
        }

        return $rows;
    }

    private function rowsByShortName(int $rowsPerEntity): array
    {
        $rows = [];
        foreach (self::CORPORATION_ROW_ENTITIES as $entityClass) {
            $rows[(new \ReflectionClass($entityClass))->getShortName()] = $rowsPerEntity;
        }

        return $rows;
    }

    private function rowsOfEachEntity(int $rowsPerEntity): array
    {
        $rows = [];
        foreach (self::CORPORATION_ROW_ENTITIES as $entityClass) {
            $rows[$entityClass] = $rowsPerEntity;
        }

        return $rows;
    }

    private function seedPersonalData(User $user, Character $character, int $seed): void
    {
        $syncedAt = new \DateTimeImmutable('-8 months');
        $this->em->persist((new CachedAsset())
            ->setCharacter($character)
            ->setItemId(1_070_000_000_000 + $seed)
            ->setTypeId(35 + $seed)
            ->setTypeName(sprintf('Asset %d', $seed))
            ->setQuantity(900 * $seed)
            ->setLocationId(60_003_760)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('station'));
        $this->em->persist(new AssetSyncChange(
            $character,
            null,
            new AssetQuantityChange(35 + $seed, sprintf('Asset %d', $seed), 60_003_760, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', null, 250 * $seed),
            $syncedAt,
            $syncedAt->modify('-1 day'),
        ));
        $this->em->persist((new OwnedBlueprint())
            ->setCharacter($character)
            ->setItemId(1_080_000_000_000 + $seed)
            ->setTypeId(22_450 + $seed)
            ->setLocationId(60_003_760)
            ->setLocationFlag('Hangar')
            ->setQuantity(1)
            ->setMaterialEfficiency(2 * $seed)
            ->setTimeEfficiency(4 * $seed)
            ->setRuns(-1)
            ->setSyncedAt($syncedAt));
        $this->em->persist((new MiningEntry())
            ->setUser($user)
            ->setCharacterId($character->getEveCharacterId())
            ->setCharacterName($character->getName())
            ->setDate($syncedAt)
            ->setTypeId(1_240 + $seed)
            ->setTypeName(sprintf('Ore %d', $seed))
            ->setSolarSystemId(30_003_504)
            ->setSolarSystemName('Aldranette')
            ->setQuantity(11_000 * $seed)
            ->setUnitPrice(17.0 * $seed));
        $this->em->persist((new MiningOperationRecurrence())
            ->setOwner($user)
            ->setKind(MiningOperationRecurrenceKind::Weekly)
            ->setLabel(sprintf('Weekly fleet %d', $seed)));
        $this->em->persist((new MoonRefineryFollow())
            ->setUser($user)
            ->setCorporationId(98_300_000 + $seed)
            ->setStructureId(1_036_000_000_000 + $seed)
            ->setCreatedAt($syncedAt));
        $this->em->persist((new Escalation())
            ->setUser($user)
            ->setCharacterId($character->getEveCharacterId())
            ->setCharacterName($character->getName())
            ->setType(sprintf('Escalation %d', $seed))
            ->setSolarSystemId(30_002_100 + $seed)
            ->setSolarSystemName(sprintf('System %d', $seed))
            ->setSecurityStatus(-0.2 * $seed)
            ->setPrice(35_000_000 * $seed)
            ->setCorporationId($character->getCorporationId())
            ->setExpiresAt(new \DateTimeImmutable('+3 days')));
        $this->em->persist((new IndustryStructureConfig())
            ->setUser($user)
            ->setName(sprintf('Structure %d', $seed))
            ->setSecurityType('nullsec')
            ->setStructureType($seed === 1 ? 'raitaru' : 'azbel'));
        $this->em->persist((new PveExpense())
            ->setUser($user)
            ->setType('ammo')
            ->setDescription(sprintf('Ammo %d', $seed))
            ->setAmount(1_200_000.0 * $seed)
            ->setDate($syncedAt));
        $this->em->persist((new PveIncome())
            ->setUser($user)
            ->setType(PveIncomeType::Bounty)
            ->setDescription(sprintf('Bounty %d', $seed))
            ->setAmount(3_100_000.0 * $seed)
            ->setDate($syncedAt));
        $this->em->persist((new UserPveSettings())
            ->setUser($user)
            ->setAmmoTypeIds([21_000 + $seed]));
    }

    private function seedCorporationData(int $corporationId, int $seed): void
    {
        $date = new \DateTimeImmutable('-8 months');
        $this->em->persist((new CorpAssetVisibility())
            ->setCorporationId($corporationId)
            ->setVisibleDivisions([1, 2 + $seed]));
        $this->em->persist((new CorporationMiningExtraction())
            ->setCorporationId($corporationId)
            ->setStructureId(1_037_000_000_000 + $seed)
            ->setMoonId(40_302_000 + $seed)
            ->setExtractionStartTime($date)
            ->setChunkArrivalTime($date->modify('+6 days'))
            ->setNaturalDecayTime($date->modify('+9 days')));
        $this->em->persist((new CorporationMiningSyncState())
            ->setCorporationId($corporationId)
            ->setLastSuccessAt($date));
        $this->em->persist((new CorporationStructure())
            ->setCorporationId($corporationId)
            ->setStructureId(1_037_000_000_000 + $seed)
            ->setName(sprintf('Structure %d', $seed))
            ->setTypeId(35_835)
            ->setSystemId(30_004_712)
            ->setState('shield_vulnerable')
            ->setFuelExpiresAt($date->modify('+2 days'))
            ->setOfflineServiceNames(['Reprocessing'])
            ->setSyncedAt($date));
        $this->em->persist((new CorporationWalletDonation())
            ->setCorporationId($corporationId)
            ->setJournalId(8_000 + $seed)
            ->setFirstPartyId(2_113_000_000 + $seed)
            ->setAmount(2_500_000.0 * $seed)
            ->setDate($date));
        $this->em->persist((new MoonObserverRecord())
            ->setCorporationId($corporationId)
            ->setObserverId(1_037_000_000_000 + $seed)
            ->setCharacterId(2_113_000_000 + $seed)
            ->setTypeId(45_500 + $seed)
            ->setLastUpdated($date)
            ->setQuantity(7_000 * $seed)
            ->setRecordedCorporationId($corporationId));
        $this->em->persist((new MoonTaxRefinerySetting())
            ->setCorporationId($corporationId)
            ->setStructureId(1_037_000_000_000 + $seed)
            ->setRateR4(0.05 * $seed));
        $this->em->persist((new MoonTaxStatement())
            ->setCorporationId($corporationId)
            ->setStructureId(1_037_000_000_000 + $seed)
            ->setCharacterId(2_113_000_000 + $seed)
            ->setPeriodStart($date)
            ->setPeriodEnd($date->modify('+7 days'))
            ->setReference(sprintf('TAX-%d-%d', $corporationId, $seed))
            ->setTax(540_000.0 * $seed));
        $this->em->persist((new MoonTaxSyncState())
            ->setCorporationId($corporationId)
            ->setObserversSyncedAt($date));
        $this->em->persist((new CachedAsset())
            ->setCorporationId($corporationId)
            ->setIsCorporationAsset(true)
            ->setItemId(1_090_000_000_000 + $seed)
            ->setTypeId(36 + $seed)
            ->setTypeName(sprintf('Corporation asset %d', $seed))
            ->setQuantity(700 * $seed)
            ->setLocationId(60_003_760)
            ->setLocationName('Jita IV - Moon 4 - Caldari Navy Assembly Plant')
            ->setLocationType('station'));
        $this->em->persist(new AssetSyncChange(
            null,
            $corporationId,
            new AssetQuantityChange(36 + $seed, sprintf('Corporation asset %d', $seed), 60_003_760, 'Jita IV - Moon 4 - Caldari Navy Assembly Plant', 'Division 1', 120 * $seed),
            $date,
            $date->modify('-1 day'),
        ));
        $this->em->persist((new OwnedBlueprint())
            ->setCorporationId($corporationId)
            ->setItemId(1_095_000_000_000 + $seed)
            ->setTypeId(22_460 + $seed)
            ->setLocationId(60_003_760)
            ->setLocationFlag('CorpSAG1')
            ->setQuantity(1)
            ->setMaterialEfficiency(3 * $seed)
            ->setTimeEfficiency(6 * $seed)
            ->setRuns(-1)
            ->setSyncedAt($date));
        $this->em->persist((new MoonComposition())
            ->setCorporationId($corporationId)
            ->setMoonId(40_303_000 + $seed)
            ->setRecordedAt($date)
            ->setLines([['typeId' => 45_500 + $seed, 'share' => 1.0]]));
    }
}
