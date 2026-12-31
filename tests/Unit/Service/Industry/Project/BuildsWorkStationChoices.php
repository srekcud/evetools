<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Industry\Application\CourierHub;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\WorkStationAdvisor;
use App\Industry\Application\WorkTypeClassifier;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\ProjectWorkStations;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryShipProducts;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\MockObject\MockObject;

trait BuildsWorkStationChoices
{
    private const string WORKSHOP_STRUCTURE_ID = 'A';
    private const string RIGGED_STRUCTURE_ID = 'C';
    private const string COMPONENTS_WORK = 'components';

    private function workStationChoicesOver(IndustryProjectService&MockObject $projectService): ProjectWorkStationChoices
    {
        return new ProjectWorkStationChoices($projectService, $this->workStationsOver($projectService, ProjectLineFulfillments::none()));
    }

    private function workStationsOver(IndustryProjectService&MockObject $projectService, ProjectLineFulfillments $fulfillments): ProjectWorkStations
    {
        $plan = new Plan(
            [new Job(Example::PRODUCT_TYPE_ID, ActivityKind::Manufacturing, new Runs(10), new MaterialEfficiency(0), new TimeEfficiency(0), [Example::MATERIAL_TYPE_ID => new Quantity(100_000)])],
            [Example::MATERIAL_TYPE_ID => new Quantity(100_000)],
            [],
        );
        $projectService->method('planOf')->willReturn(new PlannedProduction($plan, []));
        $projectService->method('structuresOf')->willReturn([Example::workshopStructureWithoutRig(), Example::structureC()]);
        $projectService->method('favoriteSystemsOf')->willReturn(new FavoriteSystems(Example::WORKSHOP_SYSTEM_ID, null, new CourierHub(Example::THREE_JUMPS_SYSTEM_ID, 800.0, 50.0)));

        $classifier = new WorkTypeClassifier(new InMemoryShipProducts());
        $advisor = new WorkStationAdvisor(
            new InMemoryBlueprintCatalog(Example::recipe()),
            new InMemoryRigCategories([Example::PRODUCT_TYPE_ID => Example::PRODUCT_CATEGORY]),
            Example::comparator(),
            Example::costIndices(),
            Example::itemVolumes(),
            $classifier,
            Example::jumpDistances(),
        );

        $containerFulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $containerFulfillment->method('of')->willReturn($fulfillments);

        return new ProjectWorkStations($projectService, $advisor, $classifier, $containerFulfillment);
    }
}
