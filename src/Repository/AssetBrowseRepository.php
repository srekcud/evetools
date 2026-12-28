<?php

declare(strict_types=1);

namespace App\Repository;

use App\Constant\EveConstants;
use App\Dto\Assets\AssetScope;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

class AssetBrowseRepository
{
    private const int MAX_CONTAINER_DEPTH = 5;

    private const int DIVISION_LEVEL = 0;
    private const int LOCATION_LEVEL = 1;
    private const int TOTAL_LEVEL = 3;

    private const string UNRESOLVED_LOCATION_TYPE = 'other';
    private const string CUSTOMS_OFFICE_CONDITION = 'root_location_type = :locationType AND (root_location_name LIKE :structurePrefix OR root_location_name LIKE :locationPrefix)';

    private const string SEARCH_ESCAPE = '!';
    private const string ACCENTED_LETTERS = 'àáâãäåçèéêëìíîïñòóôõöùúûüýÿÀÁÂÃÄÅÇÈÉÊËÌÍÎÏÑÒÓÔÕÖÙÚÛÜÝ';
    private const string PLAIN_LETTERS = 'aaaaaaceeeeiiiinooooouuuuyyAAAAAACEEEEIIIINOOOOOUUUUY';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<array{locationId: int, locationType: string, locationName: string, solarSystemName: ?string, itemCount: int, shipCount: int, divisions: list<array{name: string, count: int}>, cachedAt: string}>
     */
    public function summarizeLocations(AssetScope $scope): array
    {
        return $this->summarize($scope)['locations'];
    }

    /**
     * @return array{itemCount: int, typeCount: int, systemCount: int, locationCount: int, lastSyncedAt: ?string, locations: list<array{locationId: int, locationType: string, locationName: string, solarSystemName: ?string, itemCount: int, shipCount: int, divisions: list<array{name: string, count: int}>, cachedAt: string}>}
     */
    public function summarize(AssetScope $scope): array
    {
        $rows = $this->connection->transactional(function () use ($scope): array {
            $this->connection->executeStatement('SET LOCAL jit = off');

            return $this->connection->fetchAllAssociative($this->treeCte($scope) . $this->summarySelect(), ...$this->bindings($scope));
        });

        $totals = null;
        $locationRows = [];
        $divisionsByLocation = [];
        foreach ($rows as $row) {
            match ((int) $row['level']) {
                self::TOTAL_LEVEL => $totals = $row,
                self::LOCATION_LEVEL => $locationRows[] = $row,
                self::DIVISION_LEVEL => $divisionsByLocation[(int) $row['location_id']][] = ['name' => (string) $row['division_name'], 'count' => (int) $row['item_count']],
                default => throw new \LogicException(sprintf('Unexpected grouping level %s', $row['level'])),
            };
        }
        \assert($totals !== null);

        return [
            'itemCount' => (int) $totals['item_count'],
            'typeCount' => (int) $totals['type_count'],
            'systemCount' => (int) $totals['system_count'],
            'locationCount' => (int) $totals['location_count'],
            'lastSyncedAt' => $totals['cached_at'] === null ? null : self::formatTimestamp((string) $totals['cached_at']),
            'locations' => array_map(
                static fn (array $row): array => [
                    'locationId' => (int) $row['location_id'],
                    'locationType' => (string) $row['location_type'],
                    'locationName' => (string) $row['location_name'],
                    'solarSystemName' => $row['solar_system_name'],
                    'itemCount' => (int) $row['item_count'],
                    'shipCount' => (int) $row['ship_count'],
                    'divisions' => $divisionsByLocation[(int) $row['location_id']] ?? [],
                    'cachedAt' => self::formatTimestamp((string) $row['cached_at']),
                ],
                $locationRows,
            ),
        ];
    }

