<?php

declare(strict_types=1);

namespace App\Service\Mining;

use App\Entity\ReprocessingProfile;
use App\Enum\ReprocessingFailure;
use App\Repository\Sde\InvTypeRepository;
use Psr\Clock\ClockInterface;

final readonly class ReprocessingProfileRecalculator
{
    public function __construct(
        private ReprocessingSkillLevelReader $skillLevelReader,
        private ReprocessingYieldCalculator $yieldCalculator,
        private InvTypeRepository $invTypeRepository,
        private ClockInterface $clock,
    ) {
    }

    public function recalculate(ReprocessingProfile $profile): void
    {
        $levels = $this->skillLevelReader->read($profile->getCharacter());
        $profile->setComputedAt($this->clock->now());

        if ($levels instanceof ReprocessingFailure) {
            $profile
                ->setReprocessingLevel(null)
                ->setReprocessingEfficiencyLevel(null)
                ->setOreProcessingLevel(null)
                ->setOreProcessingLevels(null)
                ->setReprocessYield(null)
                ->setFailure($levels);

            return;
        }

        $oreProcessingLevel = $levels->oreProcessing($profile->getOreProcessingSkillTypeId());

        $profile
            ->setReprocessingLevel($levels->reprocessing)
            ->setReprocessingEfficiencyLevel($levels->reprocessingEfficiency)
            ->setOreProcessingLevel($oreProcessingLevel)
            ->setOreProcessingLevels($this->oreProcessingLevelsOf($levels))
            ->setReprocessYield($this->yieldCalculator->calculate(
                $levels->reprocessing,
                $levels->reprocessingEfficiency,
                $oreProcessingLevel,
                $profile->getLocation(),
                $profile->getRigTier(),
                $profile->getSecurity(),
                $profile->getImplantPercent(),
            ))
            ->setFailure(null);
    }

    /**
     * @return array<int, int>
     */
    private function oreProcessingLevelsOf(ReprocessingSkillLevels $levels): array
    {
        $oreProcessingLevels = [];
        foreach ($this->invTypeRepository->findOreProcessingSkills() as $skill) {
            $oreProcessingLevels[$skill['typeId']] = $levels->oreProcessing($skill['typeId']);
        }

        return $oreProcessingLevels;
    }
}
