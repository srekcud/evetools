<?php

declare(strict_types=1);

namespace App\Service\Mining;

use App\Entity\ReprocessingProfile;

final readonly class OreFamilyYields
{
    public function __construct(private ReprocessingYieldCalculator $yieldCalculator)
    {
    }

    /**
     * @return array<int, float> reprocessing yield by ore processing skill typeId
     */
    public function forProfile(ReprocessingProfile $profile): array
    {
        $reprocessingLevel = $profile->getReprocessingLevel();
        $reprocessingEfficiencyLevel = $profile->getReprocessingEfficiencyLevel();
        $oreProcessingLevels = $profile->getOreProcessingLevels();
        if (null === $reprocessingLevel || null === $reprocessingEfficiencyLevel || null === $oreProcessingLevels) {
            return [];
        }

        $yields = [];
        foreach ($oreProcessingLevels as $skillTypeId => $oreProcessingLevel) {
            $yields[$skillTypeId] = $this->yieldCalculator->calculate(
                $reprocessingLevel,
                $reprocessingEfficiencyLevel,
                $oreProcessingLevel,
                $profile->getLocation(),
                $profile->getRigTier(),
                $profile->getSecurity(),
                $profile->getImplantPercent(),
            );
        }

        return $yields;
    }
}
