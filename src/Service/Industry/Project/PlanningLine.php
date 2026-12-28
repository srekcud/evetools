<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Industry\Domain\JobDuration;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SkillTimeModifier;
use App\Industry\Domain\TimeEfficiency;

final readonly class PlanningLine
{
    private const string ACTIVITY_REACTION = 'reaction';
    private const string ACTIVITY_COPY = 'copy';
    private const int UNTRAINED_LEVEL = 0;

    /**
     * @param 'manufacturing'|'reaction'|'copy' $activity
     * @param list<int>                  $scienceSkillIds skills the producer blueprint requires for the activity, Industry and Advanced Industry excluded
     * @param list<PlanningLinkedJob>    $linkedJobs      linked ESI jobs, cancelled and reverted ones included
     */
    public function __construct(
        public string $lineId,
        public int $typeId,
        public string $typeName,
        public string $activity,
        public int $runs,
        public ?int $teLevel,
        public ?int $parentTypeId,
        public ?int $baseTimeSeconds,
        public array $scienceSkillIds,
        public array $linkedJobs,
        public Multiplier $structureTimeModifier = new Multiplier(1.0),
        public bool $structureTimeKnown = true,
    ) {
    }

    public function hasKnownDuration(): bool
    {
        return null !== $this->baseTimeSeconds && (self::ACTIVITY_COPY === $this->activity || null !== $this->teLevel);
    }

    /**
     * @param array<int, int> $skillLevels
     */
    public function durationOf(Runs $runs, array $skillLevels): JobDuration
    {
        $baseTimeSeconds = $this->baseTimeSeconds ?? throw new \LogicException('A line without base time has no duration.');

        return match ($this->activity) {
            self::ACTIVITY_REACTION => JobDuration::forReactionJob(
                $baseTimeSeconds,
                $runs,
                SkillTimeModifier::forReaction(self::levelOf($skillLevels, CachedCharacterSkill::SKILL_REACTIONS))->times($this->structureTimeModifier),
            ),
            self::ACTIVITY_COPY => JobDuration::forCopyJob(
                $baseTimeSeconds,
                $runs,
                SkillTimeModifier::forCopy(
                    self::levelOf($skillLevels, CachedCharacterSkill::SKILL_SCIENCE),
                    self::levelOf($skillLevels, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY),
                )->times($this->structureTimeModifier),
            ),
            default => JobDuration::forManufacturingJob(
                $baseTimeSeconds,
                $runs,
                new TimeEfficiency($this->teLevel ?? throw new \LogicException('A manufacturing line without TE level has no duration.')),
                SkillTimeModifier::forManufacturing(
                    self::levelOf($skillLevels, CachedCharacterSkill::SKILL_INDUSTRY),
                    self::levelOf($skillLevels, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY),
                    array_map(
                        static fn (int $skillId): int => self::levelOf($skillLevels, $skillId),
                        $this->scienceSkillIds,
                    ),
                )->times($this->structureTimeModifier),
            ),
        };
    }

    /**
     * @param array<int, int> $skillLevels
     */
    public static function levelOf(array $skillLevels, int $skillId): int
    {
        return \array_key_exists($skillId, $skillLevels) ? $skillLevels[$skillId] : self::UNTRAINED_LEVEL;
    }
}
