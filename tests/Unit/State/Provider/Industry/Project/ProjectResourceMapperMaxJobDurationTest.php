<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(ProjectResourceMapper::class)]
#[Group('issue-2183')]
final class ProjectResourceMapperMaxJobDurationTest extends TestCase
{
    public function testOnlyAnAcceptedMemberReadsTheMaximumJobDurationOfTheProject(): void
    {
        $project = new IndustryProject(new User());
        $project->enrolOwner();
        $project->changeProductionSettings($project->getProductionSettings()->withMaxJobDurationDays(7.0));
        $mapper = new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)));

        self::assertSame(
            [7.0, null],
            [
                $mapper->projectToResource($project, $project->getOwnerParticipant())->maxJobDurationDays,
                $mapper->projectToResource($project, null)->maxJobDurationDays,
            ],
        );
    }
}
