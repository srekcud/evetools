<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Post;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\LineReservationService;
use App\ApiResource\Industry\Project\ProjectContributionResource;
use App\ApiResource\Input\Industry\Project\SubmitContributionInput;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\ContributorPaidPurchaseReader;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectContributionService;
use App\Tests\Unit\Support\BuildsOwnStockSupplyGuard;
use App\Service\Industry\Project\UnclaimedStockGuard;
use App\Service\JitaMarketService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Sync\ContributorWalletRefresher;
use App\State\Processor\Industry\Project\SubmitContributionProcessor;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\State\Provider\Industry\Project\ProjectDeleteProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Uid\Uuid;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(SubmitContributionProcessor::class)]
#[CoversClass(ProjectContributionService::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-362')]
#[Group('issue-363')]
class SubmitSoloContributionProcessorTest extends TestCase
{
    use BuildsOwnStockSupplyGuard;

    private const int ZYDRINE_TYPE_ID = 39;
    private const float ZYDRINE_BOM_PRICE = 1000.0;
    private const float ZYDRINE_JITA_PRICE = 1062.5;
    private const string OWNER_PILOT_NAME = 'Ilsa Verhoeven';

    private EntityManagerInterface&MockObject $entityManager;
    private SubmitContributionProcessor $processor;
    private IndustryProject $project;
    private IndustryProjectBomLine $zydrine;
    private User $owner;
    private ?IndustryProjectContribution $persistedContribution = null;

