<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainerAlert;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IndustryProjectContainerAlert>
 */
class IndustryProjectContainerAlertRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IndustryProjectContainerAlert::class);
    }

    /**
     * @return list<IndustryProjectContainerAlert>
     */
    public function findByProject(IndustryProject $project): array
    {
        return $this->findBy(['project' => $project]);
    }
}
