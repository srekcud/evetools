<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BomReconciliation
{
    /**
     * @param list<ExistingBomLine> $existing
     * @param list<PlannedBomLine>  $planned
     */
    public function decide(array $existing, array $planned, bool $refuseToDropWorkedLines): BomReconciliationPlan
    {
        return new BomReconciliationPlan([], [], []);
    }
}
