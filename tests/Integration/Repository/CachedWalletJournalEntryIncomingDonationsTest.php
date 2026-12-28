<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedWalletJournalEntry;
use App\Entity\Character;
use App\Repository\CachedWalletJournalEntryRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1899')]
final class CachedWalletJournalEntryIncomingDonationsTest extends IntegrationTestCase
{
    private int $nextEntryId = 9_100_000_001;

    public function testReturnsTheIncomingDonationsOfTheCharacterOldestFirst(): void
    {
        $main = $this->createCharacter(null, 'Aria Solberg');
        $stranger = $this->createCharacter(null, 'Corin Vale');
        $this->persistLine($main, 'player_donation', 2_000.0, '2026-11-20 10:00:00');
        $this->persistLine($main, 'player_donation', 1_000.0, '2026-11-02 10:00:00');
        $this->persistLine($main, 'player_donation', -500.0, '2026-11-01 10:00:00');
        $this->persistLine($main, 'contract_brokers_fee', 30.0, '2026-11-01 11:00:00');
        $this->persistLine($stranger, 'player_donation', 9_999.0, '2026-11-01 12:00:00');
        $this->em->flush();
        $this->em->clear();

        $donations = self::getContainer()->get(CachedWalletJournalEntryRepository::class)
            ->findIncomingDonationsOf($this->em->find(Character::class, $main->getId()));

        self::assertSame([1_000.0, 2_000.0], array_map(static fn (CachedWalletJournalEntry $entry): float => $entry->getAmount(), $donations));
    }

    private function persistLine(Character $character, string $refType, float $amount, string $date): void
    {
        $this->em->persist(
            (new CachedWalletJournalEntry())
                ->setCharacter($character)
                ->setJournalEntryId($this->nextEntryId++)
                ->setRefType($refType)
                ->setAmount($amount)
                ->setDate(new \DateTimeImmutable($date)),
        );
    }
}