    private function summarySelect(): string
    {
        $shipCategory = EveConstants::SHIP_CATEGORY_ID;

        return <<<SQL
            , grouped AS (
                SELECT root_location_id, root_division_name, root_system_name, type_id,
                       MAX(root_location_type) AS root_location_type,
                       MAX(root_location_name) AS root_location_name,
                       SUM(quantity) AS quantity,
                       SUM(CASE WHEN is_root AND is_singleton IS TRUE AND category_id = {$shipCategory} THEN quantity ELSE 0 END) AS ship_quantity,
                       MAX(cached_at) AS cached_at
                FROM tree
                GROUP BY root_location_id, root_division_name, root_system_name, type_id
            )
            SELECT GROUPING(root_location_id, root_division_name) AS level,
                   root_location_id AS location_id,
                   root_division_name AS division_name,
                   MAX(root_location_type) AS location_type,
                   MAX(root_location_name) AS location_name,
                   MAX(root_system_name) AS solar_system_name,
                   COALESCE(SUM(quantity), 0) AS item_count,
                   SUM(ship_quantity) AS ship_count,
                   COUNT(DISTINCT type_id) AS type_count,
                   COUNT(DISTINCT root_system_name) AS system_count,
                   COUNT(DISTINCT root_location_id) AS location_count,
                   MAX(cached_at) AS cached_at
            FROM grouped
            GROUP BY GROUPING SETS ((), (root_location_id), (root_location_id, root_division_name))
            HAVING GROUPING(root_location_id, root_division_name) <> 0 OR root_division_name IS NOT NULL
            ORDER BY item_count DESC, location_name ASC, root_location_id ASC, root_division_name ASC
            SQL;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rootItemsOf(AssetScope $scope, int $locationId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            $this->itemSelect($scope) . ' WHERE ' . $this->scopeSql($scope, 'a') . ' AND ' . $this->rootSql($scope, 'a')
                . ' AND a.location_id = :locationId ORDER BY a.type_name ASC, a.item_id ASC',
            ...$this->bindings($scope, ['locationId' => $locationId]),
        );

        return array_map(self::toItemRow(...), $rows);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function contentsOf(AssetScope $scope, int $containerItemId): ?array
    {
        if (!$this->isReachable($scope, $containerItemId)) {
            return null;
        }

        $rows = $this->connection->fetchAllAssociative(
            $this->itemSelect($scope) . ' WHERE ' . $this->scopeSql($scope, 'a')
                . " AND a.location_type = 'item' AND a.location_id = :containerItemId ORDER BY a.type_name ASC, a.item_id ASC",
            ...$this->bindings($scope, ['containerItemId' => $containerItemId]),
        );

        return array_map(self::toItemRow(...), $rows);
    }

    /**
     * @return array{locationIds: list<int>, hits: list<array<string, mixed>>, truncated: bool}
     */
    public function search(AssetScope $scope, string $term, int $limit): array
    {
        $escape = self::SEARCH_ESCAPE;
        $foldedTerm = self::foldAccents($term);
        $escapedPattern = '%' . preg_replace('/([%_' . preg_quote($escape, '/') . '])/', $escape . '$1', $foldedTerm) . '%';
        $folding = ['accented' => self::ACCENTED_LETTERS, 'plain' => self::PLAIN_LETTERS];

        $locationIds = $this->connection->fetchFirstColumn(
            $this->treeCte($scope) . <<<SQL

            SELECT root_location_id
            FROM tree
            WHERE is_root AND (translate(root_location_name, :accented, :plain) ILIKE :pattern ESCAPE '{$escape}' OR translate(root_system_name, :accented, :plain) ILIKE :pattern ESCAPE '{$escape}')
            GROUP BY root_location_id
            ORDER BY MAX(root_location_name) ASC, root_location_id ASC
            SQL,
            ...$this->bindings($scope, ['pattern' => $escapedPattern, ...$folding]),
        );

        $hitRows = $this->connection->fetchAllAssociative(
            $this->treeCte($scope) . <<<SQL

            SELECT tree.root_location_id, to_json(tree.path)::text AS container_path, found.*
            FROM tree
            JOIN ({$this->itemSelect($scope)} WHERE {$this->scopeSql($scope, 'a')}) found ON found.id = tree.id
            WHERE translate(found.type_name, :accented, :plain) ILIKE :pattern ESCAPE '{$escape}' OR translate(found.item_name, :accented, :plain) ILIKE :pattern ESCAPE '{$escape}'
            ORDER BY found.type_name ASC, found.item_id ASC
            LIMIT :hitLimit
            SQL,
            ...$this->bindings($scope, ['pattern' => $escapedPattern, 'hitLimit' => $limit + 1, ...$folding]),
        );

        return [
            'locationIds' => array_map(intval(...), $locationIds),
            'hits' => array_map(
                static fn (array $row): array => [
                    ...self::toItemRow($row),
                    'rootLocationId' => (int) $row['root_location_id'],
                    'containerPath' => array_map(intval(...), json_decode((string) $row['container_path'], true, flags: \JSON_THROW_ON_ERROR)),
                ],
                \array_slice($hitRows, 0, $limit),
            ),
            'truncated' => \count($hitRows) > $limit,
        ];
    }

    private function isReachable(AssetScope $scope, int $containerItemId): bool
    {
        $maxDepth = self::MAX_CONTAINER_DEPTH;
        $scopeOfStart = $this->scopeSql($scope, 'a');
        $scopeOfParent = $this->scopeSql($scope, 'p');
        $rootOfStart = $this->rootSql($scope, 'a');
        $rootOfParent = $this->rootSql($scope, 'p');

        $reachableRoot = $this->connection->fetchOne(
            <<<SQL
            WITH RECURSIVE ancestry AS (
                SELECT a.item_id, a.location_id, a.location_type, 0 AS depth, ({$rootOfStart}) AS is_root
                FROM cached_assets a
                WHERE {$scopeOfStart} AND a.item_id = :containerItemId
                UNION ALL
                SELECT p.item_id, p.location_id, p.location_type, ancestry.depth + 1, ({$rootOfParent}) AS is_root
                FROM cached_assets p
                JOIN ancestry ON ancestry.location_type = 'item' AND p.item_id = ancestry.location_id AND {$scopeOfParent}
                WHERE ancestry.depth < {$maxDepth} AND NOT ancestry.is_root
            )
            SELECT 1 FROM ancestry WHERE is_root AND depth < {$maxDepth} LIMIT 1
            SQL,
            ...$this->bindings($scope, ['containerItemId' => $containerItemId]),
        );

        return $reachableRoot !== false;
    }

    /**
     * @param list<int> $rootLocationIds
     * @param list<int> $typeIds
     *
     * @return array<int, array<int, int>> rootLocationId => typeId => quantity
     */
    public function quantitiesByRootLocation(AssetScope $scope, array $rootLocationIds, array $typeIds): array
    {
        if ([] === $rootLocationIds || [] === $typeIds) {
            return [];
        }

        [$values, $types] = $this->bindings($scope);
        $values['rootLocationIds'] = $rootLocationIds;
        $values['typeIds'] = $typeIds;
        $types['rootLocationIds'] = ArrayParameterType::INTEGER;
        $types['typeIds'] = ArrayParameterType::INTEGER;

        $rows = $this->connection->fetchAllAssociative(
            $this->treeCte($scope) . <<<SQL

            SELECT root_location_id, type_id, SUM(quantity) AS quantity
            FROM tree
            WHERE root_location_id IN (:rootLocationIds) AND type_id IN (:typeIds)
            GROUP BY root_location_id, type_id
            SQL,
            $values,
            $types,
        );

        $quantities = [];
        foreach ($rows as $row) {
            $quantities[(int) $row['root_location_id']][(int) $row['type_id']] = (int) $row['quantity'];
        }

        return $quantities;
    }

    /**
     * @param list<int> $typeIds
     *
     * @return array<int, int> typeId => quantity
     */
    public function customsOfficeQuantities(AssetScope $scope, array $typeIds): array
    {
        if ([] === $typeIds) {
            return [];
        }

        [$values, $types] = $this->bindings($scope);
        $values['typeIds'] = $typeIds;
        $types['typeIds'] = ArrayParameterType::INTEGER;
        $values = $this->withCustomsOfficeBindings($values);
        $customsOffice = self::CUSTOMS_OFFICE_CONDITION;

        $rows = $this->connection->fetchAllAssociative(
            $this->treeCte($scope) . <<<SQL

            SELECT type_id, SUM(quantity) AS quantity
            FROM tree
            WHERE type_id IN (:typeIds)
              AND {$customsOffice}
            GROUP BY type_id
            SQL,
            $values,
            $types,
        );

        return $this->quantitiesByType($rows);
    }

    /**
     * @param list<int> $excludedRootLocationIds
     * @param list<int> $typeIds
     *
     * @return array<int, int> typeId => quantity
     */
    public function elsewhereQuantities(AssetScope $scope, array $excludedRootLocationIds, array $typeIds): array
    {
        if ([] === $typeIds) {
            return [];
        }

        [$values, $types] = $this->bindings($scope);
        $values['typeIds'] = $typeIds;
        $types['typeIds'] = ArrayParameterType::INTEGER;
        $values = $this->withCustomsOfficeBindings($values);
        $customsOffice = self::CUSTOMS_OFFICE_CONDITION;
        $outsideExcludedLocations = '';
        if ([] !== $excludedRootLocationIds) {
            $values['excludedRootLocationIds'] = $excludedRootLocationIds;
            $types['excludedRootLocationIds'] = ArrayParameterType::INTEGER;
            $outsideExcludedLocations = 'AND root_location_id NOT IN (:excludedRootLocationIds)';
        }

        $rows = $this->connection->fetchAllAssociative(
            $this->treeCte($scope) . <<<SQL

            SELECT type_id, SUM(quantity) AS quantity
            FROM tree
            WHERE type_id IN (:typeIds)
              {$outsideExcludedLocations}
              AND ({$customsOffice}) IS NOT TRUE
            GROUP BY type_id
            SQL,
            $values,
            $types,
        );

        return $this->quantitiesByType($rows);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function withCustomsOfficeBindings(array $values): array
    {
        $values['locationType'] = self::UNRESOLVED_LOCATION_TYPE;
        $values['structurePrefix'] = EveConstants::UNRESOLVED_STRUCTURE_NAME_PREFIX . '%';
        $values['locationPrefix'] = EveConstants::UNRESOLVED_LOCATION_NAME_PREFIX . '%';

        return $values;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int, int> typeId => quantity
     */
    private function quantitiesByType(array $rows): array
    {
        $quantities = [];
        foreach ($rows as $row) {
            $quantities[(int) $row['type_id']] = (int) $row['quantity'];
        }

        return $quantities;
    }

    private function treeCte(AssetScope $scope): string
    {
        $maxDepth = self::MAX_CONTAINER_DEPTH;
        $scopeOfRoot = $this->scopeSql($scope, 'a');
        $rootCondition = $this->rootSql($scope, 'a');
        $scopeOfChild = $this->scopeSql($scope, 'c');

        return <<<SQL
            WITH RECURSIVE tree AS (
                SELECT a.id, a.item_id, a.type_id, a.quantity, a.cached_at, 0 AS depth, true AS is_root,
                       a.location_id AS root_location_id, a.location_type AS root_location_type, a.location_name AS root_location_name,
                       a.solar_system_name AS root_system_name, a.division_name AS root_division_name,
                       g.category_id AS category_id, a.is_singleton AS is_singleton,
                       ARRAY[]::bigint[] AS path
                FROM cached_assets a
                LEFT JOIN sde_inv_types t ON t.type_id = a.type_id
                LEFT JOIN sde_inv_groups g ON g.group_id = t.group_id
                WHERE {$scopeOfRoot} AND {$rootCondition}
                UNION ALL
                SELECT c.id, c.item_id, c.type_id, c.quantity, c.cached_at, tree.depth + 1, false,
                       tree.root_location_id, tree.root_location_type, tree.root_location_name,
                       tree.root_system_name, tree.root_division_name,
                       NULL::integer, NULL::boolean,
                       tree.path || tree.item_id
                FROM cached_assets c
                JOIN tree ON c.location_type = 'item' AND c.location_id = tree.item_id AND {$scopeOfChild}
                WHERE tree.depth < {$maxDepth}
            )
            SQL;
    }

    private function itemSelect(AssetScope $scope): string
    {
        $scopeOfChild = $this->scopeSql($scope, 'c');

        return <<<SQL
            SELECT a.id, a.item_id, a.type_id, a.type_name, g.category_id, g.group_id, a.quantity,
                   a.location_id, a.location_name, a.location_type, a.location_flag,
                   a.solar_system_id, a.solar_system_name, a.item_name, a.division_name, a.is_singleton, a.cached_at,
                   (SELECT COUNT(*) FROM cached_assets c WHERE c.location_type = 'item' AND c.location_id = a.item_id AND {$scopeOfChild}) AS child_count
            FROM cached_assets a
            LEFT JOIN sde_inv_types t ON t.type_id = a.type_id
            LEFT JOIN sde_inv_groups g ON g.group_id = t.group_id
            SQL;
    }

    private function scopeSql(AssetScope $scope, string $alias): string
    {
        return $scope->isCorporation()
            ? "{$alias}.corporation_id = :corporationId AND {$alias}.is_corporation_asset = true"
            : "{$alias}.character_id = :characterId AND {$alias}.is_corporation_asset = false";
    }

    private function rootSql(AssetScope $scope, string $alias): string
    {
        if ($scope->isCorporation()) {
            return "{$alias}.location_flag IN (:rootFlags)"
                . ($scope->divisionName === null ? '' : " AND {$alias}.division_name = :divisionName");
        }

        return "({$alias}.location_type <> 'item' OR NOT EXISTS (SELECT 1 FROM cached_assets parent WHERE parent.item_id = {$alias}.location_id AND "
            . $this->scopeSql($scope, 'parent') . '))';
    }

    /**
     * @param array<string, int|string> $extra
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function bindings(AssetScope $scope, array $extra = []): array
    {
        $values = $extra;
        $types = [];

        if ($scope->isCorporation()) {
            $values['corporationId'] = $scope->corporationId;
            $values['rootFlags'] = $scope->rootFlags;
            $types['rootFlags'] = ArrayParameterType::STRING;
            if ($scope->divisionName !== null) {
                $values['divisionName'] = $scope->divisionName;
            }
        } else {
            $values['characterId'] = $scope->characterId;
        }
        foreach (['locationId', 'containerItemId', 'hitLimit'] as $integerName) {
            if (isset($values[$integerName])) {
                $types[$integerName] = ParameterType::INTEGER;
            }
        }

        return [$values, $types];
    }

    private static function foldAccents(string $text): string
    {
        return strtr($text, array_combine(mb_str_split(self::ACCENTED_LETTERS), mb_str_split(self::PLAIN_LETTERS)));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function toItemRow(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'itemId' => (int) $row['item_id'],
            'typeId' => (int) $row['type_id'],
            'typeName' => $row['type_name'],
            'categoryId' => $row['category_id'] === null ? null : (int) $row['category_id'],
            'groupId' => $row['group_id'] === null ? null : (int) $row['group_id'],
            'quantity' => (int) $row['quantity'],
            'locationId' => (int) $row['location_id'],
            'locationName' => (string) $row['location_name'],
            'locationType' => (string) $row['location_type'],
            'locationFlag' => $row['location_flag'],
            'solarSystemId' => $row['solar_system_id'] === null ? null : (int) $row['solar_system_id'],
            'solarSystemName' => $row['solar_system_name'],
            'itemName' => $row['item_name'],
            'divisionName' => $row['division_name'],
            'isSingleton' => $row['is_singleton'] === null ? null : (bool) $row['is_singleton'],
            'cachedAt' => self::formatTimestamp((string) $row['cached_at']),
            'childCount' => (int) $row['child_count'],
        ];
    }

    private static function formatTimestamp(string $timestamp): string
    {
        return (new \DateTimeImmutable($timestamp))->format('c');
    }
}
