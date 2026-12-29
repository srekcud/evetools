<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\Project\ProjectUnclaimedStockAllocationResource;
use App\ApiResource\Input\Industry\Project\AllocateAllUnclaimedStockInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\UnclaimedStockBulkAllocation;
use App\Service\Industry\Project\UnclaimedStockBulkAllocator;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Mercure\MercurePublisherService;
use App\State\Processor\Industry\Project\AllocateAllUnclaimedStockProcessor;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;

#[CoversClass(AllocateAllUnclaimedStockProcessor::class)]
#[Group('issue-1771')]
#[AllowMockObjectsWithoutExpectations]
final class AllocateAllUnclaimedStockProcessorTest extends TestCase
{
    private User $owner;
    private User $memberUser;
    private User $actingUser;
    private IndustryProject $project;
    private IndustryProjectParticipant $member;
    private IndustryProjectParticipant $pendingMember;
    private UnclaimedStockBulkAllocator&MockObject $allocator;
    private HubInterface&MockObject $hub;
    private AllocateAllUnclaimedStockProcessor $processor;

    protected function setUp(): void
    {
        $this->owner = new User();
        $this->memberUser = new User();
        $this->actingUser = $this->owner;
        $this->project = (new IndustryProject())->setOwner($this->owner)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->assignId($this->project);
        $this->project->enrolOwner();
        $this->assignId($this->project->getOwnerParticipant());
        $this->member = $this->addParticipant($this->memberUser, ParticipantStatus::Accepted);
        $this->pendingMember = $this->addParticipant(new User(), ParticipantStatus::Pending);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturnCallback(fn (): User => $this->actingUser);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);
        $this->allocator = $this->createMock(UnclaimedStockBulkAllocator::class);
        $this->hub = $this->createMock(HubInterface::class);

        $this->processor = new AllocateAllUnclaimedStockProcessor(
            new AuthenticatedUser($security),
            $projectRepository,
            new ProjectAccessChecker($this->createStub(IndustryProjectParticipantRepository::class)),
            $this->allocator,
            new MercurePublisherService($this->hub, new NullLogger()));
    }

    public function testOwnerAssignsAllTheUnclaimedStockToAnAcceptedParticipantAndTheProjectIsNotifiedOnce(): void
    {
        $payloads = new \ArrayObject();
        $this->hub->expects(self::atLeastOnce())->method('publish')->willReturnCallback(static function (Update $update) use ($payloads): string {
            $payloads[] = json_decode($update->getData(), true);

            return 'update-id';
        });
        $line = (new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium');
        $contribution = (new IndustryProjectContribution())->setBomItem($line)->setQuantity(50)->setMember($this->member);
        $this->assignId($contribution);
        $skipped = new UnclaimedStockLine(Uuid::v4()->toRfc4122(), 35, 'Pyerite', 20);
        $this->allocator->expects(self::once())->method('assignAll')->with($this->project, $this->member, $this->owner)->willReturn(new UnclaimedStockBulkAllocation([$contribution], [$skipped]));

        $resource = $this->process('assign', $this->member);

        self::assertSame([[$line->getId()->toRfc4122(), 'Tritanium', 50]], array_map(static fn (array $row): array => [$row['bomItemId'], $row['typeName'], $row['quantity']], $resource->allocated));
        self::assertSame([[$skipped->bomLineId, 'Pyerite', 20]], array_map(static fn (array $row): array => [$row['bomItemId'], $row['typeName'], $row['quantity']], $resource->skipped));
        self::assertCount(1, $payloads);
        self::assertSame(['unclaimed_stock_allocated', 'assign'], [$payloads[0]['action'], $payloads[0]['data']['mode']]);
    }

    public function testOwnerDonatesAllTheUnclaimedStock(): void
    {
        $this->allocator->expects(self::once())->method('donateAll')->with($this->project, $this->owner)->willReturn(new UnclaimedStockBulkAllocation([], []));
        $this->allocator->expects(self::never())->method('assignAll');

        $resource = $this->process('donate');

        self::assertSame(['donate', $this->project->getId()->toRfc4122()], [$resource->mode, $resource->projectId]);
    }

    public function testNonOwnerIsRefusedEvenWhenAnAdmin(): void
    {
        $adminUser = new User();
        $this->addParticipant($adminUser, ParticipantStatus::Accepted, ParticipantRole::Admin);
        $this->allocator->expects(self::never())->method('donateAll');
        $this->hub->expects(self::never())->method('publish');

        foreach ([$this->memberUser, $adminUser] as $user) {
            $this->actingUser = $user;
            try {
                $this->process('donate');
                self::fail('The allocation was accepted');
            } catch (AccessDeniedHttpException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAssignmentNeedsAnAcceptedParticipantOfTheProject(): void
    {
        $this->allocator->expects(self::never())->method('assignAll');

        foreach ([null, $this->pendingMember, (new IndustryProjectParticipant())->setUser(new User())->setStatus(ParticipantStatus::Accepted)->setRole(ParticipantRole::Member)] as $recipient) {
            if (null !== $recipient) {
                $this->assignId($recipient);
            }
            try {
                $this->process('assign', $recipient);
                self::fail('The assignment was accepted');
            } catch (BadRequestHttpException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testARefusalOfTheAllocationIsABadRequestAndNothingIsPublished(): void
    {
        $this->allocator->method('donateAll')->willThrowException(new \DomainException('The quantity exceeds the unclaimed stock of the line (10).'));
        $this->hub->expects(self::never())->method('publish');

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('exceeds the unclaimed stock');

        $this->process('donate');
    }

    public function testTheContributionApiDeclaresTheOwnerAllocateAllOperationUnderTheProject(): void
    {
        $operations = (new \ReflectionClass(ProjectUnclaimedStockAllocationResource::class))->getAttributes(ApiResource::class)[0]->newInstance()->getOperations();
        $posts = array_values(array_filter(iterator_to_array($operations), static fn (object $operation): bool => $operation instanceof Post));

        self::assertCount(1, $posts);
        self::assertSame('/industry/projects/{projectId}/unclaimed-stock/allocations', $posts[0]->getUriTemplate());
        $input = $posts[0]->getInput();
        self::assertSame(AllocateAllUnclaimedStockInput::class, \is_array($input) ? $input['class'] : $input);
        self::assertArrayHasKey('projectId', $posts[0]->getUriVariables());
    }

    private function process(string $mode, ?IndustryProjectParticipant $recipient = null): ProjectUnclaimedStockAllocationResource
    {
        $input = new AllocateAllUnclaimedStockInput();
        $input->mode = $mode;
        $input->participantId = $recipient?->getId()->toRfc4122();

        return $this->processor->process($input, new Post(), ['projectId' => $this->project->getId()->toRfc4122()]);
    }

    private function addParticipant(User $user, ParticipantStatus $status, ParticipantRole $role = ParticipantRole::Member): IndustryProjectParticipant
    {
        $participant = (new IndustryProjectParticipant())->setUser($user)->setRole($role)->setStatus($status);
        $this->assignId($participant);
        $this->project->addMember($participant);

        return $participant;
    }

    private function assignId(object $entity): void
    {
        (new \ReflectionProperty($entity, 'id'))->setValue($entity, Uuid::v4());
    }
}
