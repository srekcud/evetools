<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry\Project;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\ProjectLifecycle;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\CharacterActiveProject;
use App\Service\Industry\Project\LineReservationService;
use App\Service\Industry\Project\ProjectLaunchPriceFreezer;
use App\ApiResource\Industry\Project\IndustryProjectResource;
use App\ApiResource\Input\Industry\Project\UpdateProjectInput;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectProductionSettings;
use App\Entity\ProjectSaleSettings;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectSellStructures;
use App\Service\Mercure\MercurePublisherService;
use App\State\Processor\Industry\Project\UpdateProjectProcessor;
use App\State\Mapper\Industry\Project\ProjectResourceMapper;
use App\Service\Industry\Project\ProjectAccessChecker;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Uid\Uuid;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;

#[CoversClass(UpdateProjectProcessor::class)]
#[AllowMockObjectsWithoutExpectations]
class UpdateProjectProcessorTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private UpdateProjectProcessor $processor;
    private HubInterface&MockObject $hub;
    private IndustryProjectService&MockObject $projectService;
    private ProjectLaunchPriceFreezer&MockObject $launchPrices;
    private CharacterActiveProject&MockObject $characterActiveProject;
    private IndustryProject $project;
    private User&Stub $owner;

    protected function setUp(): void
    {
        $this->owner = $this->createStub(User::class);

        $this->project = new IndustryProject($this->owner);
        $this->project->rename('Orca batch');
        $this->project->declareContainers(['GI Orca hangar']);
        $this->project->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.0, 3.6));
        $this->assignId($this->project);

        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->hub = $this->createMock(HubInterface::class);
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->launchPrices = $this->createMock(ProjectLaunchPriceFreezer::class);
        $this->characterActiveProject = $this->createMock(CharacterActiveProject::class);

        $this->processor = $this->processorActingAs($this->owner, null);
    }

    #[Group('issue-2183')]
    public function testTheMaximumJobDurationIsChangedOnlyWhenSentAndNullClearsIt(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withMaxJobDurationDays(7.0));
        $rename = new UpdateProjectInput();
        $rename->name = 'Rorqual batch';
        $change = new UpdateProjectInput();
        $change->setMaxJobDurationDays(3.0);
        $clear = new UpdateProjectInput();
        $clear->setMaxJobDurationDays(null);
        $days = [];

        foreach ([$rename, $change, $clear] as $input) {
            $this->update($input);
            $days[] = $this->project->getMaxJobDurationDays();
        }

        self::assertSame([7.0, 3.0, null], $days);
    }

    #[Group('issue-2245')]
    public function testTheRawMaterialSafetyMarginIsChangedOnlyWhenSentAndAppliedToTheRawMaterials(): void
    {
        $this->project->addBomLine((new IndustryProjectBomLine())->setTypeId(34)->setTypeName('Tritanium')->setIsJob(false)->setRequiredQuantity(1_250));
        $rename = new UpdateProjectInput();
        $rename->name = 'Rorqual batch';
        $change = new UpdateProjectInput();
        $change->setRawMaterialSafetyMarginPercent(10);
        $clear = new UpdateProjectInput();
        $clear->setRawMaterialSafetyMarginPercent(null);
        $states = [];

        foreach ([$rename, $change, $clear] as $input) {
            $this->update($input);
            $states[] = [$this->project->getRawMaterialSafetyMargin()?->percent, $this->project->getBomItems()->first()->getRequiredQuantity()];
        }

        self::assertSame([[null, 1_250], [10, 1_375], [null, 1_250]], $states);
    }

    #[Group('issue-2245')]
    public function testTheRawMaterialSafetyMarginOfACompletedProjectCannotBeChanged(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->setRawMaterialSafetyMarginPercent(10);

        $this->expectException(BadRequestHttpException::class);

        $this->update($input);
    }

    #[Group('issue-50')]
    public function testOwnerChangesTheSellStructureToOneOfTheirMarketStructures(): void
    {
        $this->owner->method('getMarketStructures')->willReturn([['id' => 1042000000001, 'name' => 'Keepstar A']]);
        $input = new UpdateProjectInput();
        $input->sellStructureId = 1042000000001;

        $resource = $this->update($input);

        self::assertSame([1042000000001, 'Keepstar A'], [$this->project->getSellStructureId(), $this->project->getSellStructureName()]);
        self::assertSame([1042000000001, 'Keepstar A'], [$resource->sellStructureId, $resource->sellStructureName]);
    }

    #[Group('issue-50')]
    public function testSellStructureAbsentFromThePatchLeavesTheSellStructureUnchanged(): void
    {
        $this->project->changeSaleSettings($this->project->getSaleSettings()->sellingAt(60003760, 'Jita 4-4'));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';

        $resource = $this->update($input);

        self::assertSame([60003760, 'Jita 4-4'], [$resource->sellStructureId, $resource->sellStructureName]);
    }

    #[Group('issue-50')]
    public function testAdminChoosesAmongTheirOwnMarketStructuresNotThoseOfTheOwner(): void
    {
        $this->owner->method('getMarketStructures')->willReturn([['id' => 1042000000001, 'name' => 'Keepstar A']]);
        $admin = (new User())->addMarketStructure(1042000000002, 'Fortizar B');
        $this->processor = $this->processorActingAs($admin, $this->membershipOf($admin, ParticipantRole::Admin));
        $ownerStructure = new UpdateProjectInput();
        $ownerStructure->sellStructureId = 1042000000001;
        $ownStructure = new UpdateProjectInput();
        $ownStructure->sellStructureId = 1042000000002;

        try {
            $this->update($ownerStructure);
            self::fail('A structure the admin does not have must be refused');
        } catch (BadRequestHttpException) {
            self::assertNull($this->project->getSellStructureId());
        }

        $resource = $this->update($ownStructure);

        self::assertSame([1042000000002, 'Fortizar B'], [$resource->sellStructureId, $resource->sellStructureName]);
    }

    #[Group('issue-50')]
    public function testSellStructureOutsideTheMarketStructuresOfTheActorIsABadRequestAndNothingIsSaved(): void
    {
        $this->project->changeSaleSettings($this->project->getSaleSettings()->sellingAt(60003760, 'Jita 4-4'));
        $this->entityManager->expects($this->never())->method('flush');
        $input = new UpdateProjectInput();
        $input->sellStructureId = 999;

        $this->expectException(BadRequestHttpException::class);

        try {
            $this->update($input);
        } finally {
            self::assertSame(60003760, $this->project->getSellStructureId());
        }
    }

    #[Group('issue-50')]
    public function testOwnerCannotChangeTheSellStructureOfACompletedProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->project->changeSaleSettings($this->project->getSaleSettings()->sellingAt(60003760, 'Jita 4-4'));
        $this->owner->method('getMarketStructures')->willReturn([['id' => 1042000000001, 'name' => 'Keepstar A']]);
        $this->entityManager->expects($this->never())->method('flush');
        $input = new UpdateProjectInput();
        $input->sellStructureId = 1042000000001;

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Cannot change the sell structure of a completed project');

        try {
            $this->update($input);
        } finally {
            self::assertSame(60003760, $this->project->getSellStructureId());
        }
    }

    public function testOwnerCannotChangeTheSalesTaxOfACompletedProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 2.0;

        $this->assertUpdateIsRefused($input);

        self::assertSame(3.6, $this->project->getSalesTaxPercent());
    }

    public function testOwnerCannotChangeTheBrokerFeeOfACompletedProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 1.5;

        $this->assertUpdateIsRefused($input);

        self::assertSame(3.0, $this->project->getBrokerFeePercent());
    }

    public function testOwnerCanRenameACompletedProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';

        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame('Rorqual batch', $resource->name);
        self::assertSame('Rorqual batch', $this->project->getName());
        self::assertSame('completed', $resource->status);
        self::assertSame(3.0, $resource->brokerFeePercent);
        self::assertSame(3.6, $resource->salesTaxPercent);
    }

    public function testOwnerCanChangeTheSalesTaxOfASellingProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 2.0;

        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame(2.0, $resource->salesTaxPercent);
        self::assertSame(2.0, $this->project->getSalesTaxPercent());
        self::assertSame('selling', $resource->status);
    }

    public function testOwnerCanChangeTheSalesTaxOfASellingProjectInTheSameUpdateThatCompletesIt(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->status = 'completed';
        $input->salesTaxPercent = 2.0;

        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame(2.0, $resource->salesTaxPercent);
        self::assertSame(2.0, $this->project->getSalesTaxPercent());
        self::assertSame('completed', $resource->status);
        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
        self::assertNotNull($this->project->getCompletedAt());
    }

    #[Group('issue-347')]
    public function testSalesTaxAboveTheMaximumIsSavedWhenTheRecordedBrokerFeeIsUnknown(): void
    {
        $this->project->changeSaleSettings($this->project->getSaleSettings()->withFees(null, $this->project->getSalesTaxPercent()));
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 99.0;

        $resource = $this->update($input);

        self::assertSame([null, 99.0], [$this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
        self::assertSame([null, 99.0], [$resource->brokerFeePercent, $resource->salesTaxPercent]);
    }

    #[Group('issue-257')]
    public function testSalesTaxBringingTheFeesToExactlyOneHundredWithTheRecordedBrokerFeeIsSaved(): void
    {
        $this->project->changeSaleSettings($this->project->getSaleSettings()->withFees(3.6, $this->project->getSalesTaxPercent()));
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 96.4;

        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame([3.6, 96.4], [$this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
        self::assertSame(96.4, $resource->salesTaxPercent);
    }

    #[Group('issue-257')]
    public function testSalesTaxBringingTheFeesOverOneHundredWithTheRecordedBrokerFeeIsRejectedOnTheSalesTaxAndChangesNothing(): void
    {
        $this->project->changeSaleSettings($this->project->getSaleSettings()->withFees(3.6, $this->project->getSalesTaxPercent()));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $input->salesTaxPercent = 96.5;

        $this->assertFeesAreRejectedOnTheSalesTax($input);

        self::assertSame(['Orca batch', 3.6, 3.6], [$this->project->getName(), $this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
    }

    #[Group('issue-257')]
    public function testBrokerFeeBringingTheFeesOverOneHundredWithTheRecordedSalesTaxIsRejectedOnTheSalesTaxAndChangesNothing(): void
    {
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 99.0;

        $this->assertFeesAreRejectedOnTheSalesTax($input);

        self::assertSame([3.0, 3.6], [$this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
    }

    #[Group('issue-257')]
    public function testBrokerFeeBringingTheFeesToExactlyOneHundredWithTheRecordedSalesTaxIsSaved(): void
    {
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 96.4;

        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame([96.4, 3.6], [$this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
        self::assertSame(96.4, $resource->brokerFeePercent);
    }

    #[Group('issue-1934')]
    public function testPatchingTheFeesFromTenAndEightyToEightyAndTenOnAProjectAlreadyAtTenAndEightyIsAccepted(): void
    {
        $this->project->changeSaleSettings(ProjectSaleSettings::unset()->withFees(10.0, 80.0));
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 80.0;
        $input->salesTaxPercent = 10.0;

        $resource = $this->update($input);

        self::assertSame([80.0, 10.0], [$this->project->getSaleSettings()->getBrokerFeePercent(), $this->project->getSaleSettings()->getSalesTaxPercent()]);
        self::assertSame([80.0, 10.0], [$this->project->getBrokerFeePercent(), $this->project->getSalesTaxPercent()]);
        self::assertSame([80.0, 10.0], [$resource->brokerFeePercent, $resource->salesTaxPercent]);
    }

    #[Group('issue-168')]
    public function testMemberWhoIsNotAnAdminCannotUpdateTheProjectAndNothingIsChanged(): void
    {
        $member = $this->createStub(User::class);
        $this->processor = $this->processorActingAs($member, $this->membershipOf($member, ParticipantRole::Member));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $input->salesTaxPercent = 2.0;
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (AccessDeniedHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(AccessDeniedHttpException::class, $refusal);
        self::assertSame('Only project owner or admin can perform this action', $refusal->getMessage());
        self::assertSame('Orca batch', $this->project->getName());
        self::assertSame(3.6, $this->project->getSalesTaxPercent());
        self::assertNull($this->project->getUpdatedAt());
    }

    #[Group('issue-168')]
    public function testUserWithoutMembershipCannotUpdateTheProject(): void
    {
        $this->processor = $this->processorActingAs($this->createStub(User::class), null);
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(AccessDeniedHttpException::class);

        $this->update($input);
    }

    #[Group('issue-168')]
    public function testAdminCanUpdateTheProjectAndSeesHisOwnMembershipInTheResource(): void
    {
        $admin = $this->createStub(User::class);
        $this->processor = $this->processorActingAs($admin, $this->membershipOf($admin, ParticipantRole::Admin));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame('Rorqual batch', $this->project->getName());
        self::assertSame('admin', $resource->myRole);
        self::assertSame('accepted', $resource->myStatus);
    }

    #[Group('issue-168')]
    public function testUpdateStampsTheUpdateDateOfTheProject(): void
    {
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 2.0;
        $before = new \DateTimeImmutable();

        $this->update($input);

        self::assertNotNull($this->project->getUpdatedAt());
        self::assertGreaterThanOrEqual($before, $this->project->getUpdatedAt());
    }

    #[Group('issue-168')]
    public function testNameOfTheUpdateIsTrimmedAndABlankNameClearsIt(): void
    {
        $input = new UpdateProjectInput();
        $input->name = '  Rorqual batch  ';
        $this->update($input);
        self::assertSame('Rorqual batch', $this->project->getName());

        $blank = new UpdateProjectInput();
        $blank->name = '   ';
        $this->update($blank);
        self::assertNull($this->project->getName());
    }

    #[Group('issue-168')]
    public function testUpdateWithoutContainerNamesKeepsTheContainerNamesOfTheProject(): void
    {
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';

        $this->update($input);

        self::assertSame(['GI Orca hangar'], $this->project->getContainerNames());
    }

    #[Group('issue-168')]
    #[Group('issue-894')]
    public function testUpdateWithContainerNamesReplacesThemAndAnEmptyListClearsThem(): void
    {
        $input = new UpdateProjectInput();
        $input->containerNames = ['GI Rorqual hangar', 'GI Rorqual products'];
        $this->update($input);
        self::assertSame(['GI Rorqual hangar', 'GI Rorqual products'], $this->project->getContainerNames());

        $empty = new UpdateProjectInput();
        $empty->containerNames = [];
        $this->update($empty);
        self::assertSame([], $this->project->getContainerNames());
    }

    #[Group('issue-800')]
    #[Group('issue-894')]
    public function testContainerNamesAreTrimmedOnUpdateAndBlankOnesAreDropped(): void
    {
        $input = new UpdateProjectInput();
        $input->containerNames = ['  GI Rorqual hangar ', '   ', ''];

        $this->update($input);

        self::assertSame(['GI Rorqual hangar'], $this->project->getContainerNames());
    }

    #[Group('issue-894')]
    public function testContainerNamesDifferingOnlyByCaseAreMergedOnUpdate(): void
    {
        $input = new UpdateProjectInput();
        $input->containerNames = ['GI Mats', 'gi mats', 'GI Products'];

        $this->update($input);

        self::assertSame(['GI Mats', 'GI Products'], $this->project->getContainerNames());
    }

    #[Group('issue-321')]
    public function testChangingTheBrokerFeePublishesFeesUpdatedWithTheNewAndThePreviousFees(): void
    {
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 2.5;
        $payloads = $this->capturePublishedPayloads();

        $this->update($input);

        self::assertCount(1, $payloads);
        self::assertSame('fees_updated', $payloads[0]['action']);
        self::assertSame($this->project->getId()->toRfc4122(), $payloads[0]['projectId']);
        self::assertSame(
            ['brokerFeePercent' => 2.5, 'salesTaxPercent' => 3.6, 'previousBrokerFeePercent' => 3.0, 'previousSalesTaxPercent' => 3.6],
            $payloads[0]['data'],
        );
    }

    #[Group('issue-321')]
    public function testChangingTheSalesTaxPublishesFeesUpdatedWithTheNewAndThePreviousFees(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->salesTaxPercent = 2.0;
        $payloads = $this->capturePublishedPayloads();

        $this->update($input);

        self::assertCount(1, $payloads);
        self::assertSame('fees_updated', $payloads[0]['action']);
        self::assertSame(
            ['brokerFeePercent' => 3.0, 'salesTaxPercent' => 2.0, 'previousBrokerFeePercent' => 3.0, 'previousSalesTaxPercent' => 3.6],
            $payloads[0]['data'],
        );
    }

    #[Group('issue-321')]
    public function testPatchingTheFeesWithTheirCurrentValuesPublishesNothing(): void
    {
        $input = new UpdateProjectInput();
        $input->brokerFeePercent = 3.0;
        $input->salesTaxPercent = 3.6;
        $this->hub->expects($this->never())->method('publish');

        $this->update($input);
    }

    #[Group('issue-168')]
    public function testStatusChangeIsPublishedWithTheOldAndTheNewStatus(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Published));
        $input = new UpdateProjectInput();
        $input->status = 'in_progress';
        $payloads = $this->capturePublishedPayloads();

        $this->update($input);

        self::assertCount(1, $payloads);
        self::assertSame('status_changed', $payloads[0]['action']);
        self::assertSame($this->project->getId()->toRfc4122(), $payloads[0]['projectId']);
        self::assertSame(['oldStatus' => 'published', 'newStatus' => 'in_progress'], $payloads[0]['data']);
    }

    #[Group('issue-1006')]
    public function testPublishedProjectStartingFreezesTheLaunchPrices(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Published));
        $input = new UpdateProjectInput();
        $input->status = 'in_progress';
        $this->launchPrices->expects($this->once())->method('freeze')->with($this->project);

        $this->update($input);
    }

    #[Group('issue-1006')]
    public function testDraftProjectStartingDirectlyFreezesTheLaunchPrices(): void
    {
        $input = new UpdateProjectInput();
        $input->status = 'in_progress';
        $this->launchPrices->expects($this->once())->method('freeze')->with($this->project);

        $this->update($input);
    }

    #[Group('issue-1006')]
    public function testMovingToSellingDoesNotFreezeTheLaunchPricesAgain(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->launchPrices->expects($this->never())->method('freeze');

        $this->update($input);
    }

    #[Group('issue-1006')]
    public function testPublishingAProjectDoesNotFreezeTheLaunchPrices(): void
    {
        $input = new UpdateProjectInput();
        $input->status = 'published';
        $this->launchPrices->expects($this->never())->method('freeze');

        $this->update($input);
    }

    #[Group('issue-168')]
    public function testUpdateThatDoesNotChangeTheStatusPublishesNothing(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $this->hub->expects($this->never())->method('publish');

        $this->update($input);
    }

    #[Group('issue-168')]
    public function testStatusCannotSkipAStepAndNothingIsChangedNorPublished(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Published));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "published" to "selling"', $refusal->getMessage());
        self::assertSame(ProjectStatus::Published, $this->project->getStatus());
    }

    #[Group('issue-362')]
    public function testDraftProjectCanBePublishedAndTheChangeIsPublishedWithTheOldAndTheNewStatus(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->status = 'published';
        $payloads = $this->capturePublishedPayloads();

        $resource = $this->update($input);

        self::assertSame('published', $resource->status);
        self::assertSame(ProjectStatus::Published, $this->project->getStatus());
        self::assertCount(1, $payloads);
        self::assertSame(['oldStatus' => 'draft', 'newStatus' => 'published'], $payloads[0]['data']);
    }

    #[Group('issue-362')]
    public function testDraftProjectCanStartDirectlyInProgress(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->status = 'in_progress';

        $resource = $this->update($input);

        self::assertSame('in_progress', $resource->status);
        self::assertSame(ProjectStatus::InProgress, $this->project->getStatus());
        self::assertNull($this->project->getCompletedAt());
    }

    #[Group('issue-362')]
    public function testDraftProjectCannotJumpToSellingAndNothingIsChangedNorPublished(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "draft" to "selling"', $refusal->getMessage());
        self::assertSame(ProjectStatus::Draft, $this->project->getStatus());
    }

    #[Group('issue-1249')]
    public function testCompletingAProjectClearsTheCharactersDedicatedToIt(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->status = 'completed';
        $this->characterActiveProject->expects($this->once())->method('clearForProject')->with($this->project);

        $this->update($input);
    }

    #[Group('issue-1249')]
    public function testAnotherStatusChangeKeepsTheCharactersDedicatedToTheProject(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->characterActiveProject->expects($this->never())->method('clearForProject');

        $this->update($input);
    }

    #[Group('issue-1249')]
    public function testAnUpdateWithoutStatusKeepsTheCharactersDedicatedToTheProject(): void
    {
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';
        $this->characterActiveProject->expects($this->never())->method('clearForProject');

        $this->update($input);
    }

    #[Group('issue-362')]
    public function testSellingProjectCompletesWithTheCompletionDateAndCompletedProjectCannotBeReopened(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $completion = new UpdateProjectInput();
        $completion->status = 'completed';

        $this->update($completion);

        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
        self::assertNotNull($this->project->getCompletedAt());

        $reopening = new UpdateProjectInput();
        $reopening->status = 'in_progress';
        $refusal = null;
        try {
            $this->update($reopening);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "completed" to "in_progress"', $refusal->getMessage());
    }

    #[Group('issue-1210')]
    public function testPersonalUseProjectInProgressCompletesWithTheCompletionDate(): void
    {
        $this->project->changeUsage($this->project->getUsage()->forPersonalUse());
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'completed';
        $payloads = $this->capturePublishedPayloads();

        $resource = $this->update($input);

        self::assertSame('completed', $resource->status);
        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
        self::assertNotNull($this->project->getCompletedAt());
        self::assertSame(['oldStatus' => 'in_progress', 'newStatus' => 'completed'], $payloads[0]['data']);
    }

    #[Group('issue-1210')]
    public function testPersonalUseProjectInProgressCannotMoveToSellingAndNothingIsChangedNorPublished(): void
    {
        $this->project->changeUsage($this->project->getUsage()->forPersonalUse());
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "selling"', $refusal->getMessage());
        self::assertSame(ProjectStatus::InProgress, $this->project->getStatus());
    }

    #[Group('issue-1210')]
    public function testPersonalUseProjectAlreadySellingStillCompletes(): void
    {
        $this->project->changeUsage($this->project->getUsage()->forPersonalUse());
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->status = 'completed';

        $this->update($input);

        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
        self::assertNotNull($this->project->getCompletedAt());
    }

    #[Group('issue-1210')]
    public function testProjectWithoutPersonalUseCannotCompleteDirectlyFromInProgress(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'completed';

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "in_progress" to "completed"', $refusal->getMessage());
        self::assertSame(ProjectStatus::InProgress, $this->project->getStatus());
    }

    #[Group('issue-1934')]
    public function testAnUnknownStatusIsABadRequestWithTheCurrentStatusAndNothingIsChangedNorPublished(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->status = 'foo';
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "draft" to "foo"', $refusal->getMessage());
        self::assertSame(ProjectStatus::Draft, $this->project->getStatus());
    }

    #[Group('issue-1934')]
    public function testPersonalUseCompletionFromInProgressStampsTheMomentOfTheUpdate(): void
    {
        $this->project->changeUsage($this->project->getUsage()->forPersonalUse());
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->status = 'completed';
        $before = time();

        $this->update($input);

        self::assertEqualsWithDelta($before, $this->project->getCompletedAt()?->getTimestamp(), 60);
    }

    #[Group('issue-1934')]
    public function testARefusedStatusKeepsTheCompletionDateOfACompletedProject(): void
    {
        $completedAt = new \DateTimeImmutable('2026-11-21T14:00:00+00:00');
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed, $completedAt));
        $input = new UpdateProjectInput();
        $input->status = 'selling';
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame('Cannot transition from "completed" to "selling"', $refusal->getMessage());
        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
        self::assertSame($completedAt, $this->project->getCompletedAt());
    }

    #[Group('issue-1934')]
    public function testARefusedStatusOfASellingProjectLeavesNoCompletionDate(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $input = new UpdateProjectInput();
        $input->status = 'in_progress';

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame(ProjectStatus::Selling, $this->project->getStatus());
        self::assertNull($this->project->getCompletedAt());
    }

    public static function everyProjectStatus(): iterable
    {
        foreach (ProjectStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[Group('issue-362')]
    #[DataProvider('everyProjectStatus')]
    public function testPrivateFlagIsModifiableInEveryStatusAndNothingElseChanges(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status))->makePrivate();
        $input = new UpdateProjectInput();
        $input->private = false;
        $payloads = $this->capturePublishedPayloads();

        $resource = $this->update($input);

        self::assertFalse($resource->private);
        self::assertFalse($this->project->isPrivate());
        self::assertSame($status, $this->project->getStatus());
        self::assertSame('Orca batch', $this->project->getName());
        self::assertCount(0, $payloads);
    }

    #[Group('issue-362')]
    public function testPrivateFlagCanBeSetBackToTrueAndAnUpdateWithoutItKeepsIt(): void
    {
        $this->project->share();
        $setBack = new UpdateProjectInput();
        $setBack->private = true;

        $this->update($setBack);

        self::assertTrue($this->project->isPrivate());

        $this->project->share();
        $rename = new UpdateProjectInput();
        $rename->name = 'Orca batch two';

        $this->update($rename);

        self::assertFalse($this->project->isPrivate());
    }

    #[Group('issue-362')]
    public function testNotesAreUpdatedAndExposedInTheResource(): void
    {
        $input = new UpdateProjectInput();
        $input->notes = 'Hangar 3, bring the fuel blocks';

        $resource = $this->update($input);

        self::assertSame('Hangar 3, bring the fuel blocks', $this->project->getNotes());
        self::assertSame('Hangar 3, bring the fuel blocks', $resource->notes);
    }

    private function assertFeesAreRejectedOnTheSalesTax(UpdateProjectInput $input): void
    {
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (ValidationException $exception) {
            $refusal = $exception;
        }

        self::assertInstanceOf(ValidationException::class, $refusal);
        self::assertSame(422, $refusal->getStatusCode());
        self::assertCount(1, $refusal->getConstraintViolationList());
        self::assertSame('salesTaxPercent', $refusal->getConstraintViolationList()->get(0)->getPropertyPath());
    }

    #[Group('issue-445')]
    public function testOwnerChangesTheBlacklistOfADraftProjectAndTheBomIsRebuiltWithTheNewBlacklist(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->blacklistCategoryKeys = ['fuel_blocks'];
        $input->blacklistGroupIds = [999];
        $input->blacklistTypeIds = [34];

        $seenByTheRebuild = null;
        $this->projectService->expects($this->once())->method('buildBom')
            ->with($this->project, $this->owner)
            ->willReturnCallback(function () use (&$seenByTheRebuild): void {
                $seenByTheRebuild = [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()];
            });
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame([[999, 1136], [34]], $seenByTheRebuild);
        self::assertSame([999, 1136], $resource->blacklistGroupIds);
        self::assertSame([34], $resource->blacklistTypeIds);
    }

    #[Group('issue-445')]
    public function testAdminChangesTheBlacklistOfADraftProjectAndTheBomIsRebuiltForTheOwner(): void
    {
        $admin = $this->createStub(User::class);
        $this->processor = $this->processorActingAs($admin, $this->membershipOf($admin, ParticipantRole::Admin));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [35];

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner);

        $this->update($input);

        self::assertSame([35], $this->project->getBlacklistTypeIds());
    }

    #[DataProvider('statusesAfterTheDraft')]
    #[Group('issue-445')]
    public function testTheBlacklistOfAProjectThatIsNotADraftIsRefusedAndNothingIsChanged(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistGroupIds = [999];
        $input->blacklistTypeIds = [35];
        $input->blacklistCategoryKeys = ['fuel_blocks'];

        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The blacklist of a project can only be changed while it is a draft', $refusal?->getMessage());
        self::assertSame([[334], [34]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    public static function statusesAfterTheDraft(): iterable
    {
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
        yield 'selling' => [ProjectStatus::Selling];
        yield 'completed' => [ProjectStatus::Completed];
    }

    #[Group('issue-445')]
    public function testEmptyListsClearTheBlacklistAndTheBomIsRebuilt(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistGroupIds = [];
        $input->blacklistTypeIds = [];
        $input->blacklistCategoryKeys = [];

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner);

        $this->update($input);

        self::assertSame([[], []], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    #[Group('issue-445')]
    public function testSendingOnlyTheTypesKeepsTheGroupsAndSendingOnlyTheCategoriesReplacesTheGroups(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334, 999]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));

        $onlyTypes = new UpdateProjectInput();
        $onlyTypes->blacklistTypeIds = [35];
        $this->update($onlyTypes);
        $afterTheTypes = [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()];

        $onlyCategories = new UpdateProjectInput();
        $onlyCategories->blacklistCategoryKeys = ['fuel_blocks'];
        $this->update($onlyCategories);
        $afterTheCategories = [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()];

        self::assertSame([[[334, 999], [35]], [[1136], [35]]], [$afterTheTypes, $afterTheCategories]);
    }

    #[Group('issue-445')]
    public function testNoBlacklistFieldKeepsTheBlacklistAndDoesNotRebuildTheBom(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->name = 'Rorqual batch';

        $this->projectService->expects($this->never())->method('buildBom');

        $this->update($input);

        self::assertSame([[334], [34]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    #[Group('issue-1540')]
    public function testBlacklistTypesSentInAnotherOrderWithDuplicatesDoNotRebuildTheBomNorWriteAnything(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([20, 10]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [10, 20, 10];

        $this->projectService->expects($this->never())->method('buildBom');

        $resource = $this->update($input);

        self::assertSame([20, 10], $this->project->getBlacklistTypeIds());
        self::assertSame([20, 10], $resource->blacklistTypeIds);
    }

    #[Group('issue-1540')]
    public function testBlacklistTypesMissingOneTypeOfTheProjectAreWrittenAndRebuildTheBomOnce(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([20]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [10, 20];

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, false);

        $this->update($input);

        self::assertSame([10, 20], $this->project->getBlacklistTypeIds());
    }

    #[Group('issue-1540')]
    public function testBlacklistGroupsResolvingToThoseOfTheProjectInAnotherOrderDoNotRebuildTheBom(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([1136, 999]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistGroupIds = [999];
        $input->blacklistCategoryKeys = ['fuel_blocks'];

        $this->projectService->expects($this->never())->method('buildBom');

        $this->update($input);

        self::assertSame([[1136, 999], [34]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    #[Group('issue-1540')]
    public function testBlacklistTypesIdenticalToThoseOfACompletedProjectAreStillRefusedWithABadRequest(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [34];

        $this->projectService->expects($this->never())->method('buildBom');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The blacklist of a completed project cannot be changed', $refusal?->getMessage());
    }

    #[Group('issue-445')]
    public function testABomThatCannotBeRebuiltIsRefusedAsABadRequestWithItsMessage(): void
    {
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [35];

        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.'));
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.', $refusal?->getMessage());
    }

    #[Group('issue-806')]
    public function testOwnerExcludesTheInventionOfADraftProjectAndTheBomIsRebuiltWithTheExclusion(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->excludesInvention = true;

        $seenByTheRebuild = null;
        $this->projectService->expects($this->once())->method('buildBom')
            ->with($this->project, $this->owner)
            ->willReturnCallback(function () use (&$seenByTheRebuild): void {
                $seenByTheRebuild = $this->project->isExcludesInvention();
            });
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertTrue($seenByTheRebuild);
        self::assertTrue($this->project->isExcludesInvention());
        self::assertTrue($resource->excludesInvention);
    }

    #[Group('issue-806')]
    public function testExcludingTheInventionWithTheCurrentValueOrWithoutValueDoesNotRebuildTheBom(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withExcludesInvention(true));
        $same = new UpdateProjectInput();
        $same->excludesInvention = true;
        $absent = new UpdateProjectInput();
        $absent->name = 'Rorqual batch';

        $this->projectService->expects($this->never())->method('buildBom');

        $this->update($same);
        $resource = $this->update($absent);

        self::assertTrue($resource->excludesInvention);
    }

    #[DataProvider('statusesAfterTheDraft')]
    #[Group('issue-806')]
    public function testTheInventionExclusionOfAProjectThatIsNotADraftIsRefusedAndNothingIsChanged(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));
        $input = new UpdateProjectInput();
        $input->excludesInvention = true;

        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertFalse($this->project->isExcludesInvention());
    }

    #[Group('issue-806')]
    public function testABomThatCannotBeRebuiltWithTheInventionExclusionIsABadRequestAndTheFormerValueIsRestored(): void
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withExcludesInvention(true));
        $input = new UpdateProjectInput();
        $input->excludesInvention = false;

        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.'));
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The production plan has 301 BOM lines, above the limit of 300 BOM lines per project.', $refusal?->getMessage());
        self::assertTrue($this->project->isExcludesInvention());
    }

    #[DataProvider('statusesWhereTheTypesCanBeSwitched')]
    #[Group('issue-2186')]
    public function testSwitchingTheFixedRunsAfterTheDraftRebuildsTheBomRefusingToDropWorkedLines(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));
        $input = new UpdateProjectInput();
        $input->fixedRuns = true;

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, true);

        $resource = $this->update($input);

        self::assertTrue($resource->fixedRuns);
        self::assertTrue($this->project->isFixedRuns());
    }

    #[Group('issue-2186')]
    public function testABomThatCannotBeRebuiltWithTheFixedRunsIsABadRequestAndTheFormerValueIsRestored(): void
    {
        $input = new UpdateProjectInput();
        $input->fixedRuns = true;
        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('Too many BOM lines.'));
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('Too many BOM lines.', $refusal?->getMessage());
        self::assertFalse($this->project->isFixedRuns());
    }

    #[Group('issue-2186')]
    public function testTheFixedRunsOfACompletedProjectAreRefused(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->fixedRuns = true;
        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->never())->method('flush');

        $this->expectException(BadRequestHttpException::class);
        $this->update($input);
    }

    #[DataProvider('statusesWhereTheTypesCanBeSwitched')]
    #[Group('issue-343')]
    public function testTheBlacklistTypesOfAProjectThatIsNotADraftNorCompletedAreSavedAndTheBomIsRebuiltRefusingToDropWorkedLines(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [34, 1001];

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, true);
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertSame([[334], [34, 1001]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
        self::assertSame([34, 1001], $resource->blacklistTypeIds);
    }

    public static function statusesWhereTheTypesCanBeSwitched(): iterable
    {
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
        yield 'selling' => [ProjectStatus::Selling];
    }

    #[Group('issue-343')]
    public function testTheBlacklistTypesOfADraftProjectRebuildTheBomWithoutRefusingWorkedLines(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [1001];

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, false);

        $this->update($input);

        self::assertSame([1001], $this->project->getBlacklistTypeIds());
    }

    #[Group('issue-343')]
    public function testTheBlacklistTypesOfACompletedProjectAreRefusedAndNothingIsChanged(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [34, 1001];

        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The blacklist of a completed project cannot be changed', $refusal?->getMessage());
        self::assertSame([[334], [34]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    #[Group('issue-343')]
    public function testARebuildRefusedForAWorkedLineOfAProjectInProgressIsABadRequestWithTheMessageOfTheServiceAndRestoresTheBlacklist(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistGroupIds([334]));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withBlacklistTypeIds([34]));
        $input = new UpdateProjectInput();
        $input->blacklistTypeIds = [34, 1001];

        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The line "Hull Plating" carries a linked job, a purchase or a contribution and cannot be removed from the plan.'));
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The line "Hull Plating" carries a linked job, a purchase or a contribution and cannot be removed from the plan.', $refusal?->getMessage());
        self::assertSame([[334], [34]], [$this->project->getBlacklistGroupIds(), $this->project->getBlacklistTypeIds()]);
    }

    #[DataProvider('statusesWhereThePolicyCanBeSwitched')]
    #[Group('issue-341')]
    public function testAcceptingTheOutsideOfTheFavoriteSystemIsSavedAndTheBomIsRebuiltRefusingToDropWorkedLinesOutsideTheDraft(ProjectStatus $status, bool $refusesToDropWorkedLines): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));
        $input = new UpdateProjectInput();
        $input->acceptsOutsideFavoriteSystem = true;

        $this->projectService->expects($this->once())->method('buildBom')->with($this->project, $this->owner, $refusesToDropWorkedLines);
        $this->entityManager->expects($this->once())->method('flush');

        $resource = $this->update($input);

        self::assertTrue($this->project->isAcceptsOutsideFavoriteSystem());
        self::assertTrue($resource->acceptsOutsideFavoriteSystem);
    }

    public static function statusesWhereThePolicyCanBeSwitched(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft, false];
        yield 'published' => [ProjectStatus::Published, true];
        yield 'in progress' => [ProjectStatus::InProgress, true];
        yield 'selling' => [ProjectStatus::Selling, true];
    }

    #[Group('issue-341')]
    public function testGoingBackToTheFavoriteSystemAndChangingTheMinimumSavingAreSavedAndRebuildTheBom(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withAcceptsOutsideFavoriteSystem(true));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withMinimumOutsideSaving(500_000.0));
        $back = new UpdateProjectInput();
        $back->acceptsOutsideFavoriteSystem = false;
        $threshold = new UpdateProjectInput();
        $threshold->minimumOutsideSaving = 250_000.0;

        $this->projectService->expects($this->exactly(2))->method('buildBom');

        $this->update($back);
        $resource = $this->update($threshold);

        self::assertFalse($this->project->isAcceptsOutsideFavoriteSystem());
        self::assertSame(250_000.0, $this->project->getMinimumOutsideSaving());
        self::assertSame(250_000.0, $resource->minimumOutsideSaving);
    }

    #[Group('issue-341')]
    public function testValuesEqualToTheCurrentPolicyDoNotRebuildTheBomAndAnUpdateWithoutThePolicyKeepsIt(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withAcceptsOutsideFavoriteSystem(true));
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withMinimumOutsideSaving(500_000.0));
        $same = new UpdateProjectInput();
        $same->acceptsOutsideFavoriteSystem = true;
        $same->minimumOutsideSaving = 500_000.0;
        $unrelated = new UpdateProjectInput();
        $unrelated->name = 'Ishtar batch';

        $this->projectService->expects($this->never())->method('buildBom');

        $this->update($same);
        $this->update($unrelated);

        self::assertSame([true, 500_000.0], [$this->project->isAcceptsOutsideFavoriteSystem(), $this->project->getMinimumOutsideSaving()]);
    }

    #[Group('issue-341')]
    public function testThePolicyOfACompletedProjectIsRefusedAndNothingIsChanged(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $input = new UpdateProjectInput();
        $input->acceptsOutsideFavoriteSystem = true;
        $input->minimumOutsideSaving = 1.0;

        $this->projectService->expects($this->never())->method('buildBom');
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The structure policy of a completed project cannot be changed', $refusal?->getMessage());
        self::assertSame([false, IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING], [$this->project->isAcceptsOutsideFavoriteSystem(), $this->project->getMinimumOutsideSaving()]);
    }

    #[Group('issue-341')]
    public function testARebuildRefusedForAWorkedLineIsABadRequestWithTheMessageOfTheServiceAndRestoresThePolicy(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $input = new UpdateProjectInput();
        $input->acceptsOutsideFavoriteSystem = true;
        $input->minimumOutsideSaving = 1.0;

        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The line "Hull Plating" carries a linked job, a purchase or a contribution and cannot be removed from the plan.'));
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertSame('The line "Hull Plating" carries a linked job, a purchase or a contribution and cannot be removed from the plan.', $refusal?->getMessage());
        self::assertSame([false, IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING], [$this->project->isAcceptsOutsideFavoriteSystem(), $this->project->getMinimumOutsideSaving()]);
    }

    #[Group('issue-1934')]
    public function testARebuildRefusedForAWorkedLineGivesTheProjectBackTheVeryProductionSettingsItHeldBefore(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->changeProductionSettings(
            ProjectProductionSettings::defaults()
                ->withMinimumOutsideSaving(125000.0)
                ->withBlacklistGroupIds([334])
                ->withBlacklistTypeIds([34])
                ->withExcludesInvention(true),
        );
        $previous = $this->project->getProductionSettings();
        $input = new UpdateProjectInput();
        $input->acceptsOutsideFavoriteSystem = true;
        $input->minimumOutsideSaving = 1.0;
        $input->blacklistTypeIds = [34, 1001];

        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('The line "Hull Plating" carries a linked job, a purchase or a contribution and cannot be removed from the plan.'));

        try {
            $this->update($input);
            self::fail('A rebuild refused for a worked line must be a bad request');
        } catch (BadRequestHttpException) {
            self::assertSame($previous, $this->project->getProductionSettings());
            self::assertFalse($this->project->getProductionSettings()->isAcceptsOutsideFavoriteSystem());
            self::assertSame(125000.0, $this->project->getProductionSettings()->getMinimumOutsideSaving());
            self::assertSame([34], $this->project->getProductionSettings()->getBlacklistTypeIds());
            self::assertSame([334], $this->project->getProductionSettings()->getBlacklistGroupIds());
        }
    }

    private function assertUpdateIsRefused(UpdateProjectInput $input): void
    {
        $this->entityManager->expects($this->never())->method('flush');

        $refusal = null;
        try {
            $this->update($input);
        } catch (BadRequestHttpException $e) {
            $refusal = $e;
        }

        self::assertInstanceOf(BadRequestHttpException::class, $refusal);
        self::assertSame(ProjectStatus::Completed, $this->project->getStatus());
    }

    private function processorActingAs(User $actor, ?IndustryProjectParticipant $membership): UpdateProjectProcessor
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($actor);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);
        $memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $memberRepository->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?IndustryProjectParticipant => $membership !== null
                && ($criteria['project'] ?? null) === $this->project
                && ($criteria['user'] ?? null) === $actor
                && ($criteria['status'] ?? $membership->getStatus()) === $membership->getStatus()
                && ($criteria['role'] ?? $membership->getRole()) === $membership->getRole()
                ? $membership
                : null,
        );

        return new UpdateProjectProcessor(
            new AuthenticatedUser($security),
            $projectRepository,
            $memberRepository,
            new ProjectAccessChecker($memberRepository),
            new ProjectResourceMapper(new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class))),
            $this->entityManager,
            new MercurePublisherService($this->hub, new NullLogger()),
            $this->projectService,
            new ProjectSellStructures(),
            $this->createStub(LineReservationService::class),
            $this->launchPrices,
            $this->characterActiveProject,
            new ProjectRawMaterialSafetyMargins($this->createStub(IndustryUserSettingsRepository::class)));
    }

    private function membershipOf(User $user, ParticipantRole $role, ParticipantStatus $status = ParticipantStatus::Accepted): IndustryProjectParticipant
    {
        $membership = new IndustryProjectParticipant();
        $membership->setProject($this->project);
        $membership->setUser($user);
        $membership->setRole($role);
        $membership->setStatus($status);

        return $membership;
    }

    private function capturePublishedPayloads(): \ArrayObject
    {
        $payloads = new \ArrayObject();
        $this->hub->method('publish')->willReturnCallback(
            static function (Update $update) use ($payloads): string {
                $payloads[] = json_decode($update->getData(), true);

                return 'update-id';
            },
        );

        return $payloads;
    }

    private function update(UpdateProjectInput $input): IndustryProjectResource
    {
        return $this->processor->process($input, new Patch(), [
            'id' => $this->project->getId()->toRfc4122(),
        ]);
    }

    private function assignId(object $entity): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, Uuid::v4());
    }
}
