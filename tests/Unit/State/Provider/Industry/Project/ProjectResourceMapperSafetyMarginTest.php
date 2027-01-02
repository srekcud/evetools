<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectResourceMapper::class)]
#[Group('issue-2245')]
final class ProjectResourceMapperSafetyMarginTest extends TestCase
{
    public function testAnAcceptedMemberReadsTheMarginOfTheProjectAndTheEffectiveOne(): void
    {
        $project = $this->project(10);

        $resource = (new ProjectResourceMapper())->projectToResource($project, $project->getOwnerParticipant(), effectiveRawMaterialSafetyMarginPercent: 10);

        self::assertSame([10, 10], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    public function testOnlyAnAcceptedMemberReadsTheSafetyMargin(): void
    {
        $resource = (new ProjectResourceMapper())->projectToResource($this->project(10), null, effectiveRawMaterialSafetyMarginPercent: 10);

        self::assertSame([null, null], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    public function testAProjectListLeavesTheEffectiveMarginUnread(): void
    {
        $project = $this->project(null);

        $resource = (new ProjectResourceMapper())->projectToResource($project, $project->getOwnerParticipant());

        self::assertSame([null, null], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    private function project(?int $overridePercent): IndustryProject
    {
        $project = new IndustryProject(new User());
        $project->enrolOwner();
        $project->changeProductionSettings($project->getProductionSettings()->withRawMaterialSafetyMarginPercent($overridePercent));

        return $project;
    }
}
