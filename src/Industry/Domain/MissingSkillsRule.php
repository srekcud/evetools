<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final class MissingSkillsRule
{
    /**
     * @param list<array{skillId: int, level: int}> $requirements
     */
    public static function coverageOf(array $requirements, CharacterSkills $character): SkillCoverage
    {
        $gaps = [];
        foreach ($requirements as $requirement) {
            $heldLevel = $character->levelOf($requirement['skillId']);
            if (null === $heldLevel || $heldLevel < $requirement['level']) {
                $gaps[] = new SkillGap($requirement['skillId'], $requirement['level'], $heldLevel);
            }
        }

        return new SkillCoverage($gaps);
    }

    /**
     * @param list<array{skillId: int, level: int}> $requirements
     * @param list<CharacterSkills> $characters
     */
    public static function bestCoverage(array $requirements, array $characters): ?SkillCoverage
    {
        $best = null;
        foreach ($characters as $character) {
            $coverage = self::coverageOf($requirements, $character);
            if (null === $best || self::isBetter($coverage, $best)) {
                $best = $coverage;
            }
        }

        return $best;
    }

    /**
     * @param list<array{skillId: int, level: int}> $requirements
     * @param list<CharacterSkills> $assigned
     * @param list<CharacterSkills> $candidates
     */
    public static function uncoveredBy(array $requirements, array $assigned, array $candidates): ?SkillCoverage
    {
        if ([] === $requirements) {
            return null;
        }

        $coverage = self::bestCoverage($requirements, [] === $assigned ? $candidates : $assigned);

        return null === $coverage || $coverage->isCovered() ? null : $coverage;
    }

    private static function isBetter(SkillCoverage $candidate, SkillCoverage $current): bool
    {
        return [\count($candidate->gaps), $candidate->unknownCount()] < [\count($current->gaps), $current->unknownCount()];
    }
}
