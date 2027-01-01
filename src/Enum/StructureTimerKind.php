<?php

declare(strict_types=1);

namespace App\Enum;

enum StructureTimerKind: string
{
    case Armor = 'armor';
    case Hull = 'hull';
    case Other = 'other';

    public static function fromNotificationType(StructureNotificationType $type): ?self
    {
        return match ($type) {
            StructureNotificationType::LostShields => self::Armor,
            StructureNotificationType::LostArmor => self::Hull,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function manualValues(): array
    {
        return array_map(static fn (self $kind): string => $kind->value, self::cases());
    }
}
