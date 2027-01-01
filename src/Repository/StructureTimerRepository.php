<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StructureTimer;
use App\Enum\StructureTimerKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<StructureTimer>
 */
class StructureTimerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StructureTimer::class);
    }

    /**
     * @param list<int> $corporationIds
     *
     * @return list<StructureTimer>
     */
    public function findByCorporations(array $corporationIds): array
    {
        if ($corporationIds === []) {
            return [];
        }

        return array_values($this->createQueryBuilder('timer')
            ->where('timer.corporationId IN (:corporationIds)')
            ->setParameter('corporationIds', $corporationIds)
            ->orderBy('timer.exitAt', 'ASC')
            ->addOrderBy('timer.id', 'ASC')
            ->getQuery()
            ->getResult());
    }

    public function findOfCorporation(Uuid $id, int $corporationId): ?StructureTimer
    {
        return $this->findOneBy(['id' => $id, 'corporationId' => $corporationId]);
    }

    public function findNearby(
        int $corporationId,
        StructureTimerKind $kind,
        ?int $structureId,
        ?int $structureTypeId,
        ?int $solarSystemId,
        \DateTimeImmutable $exitAt,
        int $toleranceSeconds,
    ): ?StructureTimer {
        $query = $this->createQueryBuilder('timer')
            ->where('timer.corporationId = :corporationId')
            ->andWhere('timer.kind = :kind')
            ->andWhere('timer.exitAt BETWEEN :earliest AND :latest')
            ->setParameter('corporationId', $corporationId)
            ->setParameter('kind', $kind)
            ->setParameter('earliest', $exitAt->modify(\sprintf('-%d seconds', $toleranceSeconds)))
            ->setParameter('latest', $exitAt->modify(\sprintf('+%d seconds', $toleranceSeconds)))
            ->setMaxResults(1);

        if ($structureId !== null) {
            $query->andWhere('timer.structureId = :structureId')->setParameter('structureId', $structureId);
        } else {
            $query->andWhere('timer.structureId IS NULL');
            $this->matchOrNull($query, 'structureTypeId', $structureTypeId);
            $this->matchOrNull($query, 'solarSystemId', $solarSystemId);
        }

        return $query->getQuery()->getOneOrNullResult();
    }

    /**
     * @return list<StructureTimer>
     */
    public function findDueForReminder(\DateTimeImmutable $now, int $leadSeconds): array
    {
        return array_values($this->createQueryBuilder('timer')
            ->where('timer.reminderSentAt IS NULL')
            ->andWhere('timer.exitAt > :now')
            ->andWhere('timer.exitAt <= :horizon')
            ->setParameter('now', $now)
            ->setParameter('horizon', $now->modify(\sprintf('+%d seconds', $leadSeconds)))
            ->orderBy('timer.exitAt', 'ASC')
            ->getQuery()
            ->getResult());
    }

    public function deleteExitedBefore(\DateTimeImmutable $threshold): int
    {
        return (int) $this->createQueryBuilder('timer')
            ->delete()
            ->where('timer.exitAt < :threshold')
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->execute();
    }

    private function matchOrNull(QueryBuilder $query, string $field, ?int $value): void
    {
        if ($value === null) {
            $query->andWhere(\sprintf('timer.%s IS NULL', $field));

            return;
        }

        $query->andWhere(\sprintf('timer.%1$s = :%1$s', $field))->setParameter($field, $value);
    }
}
