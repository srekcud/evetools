<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\Project\ProjectSetupResource;
use App\ApiResource\Input\Industry\Project\SaveProjectSetupInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\PlanStatus;
use App\Enum\ProjectStatus;
use App\Enum\SourcingMarket;
use App\Message\ComputeProjectPlan;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectWorkStationChoices;
use App\Service\Industry\Project\SourcingMarketAccess;
use App\Service\Mercure\MercurePublisherService;
use App\State\Processor\Industry\Project\SaveProjectSetupProcessor;
use App\Tests\Unit\Service\Industry\Project\BuildsWorkStationChoices;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(SaveProjectSetupProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1540')]
final class SaveProjectSetupProcessorTest extends TestCase
{
    use BuildsWorkStationChoices;

    private const int TRITANIUM = 34;
    private const int NOCXIUM = 38;
    private const int MORPHITE = 11399;
    private const int ISHTAR = 12005;

    private EntityManagerInterface&MockObject $entityManager;
    private HubInterface&MockObject $hub;
    private IndustryProjectService&MockObject $projectService;
    private IndustryProjectBomLineRepository&MockObject $bomLineRepository;
    private IndustryProject $project;
    private User $owner;
    private User $member;
    private User $pendingMember;
    private User $admin;
    private User $outsider;
    private ?User $actor;
    private ?IndustryProject $foundProject;

    /** @var list<string> */
    private array $events = [];

    /** @var list<Update> */
    private array $published = [];

    private array $sent = [];

    private ?\Throwable $busFailure = null;

    protected function setUp(): void
    {
        $this->owner = $this->userWithId();
        $this->member = $this->userWithId();
        $this->pendingMember = $this->userWithId();
        $this->admin = $this->userWithId();
        $this->outsider = $this->userWithId();
        $this->actor = $this->owner;

        $this->project = (new IndustryProject())->setOwner($this->owner)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->foundProject = $this->project;
        $this->membershipOf($this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        $this->membershipOf($this->member, ParticipantRole::Member, ParticipantStatus::Accepted);
        $this->membershipOf($this->pendingMember, ParticipantRole::Member, ParticipantStatus::Pending);
        $this->membershipOf($this->admin, ParticipantRole::Admin, ParticipantStatus::Accepted);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('wrapInTransaction')->willReturnCallback(function (callable $work): mixed {
            $result = $work();
            $this->events[] = 'commit';

            return $result;
        });
        $this->entityManager->method('flush')->willReturnCallback(function (): void {
            $this->events[] = 'flush';
        });
        $this->hub = $this->createMock(HubInterface::class);
        $this->hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->events[] = 'publish';
            $this->published[] = $update;

            return 'update-id';
        });
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->projectService->expects($this->never())->method('planOf');
        $this->bomLineRepository = $this->createMock(IndustryProjectBomLineRepository::class);
        $this->bomLineRepository->method('findMaterialsByProject')->willReturnCallback(
            fn (): array => array_values(array_filter($this->project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => !$line->isJob())),
        );
    }

    #[Group('issue-1572')]
    public function testChangedStationsAndBlacklistAreLeftUnchangedAndTheComputationIsSentAfterTheCommit(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');
        $input = new SaveProjectSetupInput();
        $input->workStations = [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID];
        $input->blacklistTypeIds = [self::ISHTAR, self::NOCXIUM];
        $input->markets = [self::TRITANIUM => 'jita'];

        $resource = $this->save($input);

        self::assertSame(['flush', 'commit', 'dispatch'], array_values(array_diff($this->events, ['publish'])));
        self::assertSame([$this->project->getId()->toRfc4122(), false, null, PlanStatus::Computing->value], [$resource->id, $resource->bomRebuilt, $resource->marketsApplied, $resource->planStatus]);
        self::assertSame([$this->project->getId()->toRfc4122()], array_map(static fn (ComputeProjectPlan $message): string => $message->projectId, $this->sent));
        self::assertSame(PlanStatus::Computing, $this->project->getPlanStatus());
        self::assertSame([[], []], [$this->project->getWorkStations(), $this->project->getBlacklistTypeIds()]);
    }

    #[Group('issue-1572')]
    public function testAcceptedAdminSavesAndTheComputationIsSent(): void
    {
        $this->actor = $this->admin;
        $input = new SaveProjectSetupInput();
        $input->blacklistTypeIds = [self::ISHTAR];

        $resource = $this->save($input);

        self::assertSame(PlanStatus::Computing->value, $resource->planStatus);
        self::assertCount(1, $this->sent);
        self::assertSame([], $this->project->getBlacklistTypeIds());
    }

    #[Group('issue-1572')]
    public function testComputationThatCannotBeSentAnswers503LeavesTheSettingsAndFails(): void
    {
        $this->busFailure = new TransportException('Broker unreachable');
        $input = new SaveProjectSetupInput();
        $input->workStations = [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID];
        $input->blacklistTypeIds = [self::ISHTAR];

        $this->refusalOf($input, ServiceUnavailableHttpException::class);

        self::assertSame([[], []], [$this->project->getWorkStations(), $this->project->getBlacklistTypeIds()]);
        self::assertSame(PlanStatus::Failed, $this->project->getPlanStatus());
    }

    public function testNothingToChangeRebuildsNothingAndAppliesNoMarket(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([self::COMPONENTS_WORK => ['structureId' => self::RIGGED_STRUCTURE_ID, 'recommendedStructureId' => null]]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([self::TRITANIUM]));
        $input = new SaveProjectSetupInput();
        $input->workStations = [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID];
        $input->blacklistTypeIds = null;
        $input->markets = [];
        $this->projectService->expects($this->never())->method('buildBom');

        $resource = $this->save($input);

        self::assertSame([$this->project->getId()->toRfc4122(), false, 0, PlanStatus::Ready->value], [$resource->id, $resource->bomRebuilt, $resource->marketsApplied, $resource->planStatus]);
        self::assertSame([], $this->sent);
        self::assertSame([self::TRITANIUM], $this->project->getBlacklistTypeIds());
    }

    public function testSameStationsAndSameBlacklistInAnotherOrderRebuildNothingAndTheTwoMarketsAreApplied(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([self::COMPONENTS_WORK => ['structureId' => self::RIGGED_STRUCTURE_ID, 'recommendedStructureId' => null]]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([self::NOCXIUM, self::ISHTAR]));
        $tritanium = $this->materialLine(self::TRITANIUM);
        $morphite = $this->materialLine(self::MORPHITE);
        $input = new SaveProjectSetupInput();
        $input->workStations = [self::COMPONENTS_WORK => self::RIGGED_STRUCTURE_ID];
        $input->blacklistTypeIds = [self::ISHTAR, self::NOCXIUM, self::ISHTAR];
        $input->markets = [self::TRITANIUM => 'structure', self::MORPHITE => 'jita'];
        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->save($input);

        self::assertSame([false, 2], [$resource->bomRebuilt, $resource->marketsApplied]);
        self::assertSame([SourcingMarket::Structure, SourcingMarket::Jita], [$tritanium->getSourcingMarket(), $morphite->getSourcingMarket()]);
        self::assertSame([self::NOCXIUM, self::ISHTAR], $this->project->getBlacklistTypeIds());
    }

    public function testMarketOfATypeBoughtOnTwoMaterialLinesIsAppliedToBothLines(): void
    {
        $firstLine = $this->materialLine(self::MORPHITE);
        $secondLine = $this->materialLine(self::MORPHITE);
        $otherLine = $this->materialLine(self::TRITANIUM);
        $input = new SaveProjectSetupInput();
        $input->markets = [self::MORPHITE => 'structure'];

        $resource = $this->save($input);

        self::assertSame(2, $resource->marketsApplied);
        self::assertSame(
            [SourcingMarket::Structure, null, SourcingMarket::Structure],
            [$firstLine->getSourcingMarket(), $otherLine->getSourcingMarket(), $secondLine->getSourcingMarket()],
        );
    }

    public function testMarketForATypeNoMaterialLineBuysIsUnprocessableAndNoMarketIsAppliedNothingIsFlushedNorPublished(): void
    {
        $tritanium = $this->materialLine(self::TRITANIUM);
        $input = new SaveProjectSetupInput();
        $input->markets = [self::TRITANIUM => 'jita', self::ISHTAR => 'structure'];

        $refusal = $this->refusalOf($input, UnprocessableEntityHttpException::class);

        self::assertSame('No material line of the project buys the type 12005', $refusal->getMessage());
        self::assertNull($tritanium->getSourcingMarket());
        self::assertSame([], $this->events);
    }

    #[Group('issue-1572')]
    public function testStationOfAnotherOwnerIsNotJudgedByTheSetupAndTheComputationIsSent(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');
        $input = new SaveProjectSetupInput();
        $input->workStations = [self::COMPONENTS_WORK => 'Z'];

        $resource = $this->save($input);

        self::assertSame(PlanStatus::Computing->value, $resource->planStatus);
        self::assertCount(1, $this->sent);
        self::assertSame([], $this->project->getWorkStations());
    }

    public function testSetupOfACompletedProjectIsABadRequestEvenWhenNothingChanges(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->projectService->expects($this->never())->method('buildBom');

        $refusal = $this->refusalOf(new SaveProjectSetupInput(), BadRequestHttpException::class);

        self::assertSame('The setup of a completed project cannot be saved', $refusal->getMessage());
        self::assertSame([], $this->events);
    }

    public function testAcceptedMemberWhoIsNotAdminAndAnOutsiderAreRefusedAndNothingIsRebuiltFlushedNorPublished(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');
        $input = new SaveProjectSetupInput();
        $input->blacklistTypeIds = [self::ISHTAR];

        foreach ([$this->member, $this->pendingMember, $this->outsider] as $user) {
            $this->actor = $user;
            $this->refusalOf($input, AccessDeniedHttpException::class);
        }

        self::assertSame([], $this->project->getBlacklistTypeIds());
        self::assertSame([], $this->events);
    }

    public function testNoUserIsUnauthorizedUnknownAndMalformedProjectsAreNotFound(): void
    {
        $this->projectService->expects($this->never())->method('buildBom');
        $this->actor = null;
        $this->refusalOf(new SaveProjectSetupInput(), UnauthorizedHttpException::class);

        $this->actor = $this->owner;
        $this->foundProject = null;
        $this->refusalOf(new SaveProjectSetupInput(), NotFoundHttpException::class);

        $this->foundProject = $this->project;
        $malformed = null;
        try {
            $this->processor()->process(new SaveProjectSetupInput(), new Post(), ['projectId' => 'abc']);
        } catch (NotFoundHttpException $e) {
            $malformed = $e;
        }

        self::assertInstanceOf(NotFoundHttpException::class, $malformed);
        self::assertSame([], $this->events);
    }

    private function save(SaveProjectSetupInput $input): ProjectSetupResource
    {
        return $this->processor()->process($input, new Post(), ['projectId' => $this->project->getId()->toRfc4122()]);
    }

    private function refusalOf(SaveProjectSetupInput $input, string $exceptionClass): \Throwable
    {
        try {
            $this->save($input);
        } catch (\Throwable $e) {
            self::assertInstanceOf($exceptionClass, $e);

            return $e;
        }

        self::fail('The setup must be refused with '.$exceptionClass);
    }

    private function processor(): SaveProjectSetupProcessor
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->actor);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->foundProject);
        $participantRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $participantRepository->method('findOneBy')->willReturnCallback(function (array $criteria): ?IndustryProjectParticipant {
            foreach ($this->project->getMembers() as $participant) {
                if ($participant->getUser() === ($criteria['user'] ?? null)
                    && $participant->getStatus() === ($criteria['status'] ?? null)
                    && $participant->getRole() === ($criteria['role'] ?? null)
                ) {
                    return $participant;
                }
            }

            return null;
        });

        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            if (null !== $this->busFailure) {
                throw $this->busFailure;
            }
            $this->events[] = 'dispatch';
            $this->sent[] = $message instanceof Envelope ? $message->getMessage() : $message;

            return Envelope::wrap($message);
        });
        $collaborators = [
            AuthenticatedUser::class => new AuthenticatedUser($security),
            IndustryProjectRepository::class => $projectRepository,
            ProjectAccessChecker::class => new ProjectAccessChecker($participantRepository),
            SourcingMarketAccess::class => new SourcingMarketAccess($participantRepository),
            ProjectWorkStationChoices::class => $this->workStationChoicesOver($this->projectService),
            IndustryProjectService::class => $this->projectService,
            IndustryProjectBomLineRepository::class => $this->bomLineRepository,
            EntityManagerInterface::class => $this->entityManager,
            MercurePublisherService::class => new MercurePublisherService($this->hub, new NullLogger()),
            MessageBusInterface::class => $bus,
        ];

        return new SaveProjectSetupProcessor(...array_map(
            static fn (\ReflectionParameter $parameter): object => $collaborators[(string) $parameter->getType()],
            (new \ReflectionClass(SaveProjectSetupProcessor::class))->getConstructor()->getParameters(),
        ));
    }

    private function userWithId(): User
    {
        $user = new User();
        (new \ReflectionProperty($user, 'id'))->setValue($user, Uuid::v4());

        return $user;
    }

    private function membershipOf(User $user, ParticipantRole $role, ParticipantStatus $status): void
    {
        $this->project->addMember((new IndustryProjectParticipant())->setUser($user)->setRole($role)->setStatus($status));
    }

    private function materialLine(int $typeId): IndustryProjectBomLine
    {
        $line = (new IndustryProjectBomLine())->setTypeId($typeId)->setIsJob(false);
        $this->project->addBomItem($line);

        return $line;
    }
}
