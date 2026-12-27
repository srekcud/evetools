<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Industry\Domain\BlueprintCatalog;
use App\Service\Industry\Project\LaunchedJobNeeds;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;

trait BuildsLaunchedJobNeeds
{
    private function launchedJobNeeds(?BlueprintCatalog $blueprints = null): LaunchedJobNeeds
    {
        return new LaunchedJobNeeds($blueprints ?? new InMemoryBlueprintCatalog(), new InMemoryUserProductionStructures(), new InMemoryRigCategories());
    }
}
