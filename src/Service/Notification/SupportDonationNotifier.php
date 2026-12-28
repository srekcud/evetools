<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\CachedWalletJournalEntry;
use App\Entity\Character;
use App\Entity\Notification;
use App\Repository\CachedWalletJournalEntryRepository;
use App\Service\Industry\Project\ProjectPaymentReference;
use App\Service\MoonTax\MoonTaxAllianceResolver;

final readonly class SupportDonationNotifier
{
    public const int SUPPORT_CHARACTER_ID = 2_124_945_540;

    private const string TITLE_TEMPLATE = 'Donation: %s ISK from %s';
    private const string UNKNOWN_DONOR = 'unknown donor';

    public function __construct(
        private CachedWalletJournalEntryRepository $journalRepository,
        private NotificationDispatcher $dispatcher,
        private MoonTaxAllianceResolver $nameResolver,
    ) {
    }

    public function watches(Character $character): bool
    {
        return $character->getEveCharacterId() === self::SUPPORT_CHARACTER_ID;
    }

    public function watchStartOf(Character $character): ?\DateTimeImmutable
    {
        if (!$this->watches($character)) {
            return null;
        }

        foreach ($this->journalRepository->findIncomingDonationsOf($character) as $donation) {
            $reason = $donation->getReason();
            if ($reason === null || !ProjectPaymentReference::appearsIn($reason)) {
                return $donation->getDate();
            }
        }

        return null;
    }

    /**
     * @param list<CachedWalletJournalEntry> $storedEntries
     */
    public function notify(Character $character, array $storedEntries, \DateTimeImmutable $watchStart): void
    {
        $owner = $character->getUser();
        $donations = array_values(array_filter(
            $storedEntries,
            static fn (CachedWalletJournalEntry $entry): bool => $entry->getRefType() === CachedWalletJournalEntry::PLAYER_DONATION
                && $entry->getDate() > $watchStart,
        ));
        if ($owner === null || $donations === []) {
            return;
        }

        $donorIds = array_values(array_unique(array_filter(
            array_map(static fn (CachedWalletJournalEntry $donation): ?int => $donation->getFirstPartyId(), $donations),
        )));
        $donorNames = $this->nameResolver->characterNames($donorIds);

        foreach ($donations as $donation) {
            $donorId = $donation->getFirstPartyId();
            $donorName = $donorId === null ? null : $donorNames[$donorId];

            $this->dispatcher->dispatch(
                $owner,
                Notification::CATEGORY_DONATION,
                Notification::LEVEL_SUCCESS,
                sprintf(self::TITLE_TEMPLATE, number_format($donation->getAmount()), $donorName ?? self::UNKNOWN_DONOR),
                $donation->getReason() ?? '',
                ['journalEntryId' => $donation->getJournalEntryId(), 'donorId' => $donorId, 'amount' => $donation->getAmount()],
            );
        }
    }
}
