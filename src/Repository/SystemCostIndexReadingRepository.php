<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SystemCostIndexReading;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SystemCostIndexReading>
 */
class SystemCostIndexReadingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SystemCostIndexReading::class);
    }

    /**
     * @param list<int> $solarSystemIds
     *
     * @return list<SystemCostIndexReading>
     */
    public function findSince(array $solarSystemIds, \DateTimeImmutable $since): array
    {
        if ([] === $solarSystemIds) {
            return [];
        }

        /** @var list<SystemCostIndexReading> $readings */
        $readings = $this->createQueryBuilder('r')
            ->where('r.solarSystemId IN (:solarSystemIds)')
            ->andWhere('r.readOn >= :since')
            ->setParameter('solarSystemIds', $solarSystemIds)
            ->setParameter('since', $since, Types::DATE_IMMUTABLE)
            ->orderBy('r.readOn', 'ASC')
            ->getQuery()
            ->getResult();

        return $readings;
    }

    public function deleteBefore(\DateTimeImmutable $day): int
    {
        return (int) $this->createQueryBuilder('r')
            ->delete()
            ->where('r.readOn < :day')
            ->setParameter('day', $day, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
