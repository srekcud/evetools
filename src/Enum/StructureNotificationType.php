<?php

declare(strict_types=1);

namespace App\Enum;

enum StructureNotificationType: string
{
    case UnderAttack = 'StructureUnderAttack';
    case LostShields = 'StructureLostShields';
    case LostArmor = 'StructureLostArmor';
    case Destroyed = 'StructureDestroyed';
    case FuelAlert = 'StructureFuelAlert';
    case WentLowPower = 'StructureWentLowPower';
    case ServicesOffline = 'StructureServicesOffline';
    case Anchoring = 'StructureAnchoring';
    case Unanchoring = 'StructureUnanchoring';

    private const string LEVEL_CRITICAL = 'critical';
    private const string LEVEL_ERROR = 'error';
    private const string LEVEL_WARNING = 'warning';
    private const string LEVEL_INFO = 'info';

    public function level(): string
    {
        return match ($this) {
            self::UnderAttack, self::Destroyed => self::LEVEL_CRITICAL,
            self::LostShields, self::LostArmor => self::LEVEL_ERROR,
            self::FuelAlert, self::WentLowPower, self::ServicesOffline, self::Unanchoring => self::LEVEL_WARNING,
            self::Anchoring => self::LEVEL_INFO,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::UnderAttack => 'Structure under attack',
            self::LostShields => 'Structure shields lost',
            self::LostArmor => 'Structure armor lost',
            self::Destroyed => 'Structure destroyed',
            self::FuelAlert => 'Structure low on fuel',
            self::WentLowPower => 'Structure low power',
            self::ServicesOffline => 'Structure services offline',
            self::Anchoring => 'Structure anchoring',
            self::Unanchoring => 'Structure unanchoring',
        };
    }
}
