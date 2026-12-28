<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sync;

use App\Entity\CachedWalletJournalEntry;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Repository\CachedWalletJournalEntryRepository;
use App\Service\ESI\EsiClient;
use App\Service\Mercure\MercurePublisherService;
use App\Service\MoonTax\MoonTaxAllianceResolver;
use App\Service\Notification\NotificationDispatcher;
use App\Service\Notification\SupportDonationNotifier;
use App\Service\Sync\SyncRunFactory;
use App\Service\Sync\WalletJournalSyncService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

#[AllowMockObjectsWithoutExpectations]
final class WalletJournalSyncServiceTest extends TestCase
{
    private const int EVE_CHARACTER_ID = 2_112_500_001;
    private const int SENDER_CHARACTER_ID = 2_112_500_777;
    private const string WALLET_SCOPE = 'esi-wallet.read_character_wallet.v1';
    private const int SUPPORT_CHARACTER_ID = 2_124_945_540;
    private const string DONOR_NAME = 'Juno Marek';

    private EsiClient&MockObject $esiClient;
    private CachedWalletJournalEntryRepository&MockObject $journalRepository;
    private EntityManagerInterface&MockObject $entityManager;
    private HubInterface&MockObject $hub;
    private NotificationDispatcher&MockObject $dispatcher;
    private WalletJournalSyncService $service;

