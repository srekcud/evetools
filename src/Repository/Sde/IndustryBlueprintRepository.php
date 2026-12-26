<?php

declare(strict_types=1);

namespace App\Repository\Sde;

use App\Entity\Sde\IndustryBlueprint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IndustryBlueprint>
 */
class IndustryBlueprintRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IndustryBlueprint::class);
    }

    /**
     * @param list<int> $productTypeIds
     *
     * @return array<int, int> max runs per job by product typeId, for the products a manufacturing blueprint or a reaction formula builds
     */
    public function maxProductionLimitsByProduct(array $productTypeIds): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT p.product_type_id, MAX(b.max_production_limit) AS max_production_limit
            FROM sde_industry_activity_products p
            JOIN sde_industry_blueprints b ON b.type_id = p.type_id
            WHERE p.activity_id IN (1, 11) AND p.product_type_id IN (:productTypeIds)
            GROUP BY p.product_type_id',
            ['productTypeIds' => $productTypeIds],
            ['productTypeIds' => ArrayParameterType::INTEGER],
        );

        $limits = [];
        foreach ($rows as $row) {
            $limits[(int) $row['product_type_id']] = (int) $row['max_production_limit'];
        }

        return $limits;
    }
}
