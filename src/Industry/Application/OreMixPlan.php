<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class OreMixPlan
{
    /**
     * @param list<int> $unknownFamilySkillTypeIds
     */
    public function __construct(
        public OreMixMineralsPlan $minerals,
        public ?OreMixPurchase $oreMix,
        public ?OreMixUnavailableReason $unavailableReason,
        public int $unpricedOreCount,
        public array $unknownFamilySkillTypeIds,
    ) {
    }
}
