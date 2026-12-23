<?php

declare(strict_types=1);

namespace App\Service\Industry;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

class IndustryBlacklistService
{
    /**
     * Predefined group categories for the blacklist UI.
     * Each category maps to SDE group IDs.
     */
    public const BLACKLIST_CATEGORIES = [
        [
            'key' => 'advanced_components',
            'label' => 'Advanced Components',
            'groupIds' => [334],
        ],
        [
            'key' => 'capital_components',
            'label' => 'Capital Components',
            'groupIds' => [873],
        ],
        [
            'key' => 'advanced_capital_components',
            'label' => 'Advanced Capital Components',
            'groupIds' => [913],
        ],
        [
            'key' => 'hybrid_components',
            'label' => 'Hybrid Components',
            'groupIds' => [964],
        ],
        [
            'key' => 'fuel_blocks',
            'label' => 'Fuel Blocks',
            'groupIds' => [1136],
        ],
        [
            'key' => 'tools',
            'label' => 'Tools (R.A.M.)',
            'groupIds' => [332],
        ],
        [
            'key' => 'simple_reactions',
            'label' => 'Simple Reactions',
            'groupIds' => [436],
        ],
        [
            'key' => 'complex_reactions',
            'label' => 'Composite Reactions',
            'groupIds' => [484],
        ],
        [
            'key' => 'hybrid_reactions',
            'label' => 'Hybrid Reactions',
            'groupIds' => [977],
        ],
        [
            'key' => 'biochem_reactions',
            'label' => 'Biochemical Reactions',
            'groupIds' => [661, 662],
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param int[] $groupIds
     * @param string[] $categoryKeys
     * @return list<int>
     */
    public static function resolveGroupIds(array $groupIds, array $categoryKeys): array
    {
        $resolvedGroupIds = $groupIds;
        foreach (self::BLACKLIST_CATEGORIES as $category) {
            if (in_array($category['key'], $categoryKeys, true)) {
                $resolvedGroupIds = array_merge($resolvedGroupIds, $category['groupIds']);
            }
        }

        return array_values(array_unique($resolvedGroupIds));
    }

    /**
     * @param array<int> $first
     * @param array<int> $second
     */
    public static function isSameSet(array $first, array $second): bool
    {
        $firstSet = array_values(array_unique($first));
        $secondSet = array_values(array_unique($second));
        sort($firstSet);
        sort($secondSet);

        return $firstSet === $secondSet;
    }

    /**
     * Resolve the user's blacklist (groups + individual types) into a flat array of type IDs.
     */
    /** @return list<int> */
    public function resolveBlacklistedTypeIds(User $user): array
    {
        $typeIds = $user->getIndustryBlacklistTypeIds();
        $groupIds = $user->getIndustryBlacklistGroupIds();

        if (!empty($groupIds)) {
            $conn = $this->entityManager->getConnection();
            $placeholders = implode(',', array_fill(0, count($groupIds), '?'));
            $rows = $conn->fetchAllAssociative(
                "SELECT type_id FROM sde_inv_types WHERE group_id IN ({$placeholders}) AND published = true",
                array_values($groupIds),
            );
            foreach ($rows as $row) {
                $typeIds[] = (int) $row['type_id'];
            }
        }

        return array_values(array_unique($typeIds));
    }

    /**
     * Get the blacklist categories with their enabled state for a user.
     */
    /** @return list<array<string, mixed>> */
    public function getCategories(User $user): array
    {
        $userGroupIds = $user->getIndustryBlacklistGroupIds();

        return array_values(array_map(static function (array $cat) use ($userGroupIds): array {
            $blacklistedGroupCount = \count(array_intersect($cat['groupIds'], $userGroupIds));
            $isBlacklisted = $blacklistedGroupCount === \count($cat['groupIds']);

            return [
                'key' => $cat['key'],
                'label' => $cat['label'],
                'groupIds' => $cat['groupIds'],
                'blacklisted' => $isBlacklisted,
                'partiallyBlacklisted' => !$isBlacklisted && $blacklistedGroupCount > 0,
            ];
        }, self::BLACKLIST_CATEGORIES));
    }

    /**
     * Get individually blacklisted items with names.
     */
    /** @return list<array{typeId: int, typeName: string}> */
    public function getBlacklistedItems(User $user): array
    {
        $typeIds = $user->getIndustryBlacklistTypeIds();
        if (empty($typeIds)) {
            return [];
        }

        $conn = $this->entityManager->getConnection();
        $placeholders = implode(',', array_fill(0, count($typeIds), '?'));
        $rows = $conn->fetchAllAssociative(
            "SELECT type_id, type_name FROM sde_inv_types WHERE type_id IN ({$placeholders})",
            array_values($typeIds),
        );

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'typeId' => (int) $row['type_id'],
                'typeName' => $row['type_name'],
            ];
        }
        usort($items, fn (array $a, array $b) => strcasecmp($a['typeName'], $b['typeName']));

        return $items;
    }
}
