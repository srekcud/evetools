<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Entity\CachedCharacterSkill;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Domain\Runs;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CharacterRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\PlanningLine;
use App\Service\Industry\Project\ProjectPlanningInputLoader;
use Symfony\Contracts\Service\ResetInterface;

final class DoctrineJobRunCaps implements JobRunCaps, ResetInterface
{
    private const int SECONDS_PER_DAY = 86_400;

    /** @var array<string, float> */
    private array $maxSecondsByViewer = [];

    /** @var array<string, array<string, array<int, int>>> */
    private array $skillLevelsByViewer = [];

    public function __construct(
        private readonly IndustryUserSettingsRepository $settingsRepository,
        private readonly CharacterRepository $characterRepository,
        private readonly CachedCharacterSkillRepository $skillRepository,
        private readonly ProjectPlanningInputLoader $planningInputLoader,
    ) {
    }

    public function reset(): void
    {
        $this->maxSecondsByViewer = [];
        $this->skillLevelsByViewer = [];
    }

    public function capsOf(IndustryProject $project, User $viewer, array $lines, array $maxRunsByLineId, FreeJobSlotsByCharacter $freeSlots): array
    {
        if ($freeSlots->isEmpty()) {
            return [];
        }

        $skillLevelsByName = $this->skillLevelsOf($viewer);
        $projectMaxDays = $project->getMaxJobDurationDays();
        $maxSeconds = null === $projectMaxDays ? $this->maxSecondsOf($viewer) : $projectMaxDays * self::SECONDS_PER_DAY;

        $caps = [];
        foreach ($this->planningInputLoader->durationLinesOf($project, $lines) as $line) {
            if (!$line->hasKnownDuration() || !$line->structureTimeKnown) {
                continue;
            }

            $names = self::launchingCharactersOf($freeSlots->of('reaction' === $line->activity));
            $runsByCharacter = [];
            foreach ($names as $name) {
                if (isset($skillLevelsByName[$name])) {
                    $runsByCharacter[] = self::mostRunsWithin($maxSeconds, $line, $skillLevelsByName[$name], $maxRunsByLineId[$line->lineId]);
                }
            }
            if ([] !== $runsByCharacter) {
                $caps[$line->lineId] = new Runs(min($runsByCharacter));
            }
        }

        return $caps;
    }

    /**
     * @param array<string, int> $freeSlotsByCharacterName
     *
     * @return list<string>
     */
    private static function launchingCharactersOf(array $freeSlotsByCharacterName): array
    {
        $seated = array_filter($freeSlotsByCharacterName, static fn (int $free): bool => $free > 0);

        return array_keys([] === $seated ? $freeSlotsByCharacterName : $seated);
    }

    /**
     * @param array<int, int> $skillLevels
     */
    private static function mostRunsWithin(float $maxSeconds, PlanningLine $line, array $skillLevels, int $maxRuns): int
    {
        $fitting = 1;
        $upper = $maxRuns;
        while ($fitting < $upper) {
            $middle = intdiv($fitting + $upper + 1, 2);
            if ($line->durationOf(new Runs($middle), $skillLevels)->seconds <= $maxSeconds) {
                $fitting = $middle;
            } else {
                $upper = $middle - 1;
            }
        }

        return $fitting;
    }

    private function maxSecondsOf(User $viewer): float
    {
        $key = self::keyOf($viewer);
        if (!isset($this->maxSecondsByViewer[$key])) {
            $settings = $this->settingsRepository->findOneBy(['user' => $viewer]);
            $days = null === $settings ? IndustryUserSettings::DEFAULT_MAX_JOB_DURATION_DAYS : $settings->getMaxJobDurationDays();
            $this->maxSecondsByViewer[$key] = $days * self::SECONDS_PER_DAY;
        }

        return $this->maxSecondsByViewer[$key];
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function skillLevelsOf(User $viewer): array
    {
        $key = self::keyOf($viewer);
        if (!isset($this->skillLevelsByViewer[$key])) {
            $levels = [];
            foreach ($this->characterRepository->findByUser($viewer) as $character) {
                $skills = $this->skillRepository->findAllSkillsForCharacter($character);
                if ([] !== $skills) {
                    $levels[$character->getName()] = array_map(static fn (CachedCharacterSkill $skill): int => $skill->getLevel(), $skills);
                }
            }
            $this->skillLevelsByViewer[$key] = $levels;
        }

        return $this->skillLevelsByViewer[$key];
    }

    private static function keyOf(User $viewer): string
    {
        return $viewer->getId()?->toRfc4122() ?? 'object'.spl_object_id($viewer);
    }
}
