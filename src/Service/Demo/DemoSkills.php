<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedCharacterSkill;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionSkillRequirements;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DemoSkills
{
    private const int INVENTION_SKILL_LEVEL = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private InventionCatalog $inventions,
        private InventionSkillRequirements $inventionRequirements,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $skillIds = $this->inventionSkillIds();

        foreach ($world->ownerCharacters as $character) {
            foreach ($skillIds as $skillId) {
                $this->entityManager->persist((new CachedCharacterSkill())
                    ->setCharacter($character)
                    ->setSkillId($skillId)
                    ->setLevel(self::INVENTION_SKILL_LEVEL)
                    ->setCachedAt(new \DateTimeImmutable()));
            }
        }
        $this->entityManager->flush();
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