    protected function setUp(): void
    {
        $this->esiClient = $this->createMock(EsiClient::class);
        $this->journalRepository = $this->createMock(CachedWalletJournalEntryRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->hub = $this->createMock(HubInterface::class);

        $this->dispatcher = $this->createMock(NotificationDispatcher::class);

        $this->service = new WalletJournalSyncService(
            $this->esiClient,
            $this->journalRepository,
            $this->entityManager,
            new NullLogger(),
            new SyncRunFactory(new MercurePublisherService($this->hub, new NullLogger()), new NullLogger()),
            new SupportDonationNotifier($this->journalRepository, $this->dispatcher, new MoonTaxAllianceResolver($this->esiClient, new NullLogger())),
        );
    }

    public function testCharacterWithoutTheWalletScopeIsNotRead(): void
    {
        $this->esiClient->expects(self::never())->method('getPaginated');

        $this->service->syncCharacterJournal($this->characterWithScopes(['esi-assets.read_assets.v1']));
    }

    public function testCharacterWithoutTokenIsNotRead(): void
    {
        $this->esiClient->expects(self::never())->method('getPaginated');

        $this->service->syncCharacterJournal($this->characterWithToken(null));
    }

    public function testOnlyTheContractFeeLinesAreKeptWithTheirFields(): void
    {
        $this->esiClient->method('getPaginated')
            ->with('/characters/'.self::EVE_CHARACTER_ID.'/wallet/journal/')
            ->willReturn([
                $this->line(9_001, 'contract_brokers_fee', -30_000.0, 601_001),
                $this->line(9_002, 'player_trading', 5_000_000.0, null),
                $this->line(9_003, 'contract_sales_tax', -108_000.5, 601_001),
                $this->line(9_004, 'market_transaction', -12.0, 77),
            ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use (&$persisted): void {
            $persisted[] = $entry;
        });
        $character = $this->characterWithScopes([self::WALLET_SCOPE]);

        $this->service->syncCharacterJournal($character);

        self::assertSame(
            [
                [9_001, 'contract_brokers_fee', -30_000.0, 601_001, 'contract_id'],
                [9_003, 'contract_sales_tax', -108_000.5, 601_001, 'contract_id'],
            ],
            array_map(static fn (CachedWalletJournalEntry $entry): array => [
                $entry->getJournalEntryId(),
                $entry->getRefType(),
                $entry->getAmount(),
                $entry->getContextId(),
                $entry->getContextIdType(),
            ], $persisted),
        );
        self::assertSame($character, $persisted[0]->getCharacter());
    }

    #[Group('issue-1399')]
    public function testTheImportAndExportTaxLinesOfAColonyAreKeptWithTheirPlanet(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([
            $this->taxLine(9_201, 'planetary_import_tax', -12_000.0, 40_000_001),
            $this->line(9_202, 'player_trading', 5_000_000.0, null),
            $this->taxLine(9_203, 'planetary_export_tax', -3_000.0, 40_000_001),
            $this->line(9_204, 'market_transaction', -12.0, 77),
        ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use (&$persisted): void {
            $persisted[] = $entry;
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame(
            [
                [9_201, 'planetary_import_tax', -12_000.0, 40_000_001, 'planet_id', null, null],
                [9_203, 'planetary_export_tax', -3_000.0, 40_000_001, 'planet_id', null, null],
            ],
            array_map(static fn (CachedWalletJournalEntry $entry): array => [
                $entry->getJournalEntryId(),
                $entry->getRefType(),
                $entry->getAmount(),
                $entry->getContextId(),
                $entry->getContextIdType(),
                $entry->getReason(),
                $entry->getFirstPartyId(),
            ], $persisted),
        );
    }

    #[Group('issue-1399')]
    public function testATaxLineAlreadyStoredIsNotStoredTwice(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([
            $this->taxLine(9_201, 'planetary_import_tax', -12_000.0, 40_000_001),
            $this->taxLine(9_203, 'planetary_export_tax', -3_000.0, 40_000_001),
        ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([9_201]);
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use (&$persisted): void {
            $persisted[] = $entry;
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame([9_203], array_map(static fn (CachedWalletJournalEntry $entry): int => $entry->getJournalEntryId(), $persisted));
    }

    public function testOnlyTheIncomingDonationsCarryingAProjectPaymentReferenceAreKept(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([
            $this->donationLine(9_101, 277_500.0, 'IP-4C81D2 thanks', self::SENDER_CHARACTER_ID),
            $this->donationLine(9_102, 50_000.0, 'for the beers', self::SENDER_CHARACTER_ID),
            $this->donationLine(9_103, 80_000.0, null, self::SENDER_CHARACTER_ID),
            $this->donationLine(9_104, -90_000.0, 'IP-4C81D2', self::EVE_CHARACTER_ID),
            $this->donationLine(9_105, 12_000.0, 'ip-9f00a1 batch', self::SENDER_CHARACTER_ID),
            $this->line(9_106, 'player_trading', 5_000_000.0, null),
        ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use (&$persisted): void {
            $persisted[] = $entry;
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame(
            [
                [9_101, 'player_donation', 277_500.0, 'IP-4C81D2 thanks', self::SENDER_CHARACTER_ID],
                [9_105, 'player_donation', 12_000.0, 'ip-9f00a1 batch', self::SENDER_CHARACTER_ID],
            ],
            array_map(static fn (CachedWalletJournalEntry $entry): array => [
                $entry->getJournalEntryId(),
                $entry->getRefType(),
                $entry->getAmount(),
                $entry->getReason(),
                $entry->getFirstPartyId(),
            ], $persisted),
        );
    }

    public function testContractFeeLinesKeepNoReasonNorSender(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->line(9_001, 'contract_brokers_fee', -30_000.0, 601_001)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $persisted = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use (&$persisted): void {
            $persisted[] = $entry;
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame([null, null], [$persisted[0]->getReason(), $persisted[0]->getFirstPartyId()]);
    }

    public function testAnEntryAlreadyStoredIsNotStoredAgain(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([
            $this->line(9_001, 'contract_brokers_fee', -30_000.0, 601_001),
            $this->line(9_003, 'contract_sales_tax', -108_000.0, 601_001),
        ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([9_001]);
        $persistedIds = [];
        $this->entityManager->method('persist')->willReturnCallback(static function (CachedWalletJournalEntry $entry) use (&$persistedIds): void {
            $persistedIds[] = $entry->getJournalEntryId();
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame([9_003], $persistedIds);
    }

    public function testEsiFailureIsPublishedAsASyncErrorAndDoesNotBreakTheCaller(): void
    {
        $this->esiClient->method('getPaginated')->willThrowException(new EsiApiException('ESI down', 503));
        $published = [];
        $this->hub->method('publish')->willReturnCallback(static function (Update $update) use (&$published): string {
            $published[] = json_decode($update->getData(), true);

            return 'id';
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame(['started', 'error'], array_column($published, 'status'));
        self::assertSame('wallet-journal', $published[0]['syncType']);
    }

    public function testFlushFailureIsPublishedAsASyncError(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->line(9_001, 'contract_brokers_fee', -30_000.0, 601_001)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->entityManager->method('flush')->willThrowException(new \RuntimeException('database gone'));
        $published = [];
        $this->hub->method('publish')->willReturnCallback(static function (Update $update) use (&$published): string {
            $published[] = json_decode($update->getData(), true);

            return 'id';
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame(['started', 'error'], array_column($published, 'status'));
    }

    public function testCompletedSyncIsPublished(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([]);
        $published = [];
        $this->hub->method('publish')->willReturnCallback(static function (Update $update) use (&$published): string {
            $published[] = json_decode($update->getData(), true);

            return 'id';
        });

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertSame('completed', end($published)['status']);
    }

    #[Group('issue-1899')]
    public function testEveryNewIncomingDonationToTheSupportCharacterIsStoredAndNotifiedOnce(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([
            $this->donationLine(9_301, 50_000_000.0, 'for the beers', self::SENDER_CHARACTER_ID),
            $this->donationLine(9_302, 1_500.0, null, self::SENDER_CHARACTER_ID),
        ]);
        $this->esiClient->method('post')->with('/universe/names/', [self::SENDER_CHARACTER_ID])->willReturn([
            ['id' => self::SENDER_CHARACTER_ID, 'category' => 'character', 'name' => self::DONOR_NAME],
        ]);
        $this->journalRepository->method('findExistingEntryIds')->willReturnOnConsecutiveCalls([], [9_301, 9_302]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([$this->storedDonation('2026-11-01T00:00:00Z', null)]);
        $persisted = $this->recordPersisted();
        $notifications = $this->recordNotifications();
        $character = $this->supportCharacter();

        $this->service->syncCharacterJournal($character);
        $this->service->syncCharacterJournal($character);

        self::assertSame(
            [[9_301, 'for the beers', self::SENDER_CHARACTER_ID], [9_302, null, self::SENDER_CHARACTER_ID]],
            array_map(static fn (CachedWalletJournalEntry $entry): array => [$entry->getJournalEntryId(), $entry->getReason(), $entry->getFirstPartyId()], $persisted->getArrayCopy()),
        );
        self::assertSame(
            [
                ['donation', 'success', 'Donation: 50,000,000 ISK from '.self::DONOR_NAME, 'for the beers'],
                ['donation', 'success', 'Donation: 1,500 ISK from '.self::DONOR_NAME, ''],
            ],
            $notifications->getArrayCopy(),
        );
    }

    #[Group('issue-1899')]
    public function testTheFirstSyncStoresTheDonationsOfTheSupportCharacterWithoutNotifying(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, 50_000_000.0, 'thanks', self::SENDER_CHARACTER_ID)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([]);
        $persisted = $this->recordPersisted();
        $this->dispatcher->expects(self::never())->method('dispatch');

        $this->service->syncCharacterJournal($this->supportCharacter());

        self::assertCount(1, $persisted);
    }

    #[Group('issue-1899')]
    public function testAProjectPaymentStoredEarlierDoesNotReleaseABurstOfOlderDonations(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, 50_000_000.0, 'thanks', self::SENDER_CHARACTER_ID)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([$this->storedDonation('2026-11-01T00:00:00Z', 'IP-4C81D2')]);
        $this->dispatcher->expects(self::never())->method('dispatch');

        $this->service->syncCharacterJournal($this->supportCharacter());
    }

    #[Group('issue-1899')]
    public function testADonationDatedBeforeTheFirstStoredOneIsNotNotified(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, 50_000_000.0, 'thanks', self::SENDER_CHARACTER_ID)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([$this->storedDonation('2026-11-20T00:00:00Z', null)]);
        $this->dispatcher->expects(self::never())->method('dispatch');

        $this->service->syncCharacterJournal($this->supportCharacter());
    }

    #[Group('issue-1899')]
    public function testADonorWhoseNameCannotBeReadStaysExplicitlyUnknown(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, 2_000_000.0, null, self::SENDER_CHARACTER_ID)]);
        $this->esiClient->method('post')->willThrowException(new EsiApiException('ESI down', 503));
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([$this->storedDonation('2026-11-01T00:00:00Z', null)]);
        $notifications = $this->recordNotifications();

        $this->service->syncCharacterJournal($this->supportCharacter());

        self::assertSame([['donation', 'success', 'Donation: 2,000,000 ISK from unknown donor', '']], $notifications->getArrayCopy());
    }

    #[Group('issue-1899')]
    public function testAnOutgoingDonationOfTheSupportCharacterIsNeitherStoredNorNotified(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, -90_000.0, 'gift', self::SUPPORT_CHARACTER_ID)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $this->journalRepository->method('findIncomingDonationsOf')->willReturn([$this->storedDonation('2026-11-01T00:00:00Z', null)]);
        $persisted = $this->recordPersisted();
        $this->dispatcher->expects(self::never())->method('dispatch');

        $this->service->syncCharacterJournal($this->supportCharacter());

        self::assertCount(0, $persisted);
    }

    #[Group('issue-1899')]
    public function testADonationToAnotherCharacterIsNeitherStoredNorNotified(): void
    {
        $this->esiClient->method('getPaginated')->willReturn([$this->donationLine(9_301, 50_000.0, 'for the beers', self::SENDER_CHARACTER_ID)]);
        $this->journalRepository->method('findExistingEntryIds')->willReturn([]);
        $persisted = $this->recordPersisted();
        $this->dispatcher->expects(self::never())->method('dispatch');

        $this->service->syncCharacterJournal($this->characterWithScopes([self::WALLET_SCOPE]));

        self::assertCount(0, $persisted);
    }

    private function supportCharacter(): Character
    {
        return $this->characterWithToken((new EveToken())->setScopes([self::WALLET_SCOPE]), self::SUPPORT_CHARACTER_ID);
    }

    private function storedDonation(string $date, ?string $reason): CachedWalletJournalEntry
    {
        return (new CachedWalletJournalEntry())->setDate(new \DateTimeImmutable($date))->setReason($reason);
    }

    /**
     * @return \ArrayObject<int, CachedWalletJournalEntry>
     */
    private function recordPersisted(): \ArrayObject
    {
        $persisted = new \ArrayObject();
        $this->entityManager->method('persist')->willReturnCallback(static function (object $entry) use ($persisted): void {
            $persisted->append($entry);
        });

        return $persisted;
    }

    /**
     * @return \ArrayObject<int, array{string, string, string, string}>
     */
    private function recordNotifications(): \ArrayObject
    {
        $notifications = new \ArrayObject();
        $this->dispatcher->method('dispatch')->willReturnCallback(static function (User $user, string $category, string $level, string $title, string $message) use ($notifications): void {
            $notifications->append([$category, $level, $title, $message]);
        });

        return $notifications;
    }

    /**
     * @return array<string, mixed>
     */
    private function taxLine(int $id, string $refType, float $amount, int $planetId): array
    {
        return [...$this->line($id, $refType, $amount, $planetId), 'context_id_type' => 'planet_id'];
    }

    private function line(int $id, string $refType, float $amount, ?int $contextId): array
    {
        return [
            'id' => $id,
            'ref_type' => $refType,
            'amount' => $amount,
            'date' => '2026-11-09T18:00:00Z',
            'context_id' => $contextId,
            'context_id_type' => $contextId === null ? null : 'contract_id',
            'balance' => 1_000.0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function donationLine(int $id, float $amount, ?string $reason, int $firstPartyId): array
    {
        $line = [
            'id' => $id,
            'ref_type' => 'player_donation',
            'amount' => $amount,
            'date' => '2026-11-10T18:00:00Z',
            'first_party_id' => $firstPartyId,
            'second_party_id' => self::EVE_CHARACTER_ID,
            'balance' => 1_000.0,
        ];

        if ($reason !== null) {
            $line['reason'] = $reason;
        }

        return $line;
    }

    /**
     * @param list<string> $scopes
     */
    private function characterWithScopes(array $scopes): Character
    {
        return $this->characterWithToken((new EveToken())->setScopes($scopes));
    }

    private function characterWithToken(?EveToken $token, int $eveCharacterId = self::EVE_CHARACTER_ID): Character
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::v4());

        $character = $this->createStub(Character::class);
        $character->method('getEveCharacterId')->willReturn($eveCharacterId);
        $character->method('getEveToken')->willReturn($token);
        $character->method('getName')->willReturn('Aria Solberg');
        $character->method('getUser')->willReturn($user);

        return $character;
    }
}
