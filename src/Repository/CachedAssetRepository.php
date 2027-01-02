<?php

declare(strict_types=1);

namespace App\Repository;

use App\Constant\EveConstants;
use App\Entity\CachedAsset;
use App\Entity\Character;
use App\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CachedAsset>
 * @phpstan-import-type CachedAssetRow from CachedAsset
 */
class CachedAssetRepository extends ServiceEntityRepository
{
    /** EVE nesting is shallow (hangar > ship > container); the bound also stops on cycles in cached data. */
    public const int MAX_CONTAINER_DEPTH = 5;

    private const string ITEM_NAME_KEY_SQL = "LOWER(BTRIM(a.item_name, E' \\t\\n\\r\\x0B'))";

    private const string ROW_COLUMNS_SQL = 'a.id, a.item_id, a.type_id, a.type_name, a.quantity, a.location_id, a.location_name, a.location_type, '
        . 'a.location_flag, a.division_name, a.corporation_id, a.is_corporation_asset, a.cached_at, '
        . 'a.location_owner_corporation_id, a.solar_system_id, a.solar_system_name, a.item_name, a.is_singleton';

    private const string HANGAR_SELECT_SQL = <<<SQL
        SELECT %s
        FROM cached_assets a
        WHERE a.corporation_id = :corporationId
          AND a.is_corporation_asset = true
          AND a.location_flag IN (:flags)
          %s
        ORDER BY a.location_name ASC, a.type_name ASC
    SQL;

    private const string CONTENTS_SELECT_SQL = <<<SQL
        SELECT %s
        FROM cached_assets a
        WHERE a.corporation_id = :corporationId
          AND a.is_corporation_asset = true
          AND a.location_type = 'item'
          AND a.location_id IN (:containerItemIds)
        ORDER BY a.type_name ASC
    SQL;

