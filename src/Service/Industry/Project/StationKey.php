<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;

final readonly class StationKey
{
    public const int UNRESOLVED = 0;

    /**
     * @param array<string, int|null> $locationIdByStructureId
     */
    public static function of(IndustryProjectBomLine $line, array $locationIdByStructureId): int
    {
        $plannedStructureId = $line->getPlannedStructureId();

        return null === $plannedStructureId ? self::UNRESOLVED : ($locationIdByStructureId[$plannedStructureId] ?? self::UNRESOLVED);
    }
}
