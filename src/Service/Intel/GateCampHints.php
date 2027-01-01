<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Service\Intel\Zkillboard\SystemKillmails;

final class GateCampHints
{
    public const string INTERDICTOR = 'interdictor';
    public const string SMARTBOMB = 'smartbomb';
    public const string GATE_KILL = 'gate_kill';

    private const array INTERDICTION_SHIP_GROUP_NAMES = ['Interdictor', 'Heavy Interdiction Cruiser'];
    private const string SMARTBOMB_GROUP_NAME = 'Smart Bomb';

    /**
     * @return list<int>
     */
    public static function typeIdsToClassify(SystemKillmails $systemKillmails): array
    {
        $typeIds = [];
        foreach ($systemKillmails->killmails as $killmail) {
            foreach ($killmail->attackers as $attacker) {
                foreach ([$attacker['shipTypeId'], $attacker['weaponTypeId']] as $typeId) {
                    if (null !== $typeId) {
                        $typeIds[$typeId] = $typeId;
                    }
                }
            }
        }

        return array_values($typeIds);
    }

    /**
     * @param list<int> $stargateIds
     * @param array<int, string> $groupNameByTypeId
     *
     * @return list<string>
     */
    public static function of(SystemKillmails $systemKillmails, array $stargateIds, array $groupNameByTypeId): array
    {
        $hints = [];
        foreach ($systemKillmails->killmails as $killmail) {
            if (null !== $killmail->locationId && \in_array($killmail->locationId, $stargateIds, true)) {
                $hints[self::GATE_KILL] = true;
            }
            foreach ($killmail->attackers as $attacker) {
                if (null !== $attacker['shipTypeId'] && \in_array($groupNameByTypeId[$attacker['shipTypeId']] ?? null, self::INTERDICTION_SHIP_GROUP_NAMES, true)) {
                    $hints[self::INTERDICTOR] = true;
                }
                if (null !== $attacker['weaponTypeId'] && self::SMARTBOMB_GROUP_NAME === ($groupNameByTypeId[$attacker['weaponTypeId']] ?? null)) {
                    $hints[self::SMARTBOMB] = true;
                }
            }
        }

        return array_values(array_filter([self::INTERDICTOR, self::SMARTBOMB, self::GATE_KILL], static fn (string $hint): bool => isset($hints[$hint])));
    }
}
