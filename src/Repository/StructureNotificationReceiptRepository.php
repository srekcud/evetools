<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StructureNotificationReceipt;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StructureNotificationReceipt>
 */
class StructureNotificationReceiptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StructureNotificationReceipt::class);
    }

    public function hasReceipt(User $user, int $notificationId): bool
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.user = :user')
            ->andWhere('r.notificationId = :notificationId')
            ->setParameter('user', $user)
            ->setParameter('notificationId', $notificationId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function deleteOlderThan(\DateTimeImmutable $threshold): int
    {
        return $this->createQueryBuilder('r')
            ->delete()
            ->where('r.receivedAt < :threshold')
            ->setParameter('threshold', $threshold)
            ->getQuery()
            ->execute();
    }
}