    private const string OWNED_ASSETS_SELECT_SQL = <<<SQL
        SELECT a.*
        FROM cached_assets a
        JOIN characters c ON c.id = a.character_id
        WHERE c.user_id = :userId
          AND a.is_corporation_asset = false
    SQL;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CachedAsset::class);
    }

    public function save(CachedAsset $asset, bool $flush = false): void
    {
        $this->getEntityManager()->persist($asset);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(CachedAsset $asset, bool $flush = false): void
    {
        $this->getEntityManager()->remove($asset);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return CachedAsset[]
     */
    public function findByCharacter(Character $character): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.character = :character')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('character', $character)
            ->orderBy('a.locationName', 'ASC')
            ->addOrderBy('a.typeName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<int> $itemIds
     *
     * @return array<int, CachedAsset> corporation assets indexed by item id
     */
    public function findCorporationByItemIds(int $corporationId, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $assets = $this->createQueryBuilder('a')
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->andWhere('a.itemId IN (:itemIds)')
            ->setParameter('corporationId', $corporationId)
            ->setParameter('itemIds', $itemIds)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($assets as $asset) {
            $indexed[$asset->getItemId()] = $asset;
        }

        return $indexed;
    }

    /**
     * @param list<int> $itemIds
     *
     * @return array<int, CachedAsset> personal assets indexed by item id
     */
    public function findPersonalByItemIds(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $assets = $this->createQueryBuilder('a')
            ->where('a.itemId IN (:itemIds)')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('itemIds', $itemIds)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($assets as $asset) {
            $indexed[$asset->getItemId()] = $asset;
        }

        return $indexed;
    }

    /**
     * @param list<Character> $characters
     * @param list<int>       $itemIds
     *
     * @return array<string, array<int, CachedAsset>> personal assets indexed by character id then item id
     */
    public function findPersonalOfCharactersByItemIds(array $characters, array $itemIds): array
    {
        if ($characters === [] || $itemIds === []) {
            return [];
        }

        $assets = $this->createQueryBuilder('a')
            ->where('a.character IN (:characters)')
            ->andWhere('a.isCorporationAsset = false')
            ->andWhere('a.itemId IN (:itemIds)')
            ->setParameter('characters', $characters)
            ->setParameter('itemIds', $itemIds)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($assets as $asset) {
            $indexed[$asset->getCharacter()->getId()->toRfc4122()][$asset->getItemId()] = $asset;
        }

        return $indexed;
    }

    /**
     * @param list<Character> $characters
     * @param list<int>       $locationIds
     *
     * @return array<string, array<int, string>> location names of personal assets indexed by character id then location id
     */
    public function findPersonalLocationNamesOfCharacters(array $characters, array $locationIds): array
    {
        if ($characters === [] || $locationIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('a')
            ->select('DISTINCT IDENTITY(a.character) AS characterId', 'a.locationId AS locationId', 'a.locationName AS locationName')
            ->where('a.character IN (:characters)')
            ->andWhere('a.isCorporationAsset = false')
            ->andWhere('a.locationId IN (:locationIds)')
            ->andWhere('a.locationName IS NOT NULL')
            ->setParameter('characters', $characters)
            ->setParameter('locationIds', $locationIds)
            ->getQuery()
            ->getScalarResult();

        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(string) $row['characterId']][(int) $row['locationId']] = (string) $row['locationName'];
        }

        return $indexed;
    }

    public function hasCharacterAssets(Character $character): bool
    {
        return $this->createQueryBuilder('a')
            ->select('a.id')
            ->where('a.character = :character')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('character', $character)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function userHasPersonalAssetAtLocation(User $user, int $locationId): bool
    {
        return $this->createQueryBuilder('a')
            ->select('a.id')
            ->join('a.character', 'c')
            ->where('c.user = :user')
            ->andWhere('a.locationId = :locationId')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('user', $user)
            ->setParameter('locationId', $locationId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /**
     * @return CachedAsset[]
     */
    public function findByCharacterAndLocation(Character $character, int $locationId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.character = :character')
            ->andWhere('a.locationId = :locationId')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('character', $character)
            ->setParameter('locationId', $locationId)
            ->orderBy('a.typeName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<int>
     */
    public function findDistinctTypeIds(): array
    {
        $rows = $this->createQueryBuilder('a')
            ->select('DISTINCT a.typeId AS typeId')
            ->orderBy('a.typeId', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): int => (int) $row['typeId'], $rows));
    }

    /**
     * @return CachedAsset[]
     */
    public function findByCorporationId(int $corporationId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->setParameter('corporationId', $corporationId)
            ->orderBy('a.locationName', 'ASC')
            ->addOrderBy('a.typeName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function hasPersonalAssetsOf(User $user): bool
    {
        return $this->createQueryBuilder('a')
            ->select('a.id')
            ->join('a.character', 'c')
            ->where('c.user = :user')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('user', $user)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    public function lastCachedAtOfCorporationAssets(int $corporationId): ?\DateTimeImmutable
    {
        $lastCachedAt = $this->createQueryBuilder('a')
            ->select('MAX(a.cachedAt)')
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->setParameter('corporationId', $corporationId)
            ->getQuery()
            ->getSingleScalarResult();

        return $lastCachedAt === null ? null : new \DateTimeImmutable((string) $lastCachedAt);
    }

    public function hasCorporationAssets(int $corporationId): bool
    {
        return $this->createQueryBuilder('a')
            ->select('a.id')
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->setParameter('corporationId', $corporationId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }

    /**
     * @param int[] $divisionNumbers Division numbers (1-7)
     * @return CachedAsset[]
     */
    public function findByCorporationAndDivisions(int $corporationId, array $divisionNumbers): array
    {
        return $this->readHangar($corporationId, $divisionNumbers, null);
    }

    /**
     * Filter by division name AND restrict to visible division flags.
     *
     * @param int[] $divisionNumbers Division numbers (1-7)
     * @return CachedAsset[]
     */
    public function findByCorporationDivisionNameAndFlags(int $corporationId, string $divisionName, array $divisionNumbers): array
    {
        return $this->readHangar($corporationId, $divisionNumbers, $divisionName);
    }

    /**
     * @param int[] $divisionNumbers
     * @return CachedAsset[]
     */
    private function readHangar(int $corporationId, array $divisionNumbers, ?string $divisionName): array
    {
        $parameters = ['corporationId' => $corporationId, 'flags' => self::divisionNumbersToFlags($divisionNumbers)];
        $types = ['flags' => ArrayParameterType::STRING];
        $divisionNameClause = '';
        if (null !== $divisionName) {
            $divisionNameClause = 'AND a.division_name = :divisionName';
            $parameters['divisionName'] = $divisionName;
        }

        /** @var list<CachedAssetRow> $rows */
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            sprintf(self::HANGAR_SELECT_SQL, self::ROW_COLUMNS_SQL, $divisionNameClause),
            $parameters,
            $types,
        );

        return array_map(CachedAsset::readFromRow(...), $rows);
    }

    /**
     * Items stored inside the given containers, and inside containers nested in them.
     * ESI points a contained item's location_id at its container's item_id and does not
     * repeat the hangar flag, so contents can only be found through that parent chain.
     *
     * @param int[] $containerItemIds
     * @return CachedAsset[]
     */
    public function findContentsOfContainers(int $corporationId, array $containerItemIds, int $maxDepth = self::MAX_CONTAINER_DEPTH): array
    {
        $contents = [];

        for ($depth = 0; $depth < $maxDepth && $containerItemIds !== []; ++$depth) {
            /** @var list<CachedAssetRow> $rows */
            $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
                sprintf(self::CONTENTS_SELECT_SQL, self::ROW_COLUMNS_SQL),
                ['corporationId' => $corporationId, 'containerItemIds' => $containerItemIds],
                ['containerItemIds' => ArrayParameterType::INTEGER],
            );
            $level = array_map(CachedAsset::readFromRow(...), $rows);

            $contents = [...$contents, ...$level];
            $containerItemIds = array_map(static fn (CachedAsset $asset): int => $asset->getItemId(), $level);
        }

        return $contents;
    }

    /**
     * @param list<string> $nameKeys
     * @return list<CachedAsset>
     */
    public function findCorporationAssetsNamed(int $corporationId, array $nameKeys): array
    {
        if ($nameKeys === []) {
            return [];
        }

        $mapping = new ResultSetMappingBuilder($this->getEntityManager());
        $mapping->addRootEntityFromClassMetadata(CachedAsset::class, 'a');

        /** @var list<CachedAsset> $assets */
        $assets = $this->getEntityManager()->createNativeQuery(
            sprintf(
                'SELECT %s FROM cached_assets a WHERE a.corporation_id = :corporationId AND a.is_corporation_asset = true AND a.item_name IS NOT NULL AND %s IN (:nameKeys)',
                $mapping->generateSelectClause(['a' => 'a']),
                self::ITEM_NAME_KEY_SQL,
            ),
            $mapping,
        )
            ->setParameter('corporationId', $corporationId)
            ->setParameter('nameKeys', $nameKeys, ArrayParameterType::STRING)
            ->getResult();

        return $assets;
    }

    /**
     * @param int[] $divisionNumbers
     * @return string[]
     */
    private static function divisionNumbersToFlags(array $divisionNumbers): array
    {
        return array_map(
            static fn (int $n): string => "CorpSAG{$n}",
            $divisionNumbers,
        );
    }

    /**
     * Get distinct division numbers and names for a corporation from cached assets.
     *
     * @return array<int, string> Division number => division name (e.g. [1 => 'Minerals', 3 => 'Ships'])
     */
    public function findDistinctDivisions(int $corporationId): array
    {
        $results = $this->createQueryBuilder('a')
            ->select('DISTINCT a.locationFlag, a.divisionName')
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->andWhere('a.locationFlag LIKE :sagPrefix')
            ->setParameter('corporationId', $corporationId)
            ->setParameter('sagPrefix', 'CorpSAG%')
            ->getQuery()
            ->getResult();

        $divisions = [];
        foreach ($results as $row) {
            if (preg_match('/^CorpSAG(\d+)$/', $row['locationFlag'], $matches)) {
                $divisionNumber = (int) $matches[1];
                $divisions[$divisionNumber] = $row['divisionName'] ?? "Division {$divisionNumber}";
            }
        }

        ksort($divisions);

        return $divisions;
    }

    public function deleteByCharacter(Character $character): int
    {
        return $this->createQueryBuilder('a')
            ->delete()
            ->where('a.character = :character')
            ->andWhere('a.isCorporationAsset = false')
            ->setParameter('character', $character)
            ->getQuery()
            ->execute();
    }

    public function deleteByCorporationId(int $corporationId): int
    {
        return $this->createQueryBuilder('a')
            ->delete()
            ->where('a.corporationId = :corporationId')
            ->andWhere('a.isCorporationAsset = true')
            ->setParameter('corporationId', $corporationId)
            ->getQuery()
            ->execute();
    }

    /**
     * Aggregate personal asset quantities by typeId across all user characters.
     *
     * @return array<int, int> typeId => totalQuantity
     */
    public function getAggregatedQuantitiesByUser(User $user, bool $excludeAssetSafety = false): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $source = $excludeAssetSafety ? self::usablePersonalAssetsSql() : self::personalAssetsSql();

        $sql = <<<SQL
            {$source}
            SELECT a.type_id, SUM(a.quantity) AS total_qty
            FROM personal_assets a
            GROUP BY a.type_id
        SQL;

        $rows = $conn->fetchAllAssociative($sql, ['userId' => $user->getId()] + self::usabilityParameters($excludeAssetSafety));

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['type_id']] = (int) $row['total_qty'];
        }

        return $result;
    }

    /**
     * Aggregate personal asset quantities by typeId with location breakdown.
     *
     * @return array<int, array{total: int, locations: list<array{locationId: int, locationName: string, systemName: string|null, quantity: int}>}>
     */
    public function getQuantitiesByUserWithLocations(User $user): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $source = self::rootedPersonalAssetsSql();

        $sql = <<<SQL
            {$source}
            SELECT a.type_id, a.location_id, a.location_name, a.solar_system_name, SUM(a.quantity) AS qty
            FROM rooted_assets a
            GROUP BY a.type_id, a.location_id, a.location_name, a.solar_system_name
            ORDER BY a.type_id, qty DESC
        SQL;

        $rows = $conn->fetchAllAssociative($sql, ['userId' => $user->getId()] + self::usabilityParameters(true));

        $result = [];
        foreach ($rows as $row) {
            $typeId = (int) $row['type_id'];
            if (!isset($result[$typeId])) {
                $result[$typeId] = ['total' => 0, 'locations' => []];
            }
            $qty = (int) $row['qty'];
            $result[$typeId]['total'] += $qty;
            $result[$typeId]['locations'][] = [
                'locationId' => (int) $row['location_id'],
                'locationName' => $row['location_name'] ?? 'Unknown',
                'systemName' => $row['solar_system_name'],
                'quantity' => $qty,
            ];
        }

        return $result;
    }

    /**
     * @return list<array{locationId: int, locationName: string, systemName: string|null}>
     */
    public function getPersonalLocationsOfUser(User $user): array
    {
        $source = self::rootedPersonalAssetsSql();

        $sql = <<<SQL
            {$source}
            SELECT DISTINCT a.location_id, a.location_name, a.solar_system_name
            FROM rooted_assets a
            ORDER BY a.location_name, a.location_id
        SQL;

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, ['userId' => $user->getId()] + self::usabilityParameters(true));

        return array_map(
            static fn (array $row): array => [
                'locationId' => (int) $row['location_id'],
                'locationName' => $row['location_name'] ?? 'Unknown',
                'systemName' => $row['solar_system_name'],
            ],
            $rows,
        );
    }

    private static function personalAssetsSql(): string
    {
        $ownedAssets = self::OWNED_ASSETS_SELECT_SQL;

        return "WITH personal_assets AS ({$ownedAssets})";
    }

    private static function usablePersonalAssetsSql(): string
    {
        $ownedAssets = self::OWNED_ASSETS_SELECT_SQL;

        return <<<SQL
            WITH RECURSIVE owned_assets AS NOT MATERIALIZED ({$ownedAssets}),
            asset_safety_items (item_id, depth) AS (
                SELECT item_id, 0
                FROM owned_assets
                WHERE location_flag = :assetSafetyFlag
                UNION ALL
                SELECT child.item_id, parent.depth + 1
                FROM owned_assets child
                JOIN asset_safety_items parent ON child.location_id = parent.item_id
                WHERE child.location_type = 'item'
                  AND parent.depth < :maxDepth
            ),
            personal_assets AS (
                SELECT o.*
                FROM owned_assets o
                WHERE o.item_id NOT IN (SELECT item_id FROM asset_safety_items)
            )
        SQL;
    }

    private static function rootedPersonalAssetsSql(): string
    {
        $usableAssets = self::usablePersonalAssetsSql();

        return <<<SQL
            {$usableAssets},
            ancestry AS (
                SELECT id, type_id, quantity, location_id, location_name, solar_system_name, location_type, 0 AS depth
                FROM personal_assets
                UNION ALL
                SELECT child.id, child.type_id, child.quantity, parent.location_id, parent.location_name, parent.solar_system_name, parent.location_type, child.depth + 1
                FROM ancestry child
                JOIN personal_assets parent ON parent.item_id = child.location_id
                WHERE child.location_type = 'item'
                  AND child.depth < :maxDepth
            ),
            rooted_assets AS (
                SELECT DISTINCT ON (id) *
                FROM ancestry
                ORDER BY id, depth DESC
            )
        SQL;
    }

    /**
     * @return array<string, int|string>
     */
    private static function usabilityParameters(bool $excludeAssetSafety): array
    {
        return $excludeAssetSafety
            ? ['assetSafetyFlag' => EveConstants::ASSET_SAFETY_LOCATION_FLAG, 'maxDepth' => self::MAX_CONTAINER_DEPTH]
            : [];
    }
}