    protected function setUp(): void
    {
        $this->owner = new User();
        $ownerMain = (new Character())->setEveCharacterId(2120000101)->setName(self::OWNER_PILOT_NAME);
        $this->owner->addCharacter($ownerMain)->setMainCharacter($ownerMain);

        $this->project = new IndustryProject($this->owner);
        $this->assignId($this->project);
        $this->project->enrolOwner();
        $this->assignId($this->project->getMembers()->first());

        $this->zydrine = new IndustryProjectBomLine();
        $this->zydrine->setTypeId(self::ZYDRINE_TYPE_ID);
        $this->zydrine->setTypeName('Zydrine');
        $this->zydrine->setRequiredQuantity(25);
        $this->zydrine->setEstimatedPrice(self::ZYDRINE_BOM_PRICE);
        $this->assignId($this->zydrine);
        $this->project->addBomLine($this->zydrine);

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->owner);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);
        $memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $memberRepository->method('findOneBy')->willReturnCallback(
            function (array $criteria): ?IndustryProjectParticipant {
                foreach ($this->project->getMembers() as $member) {
                    if ($member->getUser() === $criteria['user'] && $member->getStatus() === $criteria['status']) {
                        return $member;
                    }
                }

                return null;
            },
        );
        $bomItemRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomItemRepository->method('find')->willReturn($this->zydrine);
        $contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $contributionRepository->method('findByMemberBomItemAndType')->willReturn(null);

        $jitaMarket = $this->createStub(JitaMarketService::class);
        $jitaMarket->method('getCheapestPercentilePrices')->willReturn([self::ZYDRINE_TYPE_ID => self::ZYDRINE_JITA_PRICE]);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('persist')->willReturnCallback(
            function (object $entity): void {
                if ($entity instanceof IndustryProjectContribution) {
                    $this->assignId($entity);
                    $this->project->receiveContribution($entity);
                    $this->persistedContribution = $entity;
                }
            },
        );

        $this->processor = new SubmitContributionProcessor(
            new AuthenticatedUser($security),
            $projectRepository,
            $memberRepository,
            $bomItemRepository,
            new ProjectContributionService($contributionRepository, $this->entityManager, $jitaMarket, $this->createStub(LineReservationService::class), $this->createStub(IndustryProjectService::class), $this->createStub(ContributorPaidPurchaseReader::class)),
            new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class))),
            new MercurePublisherService($this->createStub(HubInterface::class), new NullLogger()),
            $this->createStub(ContributorWalletRefresher::class),
            $this->createStub(UnclaimedStockGuard::class),
            $this->ownStockSupplyGuardOver(static fn (): array => []));
    }

    public function testContributionOfTheOwnerOfAProjectWithoutAnotherAcceptedParticipantIsApprovedAtSubmissionAndServesTheBomLine(): void
    {
        $before = new \DateTimeImmutable();

        $resource = $this->submitZydrine(10);

        $after = new \DateTimeImmutable();
        $contribution = $this->persistedContribution;
        self::assertNotNull($contribution);
        self::assertSame(
            ['material', 10, 10625.0, 'approved', self::OWNER_PILOT_NAME, 10],
            [
                $resource->type,
                $resource->quantity,
                $resource->estimatedValue,
                $resource->status,
                $resource->reviewedByCharacterName,
                $this->zydrine->getFulfilledQuantity(),
            ],
        );
        self::assertSame($this->owner, $contribution->getReviewedBy());
        self::assertNotNull($contribution->getReviewedAt());
        self::assertGreaterThanOrEqual($before, $contribution->getReviewedAt());
        self::assertLessThanOrEqual($after, $contribution->getReviewedAt());
    }

    public function testContributionOfTheOwnerStaysPendingWhenAnotherAdminIsAccepted(): void
    {
        $this->addParticipant(ParticipantRole::Admin, ParticipantStatus::Accepted);

        $resource = $this->submitZydrine(10);

        self::assertSame(
            ['pending', 10625.0, null, 0],
            [
                $resource->status,
                $resource->estimatedValue,
                $resource->reviewedByCharacterName,
                $this->zydrine->getFulfilledQuantity(),
            ],
        );
        self::assertNull($this->persistedContribution?->getReviewedBy());
        self::assertNull($this->persistedContribution?->getReviewedAt());
    }

    #[DataProvider('participantStatusesThatDoNotCount')]
    public function testContributionOfTheOwnerIsApprovedWhenTheOtherParticipantIsNotAccepted(ParticipantStatus $status): void
    {
        $this->addParticipant(ParticipantRole::Member, $status);

        $resource = $this->submitZydrine(6);

        self::assertSame(
            ['approved', 6375.0, 6],
            [$resource->status, $resource->estimatedValue, $this->zydrine->getFulfilledQuantity()],
        );
    }

    public static function participantStatusesThatDoNotCount(): iterable
    {
        yield 'pending' => [ParticipantStatus::Pending];
        yield 'removed' => [ParticipantStatus::Removed];
    }

    public function testSoloProjectStaysDeletableAfterTheOwnerContributionIsApproved(): void
    {
        $deleteProvider = $this->deleteProvider();
        $deletionVariables = ['id' => $this->project->getId()->toRfc4122()];

        $beforeContribution = $deleteProvider->provide(new Delete(), $deletionVariables);
        self::assertSame($this->project->getId()->toString(), $beforeContribution->id);

        $this->submitZydrine(10);

        $afterContribution = $deleteProvider->provide(new Delete(), $deletionVariables);
        self::assertSame($this->project->getId()->toString(), $afterContribution->id);
    }

    private function submitZydrine(int $quantity): ProjectContributionResource
    {
        $input = new SubmitContributionInput();
        $input->type = 'material';
        $input->bomItemId = $this->zydrine->getId()->toRfc4122();
        $input->quantity = $quantity;

        return $this->processor->process($input, new Post(), [
            'projectId' => $this->project->getId()->toRfc4122(),
        ]);
    }

    private function addParticipant(ParticipantRole $role, ParticipantStatus $status): void
    {
        $participant = new IndustryProjectParticipant();
        $participant->setUser(new User());
        $participant->setRole($role);
        $participant->setStatus($status);
        $this->assignId($participant);
        $this->project->enrol($participant);
    }

    private function deleteProvider(): ProjectDeleteProvider
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->owner);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);

        return new ProjectDeleteProvider(new AuthenticatedUser($security), $projectRepository);
    }

    private function assignId(object $entity): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, Uuid::v4());
    }
}
