<?php

declare(strict_types=1);

namespace App\Industry\Application;

use App\Industry\Domain\Isk;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;

final readonly class ProductionPlanRequest
{
    /**
     * @param list<PlanTarget>          $targets
     * @param list<ProductionStructure> $structures    structures of the user
     * @param list<int>                 $blacklist     typeIds bought even when a recipe exists
     * @param array<int, Quantity>      $startingStock by typeId, consumed before the runs are computed (R9)
     * @param array<int, OwnedBlueprintUse> $ownedBlueprints by product typeId
     * @param array<string, ProductionStructure> $workStructures by WorkType value
     * @param array<int, Runs> $inventedCopyRuns runs of the blueprint copy the invention of a product yields, by product typeId
     * @param bool $keepsEveryTarget each target is its own job, never added up with another one of the same product
     */
    public function __construct(
        public array $targets,
        public array $structures,
        public FavoriteSystems $favoriteSystems,
        public array $blacklist = [],
        public array $startingStock = [],
        public StructureSelectionPolicy $selectionPolicy = new StructureSelectionPolicy(false, new Isk(0.0)),
        public array $ownedBlueprints = [],
        public array $workStructures = [],
        public array $inventedCopyRuns = [],
        public bool $keepsEveryTarget = false,
    ) {
    }
}
