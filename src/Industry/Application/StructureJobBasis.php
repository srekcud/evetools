<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\Runs;

final readonly class StructureJobBasis
{
    public function __construct(public Recipe $recipe, public Runs $referenceRuns)
    {
    }

    public function memoryKeyFor(ActivityKind $activity, ?string $productCategory, int $favoriteSolarSystemId): string
    {
        $materials = [];
        foreach ($this->recipe->materials as $material) {
            $materials[] = [$material->typeId, $material->baseQuantityPerRun->value];
        }

        return serialize([
            'total-cost',
            $activity->name,
            $productCategory,
            $favoriteSolarSystemId,
            $this->recipe->activity->name,
            $this->recipe->productTypeId,
            $this->recipe->outputPerRun->value,
            $this->referenceRuns->value,
            $materials,
        ]);
    }
}
