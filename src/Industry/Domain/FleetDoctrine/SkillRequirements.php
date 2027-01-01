<?php

declare(strict_types=1);

namespace App\Industry\Domain\FleetDoctrine;

final class SkillRequirements
{
    /**
     * @param list<list<array{skillId: int, level: int}>> $byType
     *
     * @return list<array{skillId: int, level: int}>
     */
    public static function highestOf(array $byType): array
    {
        $highestLevelBySkillId = [];
        foreach ($byType as $requirements) {
            foreach ($requirements as $requirement) {
                $highestLevelBySkillId[$requirement['skillId']] = max($highestLevelBySkillId[$requirement['skillId']] ?? $requirement['level'], $requirement['level']);
            }
        }

        $highest = [];
        foreach ($highestLevelBySkillId as $skillId => $level) {
            $highest[] = ['skillId' => $skillId, 'level' => $level];
        }

        return $highest;
    }
}
