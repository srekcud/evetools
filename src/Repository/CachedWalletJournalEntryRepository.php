<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\PlanetaryTaxDay;
use App\Entity\CachedWalletJournalEntry;
use App\Entity\Character;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CachedWalletJournalEntry>
 */
class CachedWalletJournalEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CachedWalletJournalEntry::class);
    }

    /**
     * @param list<int> $entryIds
     *
     * @return list<int>
     */
    public function findExistingEntryIds(Character $character, array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('entry')
            ->select('entry.journalEntryId')
            ->andWhere('entry.character = :character')
            ->andWhere('entry.journalEntryId IN (:entryIds)')
            ->setParameter('character', $character)
            ->setParameter('entryIds', $entryIds)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): int => (int) $row['journalEntryId'], $rows));
    }

    /**
     * @param list<int> $contractIds
     *
     * @return array<int, float> fees paid per contract, only for the contracts the journal has a fee line for
     */
    public function contractFeesByContractId(array $contractIds): array
    {
        if ($contractIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('entry')
            ->select('entry.contextId AS contractId', 'SUM(entry.amount) AS total')
            ->andWhere('entry.contextIdType = :contextType')
            ->andWhere('entry.refType IN (:refTypes)')
            ->andWhere('entry.contextId IN (:contractIds)')
            ->groupBy('entry.contextId')
            ->setParameter('contextType', CachedWalletJournalEntry::CONTRACT_CONTEXT_TYPE)
            ->setParameter('refTypes', CachedWalletJournalEntry::CONTRACT_FEE_REF_TYPES)
            ->setParameter('contractIds', $contractIds)
            ->getQuery()
            ->getScalarResult();

        $fees = [];
        foreach ($rows as $row) {
            $fees[(int) $row['contractId']] = -(float) $row['total'];
        }

        return $fees;
    }

    /**
     * @return list<CachedWalletJournalEntry>
     */
    public function findIncomingDonationsOf(Character $character): array
    {
        return array_values($this->createQueryBuilder('entry')
            ->andWhere('entry.character = :character')
            ->andWhere('entry.refType = :refType')
            ->andWhere('entry.amount > 0')
            ->setParameter('character', $character)
            ->setParameter('refType', CachedWalletJournalEntry::PLAYER_DONATION)
            ->orderBy('entry.date', 'ASC')
            ->getQuery()
            ->getResult());
    }

    /**
     * @return list<CachedWalletJournalEntry>
     */
    public function findIncomingDonationsMentioning(string $reference): array
    {
        return array_values($this->createQueryBuilder('entry')
            ->addSelect('character')
            ->join('entry.character', 'character')
            ->andWhere('entry.refType = :refType')
            ->andWhere('UPPER(entry.reason) LIKE :reference')
            ->setParameter('refType', CachedWalletJournalEntry::PLAYER_DONATION)
            ->setParameter('reference', '%'.strtoupper($reference).'%')
            ->getQuery()
            ->getResult());
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<PlanetaryTaxDay>
     */
    public function planetaryTaxesByColonyAndDay(array $characters, \DateTimeImmutable $since): array
    {
        if ($characters === []) {
            return [];
        }

        $entries = $this->createQueryBuilder('entry')
            ->addSelect('character')
            ->join('entry.character', 'character')
            ->andWhere('entry.character IN (:characters)')
            ->andWhere('entry.refType IN (:refTypes)')
            ->andWhere('entry.contextId IS NOT NULL')
            ->andWhere('entry.date >= :since')
            ->setParameter('characters', $characters)
            ->setParameter('refTypes', CachedWalletJournalEntry::PLANETARY_TAX_REF_TYPES)
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();

        $sums = [];
        foreach ($entries as $entry) {
            $eveCharacterId = $entry->getCharacter()->getEveCharacterId();
            $planetId = $entry->getContextId();
            $day = $entry->getDate()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d');
            $key = $day.'|'.$planetId.'|'.$eveCharacterId;
            $sums[$key] ??= ['eveCharacterId' => $eveCharacterId, 'planetId' => $planetId, 'day' => $day, 'import' => 0.0, 'export' => 0.0];
            $kind = $entry->getRefType() === CachedWalletJournalEntry::PLANETARY_IMPORT_TAX ? 'import' : 'export';
            $sums[$key][$kind] -= $entry->getAmount();
        }

        $rows = array_map(
            static fn (array $sum): PlanetaryTaxDay => new PlanetaryTaxDay($sum['eveCharacterId'], $sum['planetId'], $sum['day'], $sum['import'], $sum['export']),
            array_values($sums),
        );
        usort($rows, static fn (PlanetaryTaxDay $a, PlanetaryTaxDay $b): int => [$a->day, $a->planetId, $a->eveCharacterId] <=> [$b->day, $b->planetId, $b->eveCharacterId]);

        return $rows;
    }
}
