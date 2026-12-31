<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class UnstoredPlans implements StoredPlans
{
    public function remember(string $projectId, string $ownerId, ProductionPlanRequest $request, \Closure $compute): PlannedProduction
    {
        return $compute();
    }
}
