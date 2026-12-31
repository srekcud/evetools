<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Application\PlannedProduction;
use App\Industry\Application\WorkTransportKind;
use App\Industry\Application\WorkTransportLeg;
use App\Industry\Application\WorkTypeAdvice;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\ProjectWorkStations;
use App\Service\Industry\Project\StockNettedLines;
use App\Tests\Unit\Industry\Application\Double\StructureTotalCostExample as Example;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectWorkStations::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2156')]
final class ProjectWorkStationsStockTest extends TestCase
{
    use BuildsWorkStationChoices;

    private const int PLANNED_MATERIAL_QUANTITY = 100_000;
    private const int NETTED_MATERIAL_QUANTITY = 40_000;

    private IndustryProjectService&MockObject $projectService;
    private IndustryProject $project;

    protected function setUp(): void
    {
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->project = new IndustryProject(new User());
    }

    public function testWithoutStockInTheContainerEveryMaterialTravelsByCourier(): void
    {
        $advices = $this->adviceWith(ProjectLineFulfillments::none());

        self::assertGreaterThan(0.0, $this->courierCubicMetersOf($advices));
    }

    public function testMaterialsHeldByTheProjectContainerAreNotCharged(): void
    {
        $fulfillments = new ProjectLineFulfillments(ContainerStockState::Known, [Example::MATERIAL_TYPE_ID => self::PLANNED_MATERIAL_QUANTITY]);

        self::assertSame(0.0, $this->courierCubicMetersOf($this->adviceWith($fulfillments)));
    }

    public function testStockOfAContainerThatCannotBeReadIsNeverAssumed(): void
    {
        $fulfillments = new ProjectLineFulfillments(ContainerStockState::Unknown, [Example::MATERIAL_TYPE_ID => self::PLANNED_MATERIAL_QUANTITY]);

        self::assertEqualsWithDelta($this->courierCubicMetersOf($this->adviceWith(ProjectLineFulfillments::none())), $this->courierCubicMetersOf($this->adviceWith($fulfillments)), 0.001);
    }

    public function testTheNetPlanOfTheContainerStockReplacesTheGrossPlan(): void
    {
        $netted = new PlannedProduction($this->planNeeding(self::NETTED_MATERIAL_QUANTITY), []);
        $fulfillments = new ProjectLineFulfillments(ContainerStockState::Known, [], [], StockNettedLines::none()->withNettedProduction($netted));

        $grossCubicMeters = $this->courierCubicMetersOf($this->adviceWith(ProjectLineFulfillments::none()));

        self::assertEqualsWithDelta($grossCubicMeters * self::NETTED_MATERIAL_QUANTITY / self::PLANNED_MATERIAL_QUANTITY, $this->courierCubicMetersOf($this->adviceWith($fulfillments)), 0.001);
    }

    /**
     * @return list<WorkTypeAdvice>
     */
    private function adviceWith(ProjectLineFulfillments $fulfillments): array
    {
        $this->projectService->method('planOf')->willReturn(new PlannedProduction($this->planNeeding(self::PLANNED_MATERIAL_QUANTITY), []));
        $this->workStationChoicesOver($this->projectService);

        $workStations = $this->workStationsOver($this->projectService, $fulfillments);

        return $workStations->adviceOf($this->project, new PlannedProduction($this->planNeeding(self::PLANNED_MATERIAL_QUANTITY), []));
    }

    /**
     * @param list<WorkTypeAdvice> $advices
     */
    private function courierCubicMetersOf(array $advices): float
    {
        $cubicMeters = 0.0;
        foreach ($advices as $advice) {
            foreach ($advice->rows as $row) {
                foreach ($row->transportLegs as $leg) {
                    $cubicMeters += WorkTransportKind::Courier === $leg->kind ? $leg->cubicMeters : 0.0;
                }
            }
        }

        return $cubicMeters;
    }

    private function planNeeding(int $materialQuantity): Plan
    {
        return new Plan(
            [new Job(Example::PRODUCT_TYPE_ID, ActivityKind::Manufacturing, new Runs(10), new MaterialEfficiency(0), new TimeEfficiency(0), [Example::MATERIAL_TYPE_ID => new Quantity($materialQuantity)])],
            [Example::MATERIAL_TYPE_ID => new Quantity($materialQuantity)],
            [],
        );
    }
}
