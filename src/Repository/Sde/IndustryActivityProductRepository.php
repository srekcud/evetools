<?php

declare(strict_types=1);

namespace App\Repository\Sde;

use App\Entity\Sde\IndustryActivityProduct;
use App\Enum\IndustryActivityType;
use App\Exception\ProducerMissingFromSdeException;
use App\Service\Memory\ReadScopeMemory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * @extends ServiceEntityRepository<IndustryActivityProduct>
 */
class IndustryActivityProductRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly LoggerInterface $logger,
        private readonly ReadScopeMemory $memory,
    ) {
        parent::__construct($registry, IndustryActivityProduct::class);
    }

    /**
     * Find all manufacturable/reactable products (published, with market group).
     *
     * @return list<array{blueprintTypeId: int, productTypeId: int, outputPerRun: int, activityId: int}>
     */
    public function findAllManufacturableProducts(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = <<<SQL
            SELECT
                p.type_id AS blueprint_type_id,
                p.product_type_id,
                p.quantity AS output_per_run,
                p.activity_id
            FROM sde_industry_activity_products p
            JOIN sde_inv_types t ON t.type_id = p.product_type_id
            JOIN sde_inv_groups g ON g.group_id = t.group_id
            JOIN sde_inv_categories c ON c.category_id = g.category_id
            WHERE p.activity_id IN (1, 11)
              AND t.published = true
              AND t.market_group_id IS NOT NULL
              AND c.category_id NOT IN (2, 25)
        SQL;

        $rows = $conn->fetchAllAssociative($sql);

        return array_map(static fn (array $row) => [
            'blueprintTypeId' => (int) $row['blueprint_type_id'],
            'productTypeId' => (int) $row['product_type_id'],
            'outputPerRun' => (int) $row['output_per_run'],
            'activityId' => (int) $row['activity_id'],
        ], $rows);
    }

    /**
     * Find blueprint that produces a given type.
     * If multiple blueprints exist (test blueprints in SDE), logs a warning
     * and returns the one with the highest output per run.
     */
    /**
     * Find which blueprint IDs are produced via invention (activity_id=8).
     * Used to identify T2 blueprints from a batch of blueprint IDs.
     *
     * @param int[] $blueprintTypeIds Blueprint type IDs to check
     * @return array<int, true> Set of blueprint type IDs that are invented (T2)
     */
    public function findInventedBlueprintIds(array $blueprintTypeIds): array
    {
        if (empty($blueprintTypeIds)) {
            return [];
        }

        $conn = $this->getEntityManager()->getConnection();
        $placeholders = implode(',', array_fill(0, count($blueprintTypeIds), '?'));

        $sql = <<<SQL
            SELECT DISTINCT product_type_id
            FROM sde_industry_activity_products
            WHERE activity_id = 8
              AND product_type_id IN ({$placeholders})
        SQL;

        $rows = $conn->fetchFirstColumn($sql, array_values($blueprintTypeIds));

        $result = [];
        foreach ($rows as $bpId) {
            $result[(int) $bpId] = true;
        }

        return $result;
    }

    /**
     * @param int[] $productTypeIds
     * @return array<int, true>
     */
    public function findT2ProductTypeIds(array $productTypeIds): array
    {
        if (empty($productTypeIds)) {
            return [];
        }

        $conn = $this->getEntityManager()->getConnection();
        $placeholders = implode(',', array_fill(0, count($productTypeIds), '?'));
        $manufacturing = IndustryActivityType::Manufacturing->value;
        $invention = IndustryActivityType::Invention->value;

        $sql = <<<SQL
            SELECT DISTINCT manufacturing.product_type_id
            FROM sde_industry_activity_products manufacturing
            JOIN sde_industry_activity_products invention
                ON invention.product_type_id = manufacturing.type_id
                AND invention.activity_id = {$invention}
            WHERE manufacturing.activity_id = {$manufacturing}
              AND manufacturing.product_type_id IN ({$placeholders})
        SQL;

        $rows = $conn->fetchFirstColumn($sql, array_values($productTypeIds));

        $result = [];
        foreach ($rows as $productTypeId) {
            $result[(int) $productTypeId] = true;
        }

        return $result;
    }

    /**
     * Bulk-fetch products for multiple blueprints, indexed by "typeId-activityId".
     *
     * Returns one product per (typeId, activityId) pair (the first found).
     *
     * @param int[] $blueprintTypeIds
     * @param int[] $activityIds
     * @return array<string, IndustryActivityProduct> keyed by "typeId-activityId"
     */
    public function findProductsForBlueprints(array $blueprintTypeIds, array $activityIds): array
    {
        if (empty($blueprintTypeIds) || empty($activityIds)) {
            return [];
        }

        $products = $this->createQueryBuilder('p')
            ->where('p.typeId IN (:typeIds)')
            ->andWhere('p.activityId IN (:activityIds)')
            ->setParameter('typeIds', array_values(array_unique($blueprintTypeIds)))
            ->setParameter('activityIds', array_values(array_unique($activityIds)))
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $key = $product->getTypeId() . '-' . $product->getActivityId();
            // Keep first found (consistent with findOneBy behavior)
            if (!isset($indexed[$key])) {
                $indexed[$key] = $product;
            }
        }

        return $indexed;
    }

    /**
     * @param list<int> $productTypeIds
     * @param list<int> $activityIds
     *
     * @return list<int> blueprint type ids producing one of the products
     */
    public function findBlueprintTypeIdsProducing(array $productTypeIds, array $activityIds): array
    {
        if ($productTypeIds === [] || $activityIds === []) {
            return [];
        }

        return array_values(array_map(intval(...), $this->createQueryBuilder('p')
            ->select('DISTINCT p.typeId')
            ->where('p.productTypeId IN (:productTypeIds)')
            ->andWhere('p.activityId IN (:activityIds)')
            ->setParameter('productTypeIds', array_values(array_unique($productTypeIds)))
            ->setParameter('activityIds', array_values(array_unique($activityIds)))
            ->getQuery()
            ->getSingleColumnResult()));
    }

    /**
     * Find faction blueprint IDs among the given manufacturing blueprints.
     *
     * A blueprint is "faction" if it manufactures a product with sofFactionName set
     * AND the blueprint is NOT invented (not T2).
     *
     * @param int[] $manufacturingBlueprintTypeIds Blueprint IDs that have activity_id=1
     * @return array<int, true> Set of faction blueprint type IDs
     */
    public function findFactionBlueprintIds(array $manufacturingBlueprintTypeIds): array
    {
        if (empty($manufacturingBlueprintTypeIds)) {
            return [];
        }

        // Get invented blueprints to exclude them (T2 items also have sofFactionName sometimes)
        $inventedBlueprintIds = $this->findInventedBlueprintIds($manufacturingBlueprintTypeIds);

        // Filter out invented blueprints
        $nonInventedBpIds = array_diff($manufacturingBlueprintTypeIds, array_keys($inventedBlueprintIds));

        if (empty($nonInventedBpIds)) {
            return [];
        }

        $conn = $this->getEntityManager()->getConnection();
        $placeholders = implode(',', array_fill(0, count($nonInventedBpIds), '?'));

        // Find blueprints whose manufactured product has sofFactionName set
        $sql = <<<SQL
            SELECT DISTINCT p.type_id AS blueprint_type_id
            FROM sde_industry_activity_products p
            JOIN sde_inv_types t ON t.type_id = p.product_type_id
            WHERE p.activity_id = 1
              AND p.type_id IN ({$placeholders})
              AND t.sof_faction_name IS NOT NULL
        SQL;

        $rows = $conn->fetchFirstColumn($sql, array_values($nonInventedBpIds));

        $result = [];
        foreach ($rows as $bpId) {
            $result[(int) $bpId] = true;
        }

        return $result;
    }

    public function findBlueprintForProduct(int $productTypeId, int $activityId = 1): ?IndustryActivityProduct
    {
        return $this->memory->remember(
            self::class,
            $productTypeId.':'.$activityId,
            fn (): ?IndustryActivityProduct => $this->readBlueprintForProduct($productTypeId, $activityId),
        );
    }

    private function readBlueprintForProduct(int $productTypeId, int $activityId): ?IndustryActivityProduct
    {
        $results = $this->findBy(
            ['productTypeId' => $productTypeId, 'activityId' => $activityId],
            ['quantity' => 'DESC'],
        );

        if (count($results) === 0) {
            return null;
        }

        if (count($results) > 1) {
            $this->warnAboutMultipleBlueprints($productTypeId, $activityId, count($results), $results[0]->getQuantity());
        }

        return $results[0];
    }

    /**
     * @param list<int> $productTypeIds
     * @return array<int, int> product type id => blueprint type id
     */
    public function findBlueprintTypeIdsByProduct(array $productTypeIds, int $activityId): array
    {
        if ([] === $productTypeIds) {
            return [];
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT product_type_id, type_id, quantity FROM sde_industry_activity_products'
            . ' WHERE product_type_id IN (?) AND activity_id = ?'
            . ' ORDER BY product_type_id, quantity DESC, type_id',
            [$productTypeIds, $activityId],
            [ArrayParameterType::INTEGER, ParameterType::INTEGER],
        );

        $rowsByProduct = [];
        foreach ($rows as $row) {
            $rowsByProduct[(int) $row['product_type_id']][] = $row;
        }

        $blueprintTypeIds = [];
        foreach ($rowsByProduct as $productTypeId => $productRows) {
            if (count($productRows) > 1) {
                $this->warnAboutMultipleBlueprints($productTypeId, $activityId, count($productRows), (int) $productRows[0]['quantity']);
            }
            $blueprintTypeIds[$productTypeId] = (int) $productRows[0]['type_id'];
        }

        return $blueprintTypeIds;
    }

    private function warnAboutMultipleBlueprints(int $productTypeId, int $activityId, int $count, int $selectedQuantity): void
    {
        $this->logger->warning('Multiple blueprints found for same product, using highest output (likely test blueprints in SDE)', [
            'productTypeId' => $productTypeId,
            'activityId' => $activityId,
            'count' => $count,
            'selectedQuantity' => $selectedQuantity,
        ]);
    }

    /**
     * @return list<IndustryActivityProduct> every blueprint inventing the T2 blueprint, highest runs first
     */
    public function findInventionSourcesOf(int $t2BlueprintTypeId): array
    {
        return $this->findBy(
            ['productTypeId' => $t2BlueprintTypeId, 'activityId' => IndustryActivityType::Invention->value],
            ['quantity' => 'DESC', 'typeId' => 'ASC'],
        );
    }

    /**
     * @param list<int> $t2BlueprintTypeIds
     * @return array<int, list<IndustryActivityProduct>> by T2 blueprint type id, every blueprint inventing it, highest runs first
     */
    public function findInventionSourcesOfMany(array $t2BlueprintTypeIds): array
    {
        if ([] === $t2BlueprintTypeIds) {
            return [];
        }

        $sources = $this->findBy(
            ['productTypeId' => $t2BlueprintTypeIds, 'activityId' => IndustryActivityType::Invention->value],
            ['quantity' => 'DESC', 'typeId' => 'ASC'],
        );

        $sourcesByBlueprint = [];
        foreach ($sources as $source) {
            $sourcesByBlueprint[$source->getProductTypeId()][] = $source;
        }

        return $sourcesByBlueprint;
    }

    /**
     * @param list<int> $blueprintTypeIds
     * @return array<int, IndustryActivityProduct> by blueprint type id
     */
    public function findManufacturingProductsOfBlueprints(array $blueprintTypeIds): array
    {
        if ([] === $blueprintTypeIds) {
            return [];
        }

        $manufacturingProducts = [];
        foreach ($this->findBy(['typeId' => $blueprintTypeIds, 'activityId' => IndustryActivityType::Manufacturing->value]) as $manufacturingProduct) {
            $manufacturingProducts[$manufacturingProduct->getTypeId()] ??= $manufacturingProduct;
        }

        return $manufacturingProducts;
    }

    /**
     * @param list<int> $productTypeIds
     * @return array<int, array{blueprintTypeId: int, activityId: int}>
     */
    public function findProducersOf(array $productTypeIds): array
    {
        if ([] === $productTypeIds) {
            return [];
        }

        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT product_type_id, type_id, activity_id FROM sde_industry_activity_products'
            . ' WHERE product_type_id IN (?) AND activity_id IN (?)'
            . ' ORDER BY product_type_id, activity_id, quantity DESC, type_id',
            [$productTypeIds, [IndustryActivityType::Manufacturing->value, IndustryActivityType::Reaction->value]],
            [ArrayParameterType::INTEGER, ArrayParameterType::INTEGER],
        );

        $producers = [];
        foreach ($rows as $row) {
            $producers[(int) $row['product_type_id']] ??= [
                'blueprintTypeId' => (int) $row['type_id'],
                'activityId' => (int) $row['activity_id'],
            ];
        }

        return $producers;
    }

    public function producerOf(int $productTypeId): IndustryActivityProduct
    {
        return $this->findBlueprintForProduct($productTypeId, IndustryActivityType::Manufacturing->value)
            ?? $this->findBlueprintForProduct($productTypeId, IndustryActivityType::Reaction->value)
            ?? throw new ProducerMissingFromSdeException($productTypeId);
    }
}
