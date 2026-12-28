<?php

declare(strict_types=1);

namespace App\Service\Market;

use Doctrine\DBAL\Connection;

final readonly class MarketSyncTypeSelection
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return int[]
     */
    public function getIndustryMaterialTypeIds(): array
    {
        $sql = <<<SQL
            SELECT DISTINCT material_type_id
            FROM sde_industry_activity_materials
            WHERE activity_id IN (1, 8, 9, 11)
            ORDER BY material_type_id
        SQL;

        $result = $this->connection->fetchFirstColumn($sql);
        $typeIds = array_map('intval', $result);

        $oreTypeIds = $this->getOreTypeIds();
        $typeIds = array_unique(array_merge($typeIds, $oreTypeIds));

        $reprocessOutputIds = $this->getReprocessOutputTypeIds();
        $typeIds = array_unique(array_merge($typeIds, $reprocessOutputIds));

        $piTypeIds = $this->getPiCommodityTypeIds();
        $typeIds = array_unique(array_merge($typeIds, $piTypeIds));

        $typeIds = array_unique(array_merge($typeIds, $this->getInventionConsumableTypeIds()));

        return array_unique(array_merge($typeIds, $this->getManufacturableProductTypeIds()));
    }

    /**
     * @return int[]
     */
    private function getInventionConsumableTypeIds(): array
    {
        $decryptorSql = 'SELECT type_id FROM sde_inv_types WHERE group_id = 1304 AND published = true';
        $relicSql = <<<SQL
            SELECT DISTINCT type_id
            FROM sde_industry_activity_products
            WHERE activity_id = 8
              AND type_id NOT IN (SELECT type_id FROM sde_industry_activity_products WHERE activity_id = 1)
        SQL;

        return array_map('intval', array_merge(
            $this->connection->fetchFirstColumn($decryptorSql),
            $this->connection->fetchFirstColumn($relicSql),
        ));
    }

    /**
     * @return int[]
     */
    private function getManufacturableProductTypeIds(): array
    {
        $sql = <<<SQL
            SELECT DISTINCT p.product_type_id
            FROM sde_industry_activity_products p
            JOIN sde_inv_types t ON t.type_id = p.product_type_id
            JOIN sde_inv_groups g ON g.group_id = t.group_id
            WHERE p.activity_id IN (1, 11)
              AND t.published = true
              AND t.market_group_id IS NOT NULL
              AND g.category_id NOT IN (2, 25)
        SQL;

        return array_map('intval', $this->connection->fetchFirstColumn($sql));
    }

    /**
     * @return int[]
     */
    private function getReprocessOutputTypeIds(): array
    {
        $sql = <<<SQL
            SELECT DISTINCT material_type_id
            FROM sde_inv_type_materials
        SQL;

        $result = $this->connection->fetchFirstColumn($sql);

        return array_map('intval', $result);
    }

    /**
     * @return int[]
     */
    private function getOreTypeIds(): array
    {
        $sql = <<<SQL
            SELECT t.type_id
            FROM sde_inv_types t
            JOIN sde_inv_groups g ON t.group_id = g.group_id
            JOIN sde_inv_categories c ON g.category_id = c.category_id
            WHERE c.category_id = 25
            AND t.published = true
            AND (
                -- Regular ores and variants
                t.type_name NOT LIKE '%Blueprint%'
            )
            UNION
            SELECT t.type_id
            FROM sde_inv_types t
            WHERE t.type_name LIKE 'Compressed %'
            AND t.type_name NOT LIKE '%Blueprint%'
            AND t.published = true
        SQL;

        $result = $this->connection->fetchFirstColumn($sql);

        return array_map('intval', $result);
    }

    /**
     * @return int[]
     */
    private function getPiCommodityTypeIds(): array
    {
        $sql = <<<SQL
            SELECT DISTINCT t.type_id
            FROM sde_inv_types t
            JOIN sde_inv_market_groups mg ON t.market_group_id = mg.market_group_id
            WHERE (
                mg.market_group_id IN (1334, 1335, 1336, 1337)
                OR mg.parent_group_id IN (1334, 1335, 1336, 1337)
            )
            AND t.published = true
        SQL;

        $result = $this->connection->fetchFirstColumn($sql);

        return array_map('intval', $result);
    }
}
