<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

use App\Entity\FleetDoctrineFit;

final readonly class FitReport
{
    /**
     * @param list<array{skillId: int, skillName: ?string, level: int}> $requirements
     * @param list<array{characterId: int, characterName: string, verdict: string, gaps: list<array{skillId: int, skillName: ?string, requiredLevel: int, heldLevel: ?int}>}> $pilots
     * @param array<string, int> $countByVerdict
     */
    public function __construct(
        public FleetDoctrineFit $fit,
        public array $requirements,
        public array $pilots,
        public array $countByVerdict,
    ) {
    }
}
