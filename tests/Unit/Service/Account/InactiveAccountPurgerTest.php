<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Account;

use App\Entity\User;
use App\Repository\CharacterRepository;
use App\Repository\UserRepository;
use App\Service\Account\AccountDeletionService;
use App\Dto\Account\InactiveAccount;
use App\Service\Account\InactiveAccountPurger;
use App\Service\Account\OrphanedCorporationDataPurger;
use App\Service\Demo\DemoCast;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(InactiveAccountPurger::class)]
#[Group('issue-1990')]
final class InactiveAccountPurgerTest extends TestCase
{
    private const string FIRST_USER_ID = '0192f2a0-0000-7000-8000-000000000001';
    private const string SECOND_USER_ID = '0192f2a0-0000-7000-8000-000000000002';
    private const string THIRD_USER_ID = '0192f2a0-0000-7000-8000-000000000003';
    private const int ACTIVE_CORPORATION_ID = 98_000_100;

    private UserRepository&Stub $userRepository;
    private CharacterRepository&Stub $characterRepository;
    private AccountDeletionService&Stub $accountDeletionService;
    private OrphanedCorporationDataPurger&Stub $corporationDataPurger;
    private ManagerRegistry&Stub $managerRegistry;
    private LoggerInterface&Stub $logger;

    /** @var array<string, User> */
    private array $usersById = [];

    protected function setUp(): void
    {
        $this->userRepository = $this->createStub(UserRepository::class);
        $this->characterRepository = $this->createStub(CharacterRepository::class);
        $this->accountDeletionService = $this->createStub(AccountDeletionService::class);
        $this->corporationDataPurger = $this->createStub(OrphanedCorporationDataPurger::class);
        $this->managerRegistry = $this->createStub(ManagerRegistry::class);
        $this->logger = $this->createStub(LoggerInterface::class);

        $this->userRepository->method('find')->willReturnCallback(fn (string $id): ?User => $this->usersById[$id] ?? null);
        $this->characterRepository->method('findCorporationIdsWithActiveCharacter')->willReturn([self::ACTIVE_CORPORATION_ID]);
    }

    public function testEveryInactiveAccountIsDeletedThroughTheAccountDeletionService(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID);
        $deleted = [];
        $this->accountDeletionService->method('delete')->willReturnCallback(function (User $user) use (&$deleted): void {
            $deleted[] = $user;
        });
        $this->corporationDataPurger->method('purge')->willReturn([]);

        $report = $this->purger()->purge(false);

