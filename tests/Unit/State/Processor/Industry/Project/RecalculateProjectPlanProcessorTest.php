<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\Project\ProjectPlanRecalculationResource;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Exception\PlanComputationInProgress;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\OpenProjectsJobMatcher;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\State\Processor\Industry\Project\RecalculateProjectPlanProcessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversClass(RecalculateProjectPlanProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2143')]
final class RecalculateProjectPlanProcessorTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int ISHTAR = 12_005;

    private EntityManagerInterface&MockObject $entityManager;
    private IndustryProjectService&MockObject $projectService;
    private OpenProjectsJobMatcher&MockObject $jobMatcher;
    private IndustryProject $project;
    private User $owner;
    private User $actor;
    private ?IndustryProject $foundProject;
    private RecalculateProjectPlanProcessor $processor;

    protected function setUp(): void
    {
        $this->owner = new User();
        $this->actor = $this->owner;
        $this->project = (new IndustryProject($this->owner))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->foundProject = $this->project;
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->jobMatcher = $this->createMock(OpenProjectsJobMatcher::class);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturnCallback(fn (): User => $this->actor);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturnCallback(fn (): ?IndustryProject => $this->foundProject);

        $this->processor = new RecalculateProjectPlanProcessor(
            new AuthenticatedUser($security),
            $projectRepository,
            new ProjectAccessChecker($this->createStub(IndustryProjectParticipantRepository::class)),
            $this->projectService,
            $this->jobMatcher,
            $this->entityManager,
        );
    }

    public function testOwnerRebuildsThePlanRefusingToDropWorkedLinesThenFlushesThenMatchesTheJobs(): void
    {
        $calls = [];
        $this->projectService->expects($this->once())->method('buildBom')
            ->with($this->project, $this->owner, true)
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'buildBom';
            });
        $this->jobMatcher->expects($this->once())->method('matchOpenProjectsOf')
            ->with($this->owner)
            ->willReturnCallback(static function () use (&$calls): void {
                $calls[] = 'matchJobs';
            });
        $this->entityManager->method('flush')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'flush';
        });

        $this->recalculate();

        self::assertSame(['buildBom', 'flush', 'matchJobs', 'flush'], $calls);
    }

    #[Group('issue-2163')]
    public function testOwnerRebuildReleasesTheContributedLinesTheRecalculatedPlanNoLongerNeeds(): void
    {
        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, true, true);

        $this->recalculate();
    }

    public function testDraftProjectAlsoRefusesToDropWorkedLines(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, true);

        $this->recalculate();
    }

    public function testResourceTellsTheProjectAndHowManyLinesTheRebuiltPlanHolds(): void
    {
        $this->project->addBomLine((new IndustryProjectBomLine())->setTypeId(self::TRITANIUM)->setTypeName('Tritanium')->setRequiredQuantity(10));
        $this->project->addBomLine((new IndustryProjectBomLine())->setTypeId(self::ISHTAR)->setTypeName('Ishtar')->setRequiredQuantity(1)->setIsJob(true));

        $resource = $this->recalculate();

        self::assertSame($this->project->getId()->toRfc4122(), $resource->projectId);
        self::assertSame(2, $resource->bomLineCount);
    }

    public function testRefusalToDropAWorkedLineAnswers400WithItsReasonAndMatchesNothing(): void
    {
        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('Line Ishtar carries a linked job and cannot be removed'));
        $this->jobMatcher->expects($this->never())->method('matchOpenProjectsOf');
        $this->entityManager->expects($this->never())->method('flush');

        try {
            $this->recalculate();
            self::fail('The recalculation should have been refused');
        } catch (BadRequestHttpException $refusal) {
            self::assertSame('Line Ishtar carries a linked job and cannot be removed', $refusal->getMessage());
        }
    }

    public function testPlanStillComputingAnswers400(): void
    {
        $this->projectService->method('buildBom')->willThrowException(new PlanComputationInProgress());

        $this->expectException(BadRequestHttpException::class);

        $this->recalculate();
    }

    public function testOnlyTheOwnerMayRecalculateAndNothingIsRebuilt(): void
    {
        $this->actor = new User();
        $this->projectService->expects($this->never())->method('buildBom');
        $this->jobMatcher->expects($this->never())->method('matchOpenProjectsOf');

        $this->expectException(AccessDeniedHttpException::class);

        $this->recalculate();
    }

    public function testUnknownProjectAnswers404(): void
    {
        $this->foundProject = null;
        $this->projectService->expects($this->never())->method('buildBom');

        $this->expectException(NotFoundHttpException::class);

        $this->recalculate();
    }

    private function recalculate(): ProjectPlanRecalculationResource
    {
        return $this->processor->process(null, new Post(), ['projectId' => $this->project->getId()->toRfc4122()]);
    }
}
