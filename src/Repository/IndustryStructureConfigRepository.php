<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<IndustryStructureConfig>
 */
class IndustryStructureConfigRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ReadMemory $memory)
    {
        parent::__construct($registry, IndustryStructureConfig::class);
    }

    /**
     * @return IndustryStructureConfig[]
     */
    public function findByUser(User $user): array
    {
        return $this->memory->remember(self::class, $user->getId()?->toRfc4122() ?? spl_object_id($user), fn (): array => $this->readByUser($user));
    }

    /**
     * @return IndustryStructureConfig[]
     */
    private function readByUser(User $user): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.user = :user')
            ->andWhere('s.isDeleted = false')
            ->setParameter('user', $user)
            ->orderBy('s.isDefault', 'DESC')
            ->addOrderBy('s.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<IndustryStructureConfig>
     */
    public function findProductionStructuresWithSolarSystem(): array
    {
        /** @var list<IndustryStructureConfig> $configurations */
        $configurations = $this->createQueryBuilder('s')
            ->where('s.isDeleted = false')
            ->andWhere('s.solarSystemId IS NOT NULL')
            ->andWhere('s.structureType != :npcStation')
            ->setParameter('npcStation', IndustryStructureConfig::NPC_STATION_STRUCTURE_TYPE)
            ->getQuery()
            ->getResult();

        return $configurations;
    }

    public function findByUserAndLocationId(User $user, int $locationId): ?IndustryStructureConfig
    {
        return $this->createQueryBuilder('s')
            ->where('s.user = :user')
            ->andWhere('s.locationId = :locationId')
            ->andWhere('s.isDeleted = false')
            ->setParameter('user', $user)
            ->setParameter('locationId', $locationId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findDeletedByUserAndLocationId(User $user, int $locationId): ?IndustryStructureConfig
    {
        return $this->createQueryBuilder('s')
            ->where('s.user = :user')
            ->andWhere('s.locationId = :locationId')
            ->andWhere('s.isDeleted = true')
            ->setParameter('user', $user)
            ->setParameter('locationId', $locationId)
            ->orderBy('s.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByLocationId(int $locationId): ?IndustryStructureConfig
    {
        return $this->createQueryBuilder('s')
            ->where('s.locationId = :locationId')
            ->andWhere('s.isDeleted = false')
            ->setParameter('locationId', $locationId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function clearDefaultForUser(User $user): void
    {
        $this->createQueryBuilder('s')
            ->update()
            ->set('s.isDefault', 'false')
            ->where('s.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }

    /**
     * Find the corporation structures shared by the OTHER members of the corporation.
     * Rows soft-deleted by their owner stay shared; the given user's own rows (deleted or not) are never listed.
     *
     * @return IndustryStructureConfig[] Indexed by locationId
     */
    public function findCorporationSharedStructures(int $corporationId, User $excludeUser): array
    {
        $configs = $this->createQueryBuilder('s')
            ->where('s.corporationId = :corporationId')
            ->andWhere('s.isCorporationStructure = true')
            ->andWhere('s.locationId IS NOT NULL')
            ->andWhere('s.user != :excludeUser')
            ->setParameter('corporationId', $corporationId)
            ->setParameter('excludeUser', $excludeUser)
            ->orderBy('s.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        // Group by locationId, keeping only the most recent
        $result = [];
        foreach ($configs as $config) {
            $locId = $config->getLocationId();
            if ($locId !== null && !isset($result[$locId])) {
                $result[$locId] = $config;
            }
        }

        return $result;
    }

    public function removeUserFromHiddenByUsers(string $userId): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                UPDATE industry_structure_configs
                SET hidden_by_users = (
                    SELECT COALESCE(json_agg(hidden_user_id), '[]'::json)
                    FROM json_array_elements_text(hidden_by_users) AS hidden_user_id
                    WHERE hidden_user_id <> :userId
                )
                WHERE hidden_by_users::jsonb @> jsonb_build_array(CAST(:userId AS text))
                SQL,
            ['userId' => $userId],
        );
    }
}