        self::assertSame([$this->usersById[self::FIRST_USER_ID], $this->usersById[self::SECOND_USER_ID]], $deleted);
        self::assertSame(2, $report->deletedAccounts);
        self::assertSame(0, $report->failedAccounts);
    }

    public function testNothingIsDeletedInDryRunAndTheAccountsAreStillListed(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID);
        $accountDeletionService = $this->createMock(AccountDeletionService::class);
        $accountDeletionService->expects(self::never())->method('delete');
        $this->accountDeletionService = $accountDeletionService;
        $corporationDataPurger = $this->createMock(OrphanedCorporationDataPurger::class);
        $corporationDataPurger->expects(self::once())->method('purge')->with([self::ACTIVE_CORPORATION_ID], true)->willReturn(['App\Entity\CachedAsset' => 4]);
        $this->corporationDataPurger = $corporationDataPurger;

        $report = $this->purger()->purge(true);

        self::assertTrue($report->dryRun);
        self::assertCount(2, $report->inactiveAccounts);
        self::assertSame(0, $report->deletedAccounts);
        self::assertSame(4, $report->corporationRowsTotal());
    }

    public function testAFailingDeletionIsLoggedAndTheOtherAccountsAreStillDeleted(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID, self::THIRD_USER_ID);
        $deleted = [];
        $this->accountDeletionService->method('delete')->willReturnCallback(function (User $user) use (&$deleted): void {
            if ($user === $this->usersById[self::SECOND_USER_ID]) {
                throw new \RuntimeException('constraint violation');
            }
            $deleted[] = $user;
        });
        $this->corporationDataPurger->method('purge')->willReturn([]);
        $managerRegistry = $this->createMock(ManagerRegistry::class);
        $managerRegistry->expects(self::once())->method('resetManager');
        $this->managerRegistry = $managerRegistry;
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            'Inactive account deletion failed',
            ['userId' => self::SECOND_USER_ID, 'error' => 'constraint violation'],
        );
        $this->logger = $logger;

        $report = $this->purger()->purge(false);

        self::assertSame([$this->usersById[self::FIRST_USER_ID], $this->usersById[self::THIRD_USER_ID]], $deleted);
        self::assertSame(2, $report->deletedAccounts);
        self::assertSame(1, $report->failedAccounts);
    }

    public function testTheInactiveAccountsAreSelectedFromSixMonthsAgoAndNeverIncludeTheDemoCast(): void
    {
        $before = new \DateTimeImmutable('-6 months');
        $userRepository = $this->createMock(UserRepository::class);
        $userRepository->expects(self::once())->method('findInactiveAccounts')->willReturnCallback(
            function (\DateTimeImmutable $threshold, array $excludedEveCharacterIds) use ($before): array {
                self::assertEqualsWithDelta($before->getTimestamp(), $threshold->getTimestamp(), 5);
                self::assertSame(DemoCast::characterIds(), $excludedEveCharacterIds);

                return [];
            },
        );
        $this->userRepository = $userRepository;
        $this->corporationDataPurger->method('purge')->willReturn([]);

        $this->purger()->purge(false);
    }

    public function testTheCorporationsOfTheActiveCharactersAreKeptWhenPurgingCorporationData(): void
    {
        $this->userRepository->method('findInactiveAccounts')->willReturn([]);
        $corporationDataPurger = $this->createMock(OrphanedCorporationDataPurger::class);
        $corporationDataPurger->expects(self::once())->method('purge')->with([self::ACTIVE_CORPORATION_ID], false)->willReturn([]);
        $this->corporationDataPurger = $corporationDataPurger;

        $this->purger()->purge(false);
    }

    public function testTheRunIsLoggedWithItsCounts(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID);
        $this->corporationDataPurger->method('purge')->willReturn(['App\Entity\CachedAsset' => 4, 'App\Entity\MoonTaxStatement' => 1]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with('Inactive account purge completed', [
            'dryRun' => true,
            'inactiveAccounts' => 2,
            'deletedAccounts' => 0,
            'failedAccounts' => 0,
            'corporationRows' => 5,
        ]);
        $this->logger = $logger;

        $this->purger()->purge(true);
    }

    public function testAnAccountThatLoggedInAgainAfterTheListWasBuiltIsNotDeleted(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID);
        $this->usersById[self::SECOND_USER_ID]->setLastLoginAt(new \DateTimeImmutable('-1 day'));
        $deleted = [];
        $this->accountDeletionService->method('delete')->willReturnCallback(function (User $user) use (&$deleted): void {
            $deleted[] = $user;
        });
        $this->corporationDataPurger->method('purge')->willReturn([]);

        $report = $this->purger()->purge(false);

        self::assertSame([$this->usersById[self::FIRST_USER_ID]], $deleted);
        self::assertSame(1, $report->deletedAccounts);
        self::assertSame(0, $report->failedAccounts);
    }

    public function testAnAccountDeletedByAnotherProcessIsSkippedWithoutBeingCountedAsFailed(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID);
        unset($this->usersById[self::FIRST_USER_ID]);
        $accountDeletionService = $this->createMock(AccountDeletionService::class);
        $accountDeletionService->expects(self::never())->method('delete');
        $this->accountDeletionService = $accountDeletionService;
        $this->corporationDataPurger->method('purge')->willReturn([]);

        $report = $this->purger()->purge(false);

        self::assertSame(0, $report->deletedAccounts);
        self::assertSame(0, $report->failedAccounts);
    }

    public function testTheEntityManagerIsClearedAfterEachDeletedAccount(): void
    {
        $this->inactiveAccounts(self::FIRST_USER_ID, self::SECOND_USER_ID);
        $this->corporationDataPurger->method('purge')->willReturn([]);
        $objectManager = $this->createMock(ObjectManager::class);
        $objectManager->expects(self::exactly(2))->method('clear');
        $managerRegistry = $this->createStub(ManagerRegistry::class);
        $managerRegistry->method('getManager')->willReturn($objectManager);
        $this->managerRegistry = $managerRegistry;

        $this->purger()->purge(false);
    }

    private function inactiveAccounts(string ...$userIds): void
    {
        $accounts = [];
        foreach ($userIds as $userId) {
            $user = (new User())->setLastLoginAt(new \DateTimeImmutable('-8 months'));
            $idProperty = new \ReflectionProperty(User::class, 'id');
            $idProperty->setValue($user, Uuid::fromString($userId));
            $this->usersById[$userId] = $user;
            $accounts[] = new InactiveAccount($userId, new \DateTimeImmutable('-8 months'), 1);
        }
        $this->userRepository->method('findInactiveAccounts')->willReturn($accounts);
    }

    private function purger(): InactiveAccountPurger
    {
        return new InactiveAccountPurger(
            $this->userRepository,
            $this->characterRepository,
            $this->accountDeletionService,
            $this->corporationDataPurger,
            $this->managerRegistry,
            $this->logger,
        );
    }
}
