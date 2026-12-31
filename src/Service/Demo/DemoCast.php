<?php

declare(strict_types=1);

namespace App\Service\Demo;

final class DemoCast
{
    public const int CORPORATION_ID = 2_147_000_001;
    public const string CORPORATION_NAME = 'Lantern Deepworks Industrial Consortium';
    public const int ALLIANCE_ID = 2_147_000_002;
    public const string ALLIANCE_NAME = 'The Quiet Meridian Accord';

    public const array OWNER_CHARACTERS = [
        2_147_100_001 => 'Aelys Vantar',
        2_147_100_002 => 'Torvin Oskarsson-Maelstrom de Hautecourt',
        2_147_100_003 => 'Mira Kestrel',
    ];

    public const array PARTICIPANT_CHARACTERS = [
        2_147_100_004 => 'Joren Halveth',
        2_147_100_005 => 'Sable Rhinehart',
    ];

    public const int FIRST_JOB_ID = 2_147_200_000;
    public const int FIRST_ORDER_ID = 2_147_400_000;
    public const int FIRST_STRUCTURE_ID = 2_147_300_000;
    public const int FIRST_ASSET_ITEM_ID = 2_147_500_000;
    public const int FIRST_PERSONAL_ASSET_ITEM_ID = 2_147_550_000;
    public const int FIRST_BLUEPRINT_ITEM_ID = 2_147_600_000;
    public const int STRUCTURE_COUNT = 2;
    public const int ASSEMBLY_STRUCTURE_ID = 2_147_300_002;
    public const string ASSEMBLY_STRUCTURE_NAME = 'Perimeter - Lantern Deepworks Assembly Complex';
    public const int SOLAR_SYSTEM_ID = 30000144;
    public const int REACTION_STRUCTURE_ID = 2_147_300_003;
    public const int REACTION_SOLAR_SYSTEM_ID = 30002813;
    public const string SOLAR_SYSTEM_NAME = 'Perimeter';

    /**
     * @return list<int>
     */
    public static function characterIds(): array
    {
        return [...array_keys(self::OWNER_CHARACTERS), ...array_keys(self::PARTICIPANT_CHARACTERS)];
    }
}
