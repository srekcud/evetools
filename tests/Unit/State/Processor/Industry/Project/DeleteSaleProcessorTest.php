<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Delete;
use App\Entity\Character;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Mercure\MercurePublisherService;
use App\State\Processor\Industry\Project\DeleteSaleProcessor;
use App\State\Provider\Industry\Project\ProjectSaleItemProvider;
use App\Tests\Unit\State\Provider\Industry\Project\GroupProjectAccessProfiles;
use App\Tests\Unit\State\Provider\Industry\Project\SabreBatchSales;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[CoversClass(DeleteSaleProcessor::class)]
#[Group('issue-164')]
#[AllowMockObjectsWithoutExpectations]
final class DeleteSaleProcessorTest extends TestCase
{
    use GroupProjectAccessProfiles;
    use SabreBatchSales;

    private Security&Stub $security;
    private ProjectSaleItemProvider $provider;
    private DeleteSaleProcessor $processor;
    private int $flushes = 0;

    private array $removedEntities = [];

    private array $publishedUpdates = [];

    protected function setUp(): void
    {
        $this->createSabreBatch();
        $this->sabreBatch->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $this->recordSabreSale();
        $this->createHecateBatchOfTheSabreBatchOwner();
        $this->security = $this->createStub(Security::class);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removedEntities[] = $entity;
        });
        $entityManager->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->publishedUpdates[] = $update;

            return 'published';
        });

        $projectRepository = $this->projectRepositoryOfTheSabreAndHecateBatches();
        $saleRepository = $this->saleRepositoryOfTheSabreSale();
        $accessChecker = new ProjectAccessChecker($this->sabreBatchMemberRepository());

        $this->provider = new ProjectSaleItemProvider(new AuthenticatedUser($this->security), $projectRepository, $saleRepository, $accessChecker);
        $this->processor = new DeleteSaleProcessor(
            new AuthenticatedUser($this->security),
            $projectRepository,
            $saleRepository,
            $accessChecker,
            $entityManager,
            new MercurePublisherService($hub, new NullLogger()));
    }

    public function testAdminDeletesTheSale(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_ADMIN));

        $this->deleteSabreSale();

        self::assertSame([true, 1], [$this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    public function testDeletionPublishesTheSaleDeletedEvent(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_ADMIN));
        $sabreSaleId = $this->sabreSale->getId()->toRfc4122();

        $this->deleteSabreSale();

        self::assertSame([['action' => 'sale_deleted', 'data' => ['saleId' => $sabreSaleId]]], $this->actionsAndDataOf($this->publishedUpdates));
    }

    public static function deletionAccessMatrix(): iterable
    {
        yield 'A1 owner' => [self::OWNER, self::GRANTED];
        yield 'A2 accepted admin' => [self::ACCEPTED_ADMIN, self::GRANTED];
        yield 'D2 A3 accepted member who did not sell it' => [self::ACCEPTED_MEMBER, self::OWN_SALES_ONLY];
        yield 'A4 pending member' => [self::PENDING_MEMBER, self::NO_ACCESS];
        yield 'A6 owner corporation pending member' => [self::OWNER_CORPORATION_PENDING_MEMBER, self::NO_ACCESS];
        yield 'A7 owner corporation removed former admin' => [self::OWNER_CORPORATION_REMOVED_FORMER_ADMIN, self::NO_ACCESS];
        yield 'A9 stranger' => [self::STRANGER, self::NO_ACCESS];
        yield 'A10 user without corporation' => [self::USER_WITHOUT_CORPORATION, self::NO_ACCESS];
    }

    #[DataProvider('deletionAccessMatrix')]
    public function testOnlyTheManagersAndTheSellerDeleteASale(string $profile, string $expectedOutcome): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile($profile));

        $outcome = $this->outcomeOf(fn () => $this->deleteSabreSale());

        $granted = $expectedOutcome === self::GRANTED;
        self::assertSame(
            [$expectedOutcome, $granted, $granted ? 1 : 0, $granted ? 1 : 0],
            [$outcome, $this->sabreSaleIsDeletedOnFlush(), $this->flushes, \count($this->publishedUpdates)],
        );
    }

    #[Group('issue-1212')]
    public function testMemberDeletesASaleHeKeptAsRecorder(): void
    {
        $member = $this->userWithProfile(self::ACCEPTED_MEMBER);
        (new \ReflectionProperty(IndustryProjectSale::class, 'recordedBy'))->setValue($this->sabreSale, $member);
        $this->security->method('getUser')->willReturn($member);

        $this->deleteSabreSale();

        self::assertSame([true, 1, 1], [$this->sabreSaleIsDeletedOnFlush(), $this->flushes, \count($this->publishedUpdates)]);
    }

    #[Group('issue-1212')]
    public function testMemberDeletesASaleSoldByOneOfHisCharacters(): void
    {
        $soldByTheMember = (new Character())->setEveCharacterId(2120000021)->setName('M-Main');
        $member = $this->userWithProfile(self::ACCEPTED_MEMBER);
        \assert($member instanceof Stub);
        $member->method('getCharacters')->willReturn(new ArrayCollection([$soldByTheMember]));
        $this->sabreSale->setSeller($soldByTheMember);
        $this->security->method('getUser')->willReturn($member);

        $this->deleteSabreSale();

        self::assertSame([true, 1], [$this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    #[Group('issue-1212')]
    public function testMemberCannotDeleteASaleRecordedByAnotherParticipantWhoseSellerIsNotTheMember(): void
    {
        $ownersCharacter = (new Character())->setEveCharacterId(2120000001)->setName('O-Main');
        $this->sabreSale->setSeller($ownersCharacter);
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));

        $outcome = $this->outcomeOf(fn () => $this->deleteSabreSale());

        self::assertSame([self::OWN_SALES_ONLY, false, 0, []], [$outcome, $this->sabreSaleIsDeletedOnFlush(), $this->flushes, $this->publishedUpdates]);
    }

    public function testDeletionOnACompletedProjectIsRefusedAndKeepsTheSale(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_ADMIN_OF_COMPLETED_PROJECT));

        $refusal = null;
        try {
            $this->deleteSabreSale();
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame([false, 0, []], [$this->sabreSaleIsDeletedOnFlush(), $this->flushes, $this->publishedUpdates]);
    }

    public function testDeletionThroughAnotherProjectOfTheOwnerIsNotFoundAndKeepsTheSale(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::OWNER));

        $status = $this->httpStatusOf(fn () => $this->deleteSabreSale($this->sabreSaleUri(projectId: $this->hecateBatch->getId())));

        self::assertSame([404, false, 0], [$status, $this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    #[DataProvider('profilesRefusedTheDeletion')]
    public function testProcessorRefusesTheDeletionOfAParticipantWhoDidNotSellItWithoutRelyingOnTheProvider(string $profile, string $expectedRefusal): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile($profile));

        $outcome = $this->outcomeOf(fn () => $this->processor->process(null, new Delete(), $this->sabreSaleUri()));

        self::assertSame([$expectedRefusal, false, 0, []], [$outcome, $this->sabreSaleIsDeletedOnFlush(), $this->flushes, $this->publishedUpdates]);
    }

    public static function profilesRefusedTheDeletion(): iterable
    {
        yield 'accepted member' => [self::ACCEPTED_MEMBER, self::OWN_SALES_ONLY];
        yield 'stranger' => [self::STRANGER, self::NO_ACCESS];
    }

    public function testProcessorRefusesADeletionWithoutUser(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $outcome = $this->outcomeOf(fn () => $this->processor->process(null, new Delete(), $this->sabreSaleUri()));

        self::assertSame([self::UNAUTHORIZED, false, 0], [$outcome, $this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    #[DataProvider('missingUriVariables')]
    public function testDeletionWithoutProjectOrSaleIdentifierIsNotFound(string $missingUriVariable): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::OWNER));
        $uriVariables = $this->sabreSaleUri();
        unset($uriVariables[$missingUriVariable]);

        $status = $this->httpStatusOf(fn () => $this->processor->process(null, new Delete(), $uriVariables));

        self::assertSame([404, false, 0], [$status, $this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    public static function missingUriVariables(): iterable
    {
        yield 'project id' => ['projectId'];
        yield 'sale id' => ['id'];
    }

    #[DataProvider('uriVariablesThatAreNotUuids')]
    public function testDeletionThroughAnIdentifierThatIsNotAUuidIsNotFoundAndKeepsTheSale(string $uriVariable): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::OWNER));

        $status = $this->httpStatusOf(fn () => $this->processor->process(null, new Delete(), [...$this->sabreSaleUri(), $uriVariable => 'abc']));

        self::assertSame([404, false, 0], [$status, $this->sabreSaleIsDeletedOnFlush(), $this->flushes]);
    }

    public static function uriVariablesThatAreNotUuids(): iterable
    {
        yield 'sale id' => ['id'];
        yield 'project id' => ['projectId'];
    }

    private function deleteSabreSale(?array $uriVariables = null): void
    {
        $operation = new Delete();
        $uriVariables ??= $this->sabreSaleUri();
        $sale = $this->provider->provide($operation, $uriVariables);

        $this->processor->process($sale, $operation, $uriVariables, ['previous_data' => $sale]);
    }

    private function sabreSaleIsDeletedOnFlush(): bool
    {
        return \in_array($this->sabreSale, $this->removedEntities, true) || !$this->sabreBatch->getSales()->contains($this->sabreSale);
    }
}
