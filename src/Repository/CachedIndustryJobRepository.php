<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CachedIndustryJob>
 */
class CachedIndustryJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CachedIndustryJob::class);
    }

    public function findByJobId(int $jobId): ?CachedIndustryJob
    {
        return $this->findOneBy(['jobId' => $jobId]);
    }

    /**
     * @param list<int> $jobIds
     *
     * @return array<int, CachedIndustryJob> indexed by job id
     */
    public function findByJobIds(array $jobIds): array
    {
        if ([] === $jobIds) {
            return [];
        }

        $jobs = $this->createQueryBuilder('j')
            ->where('j.jobId IN (:jobIds)')
            ->setParameter('jobIds', $jobIds)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($jobs as $job) {
            $indexed[$job->getJobId()] = $job;
        }

        return $indexed;
    }

    /**
     * Find active jobs for a character.
     *
     * @return CachedIndustryJob[]
     */
    public function findActiveJobsByCharacter(Character $character): array
    {
        return $this->createQueryBuilder('j')
            ->where('j.character = :character')
            ->andWhere('j.status IN (:statuses)')
            ->setParameter('character', $character)
            ->setParameter('statuses', [CachedIndustryJob::STATUS_ACTIVE, CachedIndustryJob::STATUS_PAUSED, CachedIndustryJob::STATUS_READY])
            ->orderBy('j.endDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<Character> $characters
     *
     * @return array<int, \DateTimeImmutable> newest cache date of the jobs of each character that has any, by EVE character id
     */
    public function newestCachedAtByEveCharacterId(array $characters): array
    {
        if ([] === $characters) {
            return [];
        }

        $rows = $this->createQueryBuilder('j')
            ->select('c.eveCharacterId AS eveCharacterId', 'MAX(j.cachedAt) AS newestCachedAt')
            ->join('j.character', 'c')
            ->where('j.character IN (:characters)')
            ->setParameter('characters', $characters)
            ->groupBy('c.eveCharacterId')
            ->getQuery()
            ->getArrayResult();

        $newest = [];
        foreach ($rows as $row) {
            $newest[(int) $row['eveCharacterId']] = new \DateTimeImmutable($row['newestCachedAt']);
        }

        return $newest;
    }

    public function latestEndDateAtStructure(Character $character, int $structureId): ?\DateTimeImmutable
    {
        $job = $this->createQueryBuilder('j')
            ->where('j.character = :character')
            ->andWhere('j.stationId = :structureId')
            ->setParameter('character', $character)
            ->setParameter('structureId', $structureId)
            ->orderBy('j.endDate', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $job?->getEndDate();
    }

    /**
     * @param list<Character> $characters
     *
     * @return array<string, array<int, \DateTimeImmutable>> latest end date by character id (RFC 4122), by structure id
     */
    public function latestEndDatesByCharacterAndStructure(array $characters): array
    {
        if ([] === $characters) {
            return [];
        }

        $rows = $this->createQueryBuilder('j')
            ->select('IDENTITY(j.character) AS characterId', 'j.stationId AS stationId', 'MAX(j.endDate) AS latestEndDate')
            ->where('j.character IN (:characters)')
            ->andWhere('j.stationId IS NOT NULL')
            ->setParameter('characters', $characters)
            ->groupBy('j.character', 'j.stationId')
            ->getQuery()
            ->getArrayResult();

        $endDates = [];
        foreach ($rows as $row) {
            $endDates[(string) $row['characterId']][(int) $row['stationId']] = new \DateTimeImmutable($row['latestEndDate']);
        }

        return $endDates;
    }

    /**
     * @param list<int> $blueprintItemIds
     *
     * @return list<int>
     */
    public function findBlueprintItemIdsInProgress(array $blueprintItemIds): array
    {
        if ($blueprintItemIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('j')
            ->select('DISTINCT j.blueprintId')
            ->where('j.blueprintId IN (:blueprintItemIds)')
            ->andWhere('j.status IN (:statuses)')
            ->setParameter('blueprintItemIds', $blueprintItemIds)
            ->setParameter('statuses', [CachedIndustryJob::STATUS_ACTIVE, CachedIndustryJob::STATUS_PAUSED, CachedIndustryJob::STATUS_READY])
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), $rows));
    }

    public function claimCompletionNotification(int $jobId, \DateTimeImmutable $claimedAt): bool
    {
        return $this->createQueryBuilder('j')
            ->update()
            ->set('j.completionNotifiedAt', ':claimedAt')
            ->where('j.jobId = :jobId')
            ->andWhere('j.completionNotifiedAt IS NULL')
            ->setParameter('claimedAt', $claimedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('jobId', $jobId)
            ->getQuery()
            ->execute() === 1;
    }

    public function releaseCompletionNotification(int $jobId): void
    {
        $this->createQueryBuilder('j')
            ->update()
            ->set('j.completionNotifiedAt', 'NULL')
            ->where('j.jobId = :jobId')
            ->setParameter('jobId', $jobId)
            ->getQuery()
            ->execute();
    }

    public function deleteByCharacter(Character $character): void
    {
        $this->createQueryBuilder('j')
            ->delete()
            ->where('j.character = :character')
            ->setParameter('character', $character)
            ->getQuery()
            ->execute();
    }

    /**
     * Find jobs of the given ESI activities matching a blueprint type ID.
     *
     * @param int                     $blueprintTypeId Blueprint to match
     * @param list<int>               $activityIds     ESI activity ids
     * @param list<\Symfony\Component\Uid\Uuid|int|null> $characterIds Characters to search
     * @param int|null                $targetRuns      If provided, only return jobs with exact run match
     * @param \DateTimeImmutable|null $startedAfter    Only match jobs started after this date
     *
     * @return CachedIndustryJob[]
     */
    public function findJobsByBlueprintAndActivities(
        int $blueprintTypeId,
        array $activityIds,
        array $characterIds,
        ?int $targetRuns = null,
        ?\DateTimeImmutable $startedAfter = null,
    ): array {
        $qb = $this->createQueryBuilder('j')
            ->where('j.blueprintTypeId = :bpId')
            ->andWhere('j.activityId IN (:activityIds)')
            ->andWhere('j.character IN (:chars)')
            ->andWhere('j.status NOT IN (:statusesWithoutOutput)')
            ->setParameter('bpId', $blueprintTypeId)
            ->setParameter('activityIds', $activityIds)
            ->setParameter('chars', $characterIds)
            ->setParameter('statusesWithoutOutput', CachedIndustryJob::STATUSES_WITHOUT_OUTPUT);

        if ($startedAfter !== null) {
            $qb->andWhere('j.startDate >= :startedAfter')
                ->setParameter('startedAfter', $startedAfter);
        }

        // STRICT: only return exact matches
        if ($targetRuns !== null) {
            $qb->andWhere('j.runs = :targetRuns')
                ->setParameter('targetRuns', $targetRuns);
        }

        $qb->orderBy('j.startDate', 'ASC');

        return $qb->getQuery()->getResult();
    }

    /**
     * Find all jobs matching any of the given blueprint type IDs for the given characters.
     *
     * @param int[]                    $blueprintTypeIds
     * @param list<int>                $activityIds
     * @param list<\Symfony\Component\Uid\Uuid|int|null> $characterIds
     * @param \DateTimeImmutable|null  $startedAfter
     *
     * @return CachedIndustryJob[]
     */
    public function findByBlueprintsAndCharacters(
        array $blueprintTypeIds,
        array $activityIds,
        array $characterIds,
        ?\DateTimeImmutable $startedAfter = null,
    ): array {
        $qb = $this->createQueryBuilder('j')
            ->where('j.blueprintTypeId IN (:bpIds)')
            ->andWhere('j.activityId IN (:activityIds)')
            ->andWhere('j.character IN (:chars)')
            ->setParameter('bpIds', $blueprintTypeIds)
            ->setParameter('activityIds', $activityIds)
            ->setParameter('chars', $characterIds);

        if ($startedAfter !== null) {
            $qb->andWhere('j.startDate >= :startedAfter')
                ->setParameter('startedAfter', $startedAfter);
        }

        $qb->orderBy('j.startDate', 'DESC');

        return $qb->getQuery()->getResult();
    }
}
