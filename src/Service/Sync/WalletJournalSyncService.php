<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\CachedWalletJournalEntry;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Repository\CachedWalletJournalEntryRepository;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Project\ProjectPaymentReference;
use App\Service\Notification\SupportDonationNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class WalletJournalSyncService
{
    private const string WALLET_SCOPE = 'esi-wallet.read_character_wallet.v1';
    private const string SYNC_TYPE = 'wallet-journal';

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly CachedWalletJournalEntryRepository $journalRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly SyncRunFactory $syncRuns,
        private readonly SupportDonationNotifier $donationNotifier,
    ) {
    }

    public function syncCharacterJournal(Character $character): void
    {
        $token = $character->getEveToken();
        if ($token === null || !$token->hasScope(self::WALLET_SCOPE)) {
            return;
        }

        $run = $this->syncRuns->startForUser($character->getUser()?->getId()?->toRfc4122(), self::SYNC_TYPE, 'Fetching wallet journal...');

        $storedEntries = [];
        $succeeded = $run->attempt(
            function () use ($character, $token, &$storedEntries): void {
                $storedEntries = $this->storeJournalOf($character, $token);
            },
            function (\Throwable $failure) use ($character): void {
                $this->logger->error('Failed to sync the wallet journal', [
                    'characterName' => $character->getName(),
                    'error' => $failure->getMessage(),
                ]);
            },
        );
        if (!$succeeded) {
            return;
        }

        $run->complete(sprintf('%d journal lines stored', \count($storedEntries)));
    }

    /**
     * @return list<CachedWalletJournalEntry>
     */
    private function storeJournalOf(Character $character, EveToken $token): array
    {
        $lines = $this->keptLines(
            $this->esiClient->getPaginated("/characters/{$character->getEveCharacterId()}/wallet/journal/", $token),
            $this->donationNotifier->watches($character),
        );
        $knownIds = array_flip($this->journalRepository->findExistingEntryIds($character, array_map(static fn (array $line): int => (int) $line['id'], $lines)));

        $donationWatchStart = $this->donationNotifier->watchStartOf($character);
        $storedEntries = [];
        foreach ($lines as $line) {
            if (isset($knownIds[(int) $line['id']])) {
                continue;
            }

            $entry = $this->entryOf($character, $line);
            $this->entityManager->persist($entry);
            $storedEntries[] = $entry;
        }
        $this->entityManager->flush();

        if ($donationWatchStart !== null) {
            $this->donationNotifier->notify($character, $storedEntries, $donationWatchStart);
        }

        return $storedEntries;
    }

    /**
     * @param array<int, array<string, mixed>> $journal
     *
     * @return list<array<string, mixed>>
     */
    private function keptLines(array $journal, bool $keepEveryIncomingDonation): array
    {
        return array_values(array_filter(
            $journal,
            fn (array $line): bool => \in_array($line['ref_type'] ?? null, CachedWalletJournalEntry::CONTRACT_FEE_REF_TYPES, true)
                || \in_array($line['ref_type'] ?? null, CachedWalletJournalEntry::PLANETARY_TAX_REF_TYPES, true)
                || ($this->isIncomingDonation($line) && ($keepEveryIncomingDonation || $this->carriesProjectReference($line))),
        ));
    }

    /**
     * @param array<string, mixed> $line
     */
    private function isIncomingDonation(array $line): bool
    {
        return ($line['ref_type'] ?? null) === CachedWalletJournalEntry::PLAYER_DONATION
            && isset($line['amount'])
            && (float) $line['amount'] > 0.0;
    }

    /**
     * @param array<string, mixed> $line
     */
    private function carriesProjectReference(array $line): bool
    {
        return \is_string($line['reason'] ?? null) && ProjectPaymentReference::appearsIn($line['reason']);
    }

    /**
     * @param array<string, mixed> $line
     */
    private function entryOf(Character $character, array $line): CachedWalletJournalEntry
    {
        $isDonation = $line['ref_type'] === CachedWalletJournalEntry::PLAYER_DONATION;

        return (new CachedWalletJournalEntry())
            ->setCharacter($character)
            ->setJournalEntryId((int) $line['id'])
            ->setRefType((string) $line['ref_type'])
            ->setAmount((float) $line['amount'])
            ->setDate(new \DateTimeImmutable((string) $line['date']))
            ->setContextId(isset($line['context_id']) ? (int) $line['context_id'] : null)
            ->setContextIdType(isset($line['context_id_type']) ? (string) $line['context_id_type'] : null)
            ->setReason($isDonation && isset($line['reason']) ? (string) $line['reason'] : null)
            ->setFirstPartyId($isDonation && isset($line['first_party_id']) ? (int) $line['first_party_id'] : null);
    }
}
