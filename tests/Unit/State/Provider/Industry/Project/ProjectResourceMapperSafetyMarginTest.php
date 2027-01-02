<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectResourceMapper::class)]
#[CoversClass(ProjectRawMaterialSafetyMargins::class)]
#[Group('issue-2245')]
final class ProjectResourceMapperSafetyMarginTest extends TestCase
{
    private const int ACCOUNT_DEFAULT_PERCENT = 5;

    public function testAProjectWithoutOverrideFollowsTheAccountDefaultOfItsOwner(): void
    {
        $resource = $this->mapper()->projectToResource($project = $this->project(null), $project->getOwnerParticipant());

        self::assertSame([null, self::ACCOUNT_DEFAULT_PERCENT], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    public function testAProjectOverrideWinsOverTheAccountDefault(): void
    {
        $resource = $this->mapper()->projectToResource($project = $this->project(new RawMaterialSafetyMargin(10)), $project->getOwnerParticipant());

        self::assertSame([10, 10], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    public function testOnlyAnAcceptedMemberReadsTheSafetyMargin(): void
    {
        $resource = $this->mapper()->projectToResource($this->project(new RawMaterialSafetyMargin(10)), null);

        self::assertSame([null, null], [$resource->rawMaterialSafetyMarginPercent, $resource->effectiveRawMaterialSafetyMarginPercent]);
    }

    public function testAnOwnerWithoutSettingsHasNoMargin(): void
    {
        $project = $this->project(null);
        $mapper = new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)));

        self::assertSame(0, $mapper->projectToResource($project, $project->getOwnerParticipant())->effectiveRawMaterialSafetyMarginPercent);
    }

    private function project(?RawMaterialSafetyMargin $override): IndustryProject
    {
        $project = new IndustryProject(new User());
        $project->enrolOwner();
        $project->changeProductionSettings($project->getProductionSettings()->withRawMaterialSafetyMargin($override));

        return $project;
    }

    private function mapper(): ProjectResourceMapper
    {
        $settings = (new IndustryUserSettings())->changeRawMaterialSafetyMargin(new RawMaterialSafetyMargin(self::ACCOUNT_DEFAULT_PERCENT));
        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn($settings);

        return new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($settingsRepository));
    }
}
