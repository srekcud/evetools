<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface StoredPlans
{
    /**
     * @param \Closure(): PlannedProduction $compute
     */
    public function remember(string $projectId, string $ownerId, ProductionPlanRequest $request, \Closure $compute): PlannedProduction;
}
