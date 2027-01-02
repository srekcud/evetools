<?php

declare(strict_types=1);

namespace App\Repository\Sde;

use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MapSolarSystem>
 */
class MapSolarSystemRepository extends ServiceEntityRepository
{
    private const float LOWEST_HIGH_SEC_TRUE_SECURITY = 0.45;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MapSolarSystem::class);
    }

    public function findBySolarSystemId(int $solarSystemId): ?MapSolarSystem
    {
        return $this->find($solarSystemId);
    }

    /**
     * @return MapSolarSystem[]
     */
    /**
     * @return list<array<string, mixed>>
     */
    public function searchByName(string $query, int $limit = 10): array
    {
        $lowerQuery = mb_strtolower($query);

        $conn = $this->getEntityManager()->getConnection();

        $sql = <<<'SQL'
            SELECT s.solar_system_id, s.solar_system_name, s.security, s.region_id,
                   r.region_name
            FROM sde_map_solar_systems s
            JOIN sde_map_constellations c ON s.constellation_id = c.constellation_id
            JOIN sde_map_regions r ON c.region_id = r.region_id
            WHERE LOWER(s.solar_system_name) LIKE :contains
            ORDER BY
                CASE
                    WHEN LOWER(s.solar_system_name) = :exact THEN 0
                    WHEN LOWER(s.solar_system_name) LIKE :starts THEN 1
                    ELSE 2
                END,
                s.solar_system_name ASC
            LIMIT :lim
        SQL;

        return $conn->fetchAllAssociative($sql, [
            'exact' => $lowerQuery,
            'starts' => $lowerQuery . '%',
            'contains' => '%' . $lowerQuery . '%',
            'lim' => $limit,
        ], [
            'lim' => \Doctrine\DBAL\ParameterType::INTEGER,
        ]);
    }

    /**
     * @param array<int> $solarSystemIds
     *
     * @return array<int, array{solarSystemId: int, solarSystemName: string, security: float, regionId: int, regionName: string, x: float|null, z: float|null, x2d: float|null, y2d: float|null}> keyed by solar system id
     */
    public function findWithRegionBySolarSystemIds(array $solarSystemIds): array
    {
        if ([] === $solarSystemIds) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('s.solarSystemId', 's.solarSystemName', 's.security', 's.regionId', 'r.regionName', 's.x', 's.z', 's.x2d', 's.y2d')
            ->from(MapSolarSystem::class, 's')
            ->innerJoin(MapRegion::class, 'r', 'WITH', 'r.regionId = s.regionId')
            ->where('s.solarSystemId IN (:solarSystemIds)')
            ->setParameter('solarSystemIds', $solarSystemIds)
            ->getQuery()
            ->getArrayResult();

        $systemsById = [];
        foreach ($rows as $row) {
            $systemsById[$row['solarSystemId']] = $row;
        }

        return $systemsById;
    }

    /**
     * @return list<array{solarSystemId: int, solarSystemName: string}>
     */
    public function findAllNames(): array
    {
        return array_values($this->createQueryBuilder('s')
            ->select('s.solarSystemId', 's.solarSystemName')
            ->orderBy('s.solarSystemId', 'ASC')
            ->getQuery()
            ->getArrayResult());
    }

    /**
     * @return list<int>
     */
    public function findHighSecuritySolarSystemIds(): array
    {
        $rows = $this->createQueryBuilder('s')
            ->select('s.solarSystemId')
            ->where('s.security >= :lowestHighSecurity')
            ->setParameter('lowestHighSecurity', self::LOWEST_HIGH_SEC_TRUE_SECURITY)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(intval(...), $rows));
    }
}
