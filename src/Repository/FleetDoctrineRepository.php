<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FleetDoctrine;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<FleetDoctrine>
 */
class FleetDoctrineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FleetDoctrine::class);
    }

    /**
     * @return list<FleetDoctrine>
     */
    public function findByOwner(User $owner): array
    {
        return $this->createQueryBuilder('doctrine')
            ->addSelect('fit')
            ->leftJoin('doctrine.fits', 'fit')
            ->where('doctrine.owner = :owner')
            ->setParameter('owner', $owner)
            ->orderBy('doctrine.createdAt', 'DESC')
            ->addOrderBy('doctrine.id', 'DESC')
            ->addOrderBy('fit.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOwned(Uuid $id, User $owner): ?FleetDoctrine
    {
        return $this->createQueryBuilder('doctrine')
            ->addSelect('fit')
            ->leftJoin('doctrine.fits', 'fit')
            ->where('doctrine.id = :id')
            ->andWhere('doctrine.owner = :owner')
            ->setParameter('id', $id, UuidType::NAME)
            ->setParameter('owner', $owner)
            ->orderBy('fit.id', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countByOwner(User $owner): int
    {
        return $this->count(['owner' => $owner]);
    }
}
