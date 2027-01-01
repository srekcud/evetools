<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedCharacterAttributes;
use App\Entity\CachedCharacterSkill;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionSkillRequirements;
use App\Industry\Domain\SkillTraining;
use App\Repository\Sde\DgmTypeAttributeRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoSkills
{
    private const int MAX_LEVEL = 5;
    private const int INVENTION_SKILL_LEVEL = self::MAX_LEVEL;
    private const int RANK_ATTRIBUTE_ID = 275;
    private const int TRAINING_PROGRESS_DIVISOR = 3;
    private const array LEVEL_BY_SKILL_ID = [
        CachedCharacterSkill::SKILL_ACCOUNTING => 5,
        CachedCharacterSkill::SKILL_BROKER_RELATIONS => 5,
        CachedCharacterSkill::SKILL_INDUSTRY => 5,
        CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 5,
        CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5,
        CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 4,
        CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 5,
        CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION => 4,
        CachedCharacterSkill::SKILL_REACTIONS => 4,
        CachedCharacterSkill::SKILL_MASS_REACTIONS => 4,
        CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 3,
        CachedCharacterSkill::SKILL_SCIENCE => 5,
        CachedCharacterSkill::SKILL_RESEARCH => 4,
        CachedCharacterSkill::SKILL_METALLURGY => 4,
        CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 5,
        CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 5,
    ];
    private const array ATTRIBUTES = ['intelligence' => 27, 'memory' => 21, 'perception' => 20, 'willpower' => 20, 'charisma' => 19];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private InventionCatalog $inventions,
        private InventionSkillRequirements $inventionRequirements,
        private DgmTypeAttributeRepository $typeAttributes,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $levels = self::LEVEL_BY_SKILL_ID;
        foreach ($this->inventionSkillIds() as $skillId) {
            $levels[$skillId] = self::INVENTION_SKILL_LEVEL;
        }
        $ranks = $this->ranksOf(array_keys($levels));
        $now = new \DateTimeImmutable();

        foreach ($world->ownerCharacters as $character) {
            $character->setAllSkillsSyncedAt($now);
            foreach ($levels as $skillId => $level) {
                $this->entityManager->persist((new CachedCharacterSkill())
                    ->setCharacter($character)
                    ->setSkillId($skillId)
                    ->setLevel($level)
                    ->setSkillPoints(self::skillPointsOf($ranks[$skillId], $level))
                    ->setCachedAt($now));
            }
            $this->entityManager->persist((new CachedCharacterAttributes())
                ->setCharacter($character)
                ->setAttributes(...self::ATTRIBUTES)
                ->setCachedAt($now));
        }
        $this->entityManager->flush();
    }

    private static function skillPointsOf(int $rank, int $level): int
    {
        $trained = SkillTraining::pointsForLevel($rank, $level);
        if ($level === self::MAX_LEVEL) {
            return $trained;
        }

        return $trained + intdiv(SkillTraining::pointsForLevel($rank, $level + 1) - $trained, self::TRAINING_PROGRESS_DIVISOR);
    }

    /**
     * @param list<int> $skillIds
     *
     * @return array<int, int>
     */
    private function ranksOf(array $skillIds): array
    {
        $values = $this->typeAttributes->findValuesByTypeIds($skillIds, [self::RANK_ATTRIBUTE_ID]);
        $ranks = [];
        foreach ($skillIds as $skillId) {
            $rank = $values[$skillId][self::RANK_ATTRIBUTE_ID] ?? throw new \RuntimeException(sprintf('No training rank for skill %d: run "make sde-import" first.', $skillId));
            $ranks[$skillId] = (int) $rank;
        }

        return $ranks;
    }

    /**
     * @return list<int>
     */
    private function inventionSkillIds(): array
    {
        $recipe = $this->inventions->inventionOf(DemoIndustry::T2_PRODUCT_TYPE_ID)
            ?? throw new \RuntimeException(sprintf('No invention data for type %d: run "make sde-import" first.', DemoIndustry::T2_PRODUCT_TYPE_ID));
        $requirement = $this->inventionRequirements->of($recipe->t1BlueprintTypeId);

        $skillIds = $requirement->scienceSkillTypeIds;
        if ($requirement->encryptionSkillTypeId !== null) {
            $skillIds[] = $requirement->encryptionSkillTypeId;
        }

        return $skillIds;
    }
}
