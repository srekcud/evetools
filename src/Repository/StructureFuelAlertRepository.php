<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\StructureFuelAlert;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StructureFuelAlert>
 */
class StructureFuelAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StructureFuelAlert::class);
    }
}
