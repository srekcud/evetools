<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedCharacterSkill;
use App\Entity\Sde\InvType;
use App\Repository\Sde\InvTypeRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoSkills
{
    public const int SCIENCE_GROUP_ID = 270;
    public const int SCIENCE_SKILL_LEVEL = 4;
    public const array TRAINED_LEVELS = [
        CachedCharacterSkill::SKILL_INDUSTRY => 5,
        CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 5,
        CachedCharacterSkill::SKILL_MASS_PRODUCTION => 5,
        CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 4,
        CachedCharacterSkill::SKILL_REACTIONS => 4,
        CachedCharacterSkill::SKILL_MASS_REACTIONS => 4,
        CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 3,
        CachedCharacterSkill::SKILL_SCIENCE => 5,
        CachedCharacterSkill::SKILL_RESEARCH => 4,
        CachedCharacterSkill::SKILL_METALLURGY => 4,
        CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 5,
        CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION => 5,
        CachedCharacterSkill::SKILL_ACCOUNTING => 5,
        CachedCharacterSkill::SKILL_BROKER_RELATIONS => 5,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private InvTypeRepository $typeRepository,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $levels = $this->levelsBySkillId();
        foreach ($world->ownerCharacters as $character) {
            foreach ($levels as $skillId => $level) {
                $this->entityManager->persist((new CachedCharacterSkill())
                    ->setCharacter($character)
                    ->setSkillId($skillId)
                    ->setLevel($level));
            }
        }
        $this->entityManager->flush();
    }

    /**
     * @return array<int, int>
     */
    private function levelsBySkillId(): array
    {
        $scienceSkills = array_filter(
            $this->typeRepository->findByGroupIds([self::SCIENCE_GROUP_ID]),
            static fn (InvType $type): bool => $type->isPublished(),
        );
        $levels = array_fill_keys(
            array_map(static fn (InvType $type): int => $type->getTypeId(), $scienceSkills),
            self::SCIENCE_SKILL_LEVEL,
        );

        return array_replace($levels, self::TRAINED_LEVELS);
    }
}
