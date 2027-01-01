<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FleetDoctrineFit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FleetDoctrineFit>
 */
class FleetDoctrineFitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FleetDoctrineFit::class);
    }
}
