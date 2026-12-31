<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\Industry\Project\ProjectBomLineResource;
use App\Entity\Character;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectLineReservation;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectPurchase;
use App\Entity\ProjectLifecycle;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\Runs;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Memory\ReadScopeMemory;
use App\State\Provider\Industry\Project\ProjectBomProvider;
use App\Service\Industry\Project\ContainerStockState;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\Project\InventionLineExpectedCopies;
use App\Service\Industry\Project\ProjectInventorSkills;
use App\Service\Industry\Project\PlanningBlueprintNames;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStock;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StockNettedLines;
use App\Service\Industry\Project\StartedJobConsumption;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Industry\Project\ProjectJobLocationResolver;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Service\Industry\Project\BuildsStockNettingPlans;
use App\Tests\Unit\Service\Industry\Project\Double\NoStockNetting;
use App\Tests\Unit\Service\Industry\Project\BuildsLaunchedJobNeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectBomProvider::class)]
class ProjectBomProviderTest extends TestCase
{
    use BuildsLaunchedJobNeeds;
    use BuildsStockNettingPlans;
    use GroupProjectAccessProfiles;

    private const int FEROX = 16227;
    private const int NOCXIUM_ATOMS = 16637;
    private const int UNKNOWN_PRODUCT = 99002;
    private const int HAIL_L = 12779;
    private const int HAIL_L_BLUEPRINT = 12780;
    private const int T1_PRODUCT_OF_HAIL_L = 12778;
    private const int CRYSTALLITE_ALLOY = 16_670;
    private const int COBALT = 16_640;

    private Security&Stub $security;
    private IndustryProjectRepository&Stub $projectRepository;
    private IndustryProjectBomLineRepository&Stub $bomItemRepository;
    private IndustryProjectParticipantRepository&Stub $memberRepository;
    private ProjectBomProvider $provider;

    protected function setUp(): void
    {
        $this->security = $this->createStub(Security::class);
        $this->projectRepository = $this->createStub(IndustryProjectRepository::class);
        $this->bomItemRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $this->memberRepository = $this->createStub(IndustryProjectParticipantRepository::class);

        $this->provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());
    }

    // ===========================================
    // Auth
    // ===========================================

    public function testThrowsUnauthorizedWhenNoUser(): void
    {
        $this->security->method('getUser')->willReturn(null);

        $this->expectException(UnauthorizedHttpException::class);

        $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);
    }

    public function testThrowsNotFoundWhenProjectDoesNotExist(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $this->projectRepository->method('find')->willReturn(null);

        $this->expectException(NotFoundHttpException::class);

        $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);
    }

    public function testThrowsAccessDeniedWhenUserIsNotMemberNorSameCorp(): void
    {
        $owner = $this->createUserStub(98000001);
        $user = $this->createUserStub(98000099); // Different corp

        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($owner);
        $this->projectRepository->method('find')->willReturn($project);
        $this->memberRepository->method('findOneBy')->willReturn(null);

        $this->expectException(AccessDeniedHttpException::class);

        $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);
    }

    // ===========================================
    // Access grants
    // ===========================================

    public function testOwnerCanAccessBom(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);
        $this->bomItemRepository->method('findBy')->willReturn([]);

        $result = $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $this->assertSame([], $result);
    }

    public function testAcceptedMemberCanAccessBom(): void
    {
        $owner = $this->createUserStub(98000001);
        $user = $this->createUserStub(98000099);

        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($owner);
        $this->projectRepository->method('find')->willReturn($project);

        $member = new IndustryProjectParticipant();
        $member->setUser($user);
        $member->setProject($project);
        $member->setRole(ParticipantRole::Member);
        $member->setStatus(ParticipantStatus::Accepted);
        $this->memberRepository->method('findOneBy')->willReturn($member);
        $this->bomItemRepository->method('findBy')->willReturn([]);

        $result = $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $this->assertSame([], $result);
    }

    public function testCorpmateOfTheOwnerWhoIsNotAMemberIsRefusedTheBom(): void
    {
        $owner = $this->createUserStub(98000001);
        $corpmate = $this->createUserStub(98000001);

        $this->security->method('getUser')->willReturn($corpmate);

        $project = new IndustryProject($owner);
        $this->projectRepository->method('find')->willReturn($project);
        $this->memberRepository->method('findOneBy')->willReturn(null);
        $this->bomItemRepository->method('findBy')->willReturn([]);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('You do not have access to this project');

        $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);
    }

    // ===========================================
    // BOM mapping
    // ===========================================

    #[Group('issue-339')]
    public function testJobMatchesShowTheMainCharacterOfTheOwnerToAnotherPlayerAndTheAltToTheOwner(): void
    {
        $main = (new Character())->setEveCharacterId(2120000001)->setName('O-Main');
        $alt = (new Character())->setEveCharacterId(2120000002)->setName('O-Alt');
        $owner = (new User())->addCharacter($main)->addCharacter($alt)->setMainCharacter($main);
        $member = $this->createUserStub(98000099);
        $project = new IndustryProject($owner);
        $this->projectRepository->method('find')->willReturn($project);
        $participant = (new IndustryProjectParticipant())->setUser($member)->setProject($project)->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Accepted);
        $this->memberRepository->method('findOneBy')->willReturn($participant);
        $line = $this->createBomItem(34, 'Hammerhead II', 10, 0, null, true, 'final', 'manufacturing', null, 0, 0, 10);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1)->setStatus('active')->setRuns(10)->setCharacterName('O-Alt'));
        $this->bomItemRepository->method('findBy')->willReturn([$line]);
        $installersByViewer = [];

        foreach ([$member, $owner] as $viewer) {
            $security = $this->createStub(Security::class);
            $security->method('getUser')->willReturn($viewer);
            $provider = new ProjectBomProvider(new AuthenticatedUser($security), $this->projectRepository, $this->bomItemRepository, new ProjectAccessChecker($this->memberRepository), $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class), $this->createStub(ProjectJobLocationResolver::class), $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')), $this->blueprintNames(), $this->withoutInventionRecipes());
            $installersByViewer[] = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0]->jobMatches[0]['characterName'];
        }

        $this->assertSame(['O-Main', 'O-Alt'], $installersByViewer);
    }


    #[Group('issue-981')]
    public function testPurchasesCarryTheNameOfTheirBuyerAndWhetherTheViewerBoughtThem(): void
    {
        $ownerMain = (new Character())->setEveCharacterId(2981000001)->setName('Aria Solberg');
        $owner = (new User())->addCharacter($ownerMain)->setMainCharacter($ownerMain);
        $memberMain = (new Character())->setEveCharacterId(2981000002)->setName('Cora Vance');
        $member = (new User())->addCharacter($memberMain)->setMainCharacter($memberMain);
        (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::v4());
        (new \ReflectionProperty(User::class, 'id'))->setValue($member, Uuid::v4());
        $project = new IndustryProject($owner);
        $project->enrolOwner();
        $ownerParticipant = $project->getMembers()->first();
        $memberParticipant = (new IndustryProjectParticipant())->setUser($member)->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($memberParticipant);
        $this->projectRepository->method('find')->willReturn($project);
        $this->memberRepository->method('findOneBy')->willReturn($memberParticipant);
        $line = $this->createBomItem(35, 'Pyerite', 5000, 0, 6.0, false, null, null, null, null, null, null);
        $line->addPurchase((new IndustryProjectPurchase())->setBuyer($ownerParticipant)->setTypeId(35)->setQuantity(60)->setUnitPrice(6.0)->setTotalPrice(360.0)->setSource('esi_wallet'));
        $line->addPurchase((new IndustryProjectPurchase())->setBuyer($memberParticipant)->setTypeId(35)->setQuantity(40)->setUnitPrice(8.5)->setTotalPrice(340.0)->setSource('esi_wallet'));
        $this->bomItemRepository->method('findBy')->willReturn([$line]);
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($member);
        $provider = new ProjectBomProvider(new AuthenticatedUser($security), $this->projectRepository, $this->bomItemRepository, new ProjectAccessChecker($this->memberRepository), $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class), $this->createStub(ProjectJobLocationResolver::class), $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')), $this->blueprintNames(), $this->withoutInventionRecipes());

        $purchases = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0]->purchases;

        self::assertCount(2, $purchases);
        self::assertArrayHasKey('isMine', $purchases[0]);
        self::assertArrayHasKey('buyerName', $purchases[0]);
        self::assertSame(
            [[60, false, 'Aria Solberg'], [40, true, 'Cora Vance']],
            array_map(static fn (array $purchase): array => [$purchase['quantity'], $purchase['isMine'], $purchase['buyerName']], $purchases),
        );
    }

    public function testMapsBomItemToResource(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);

        $bomItem = $this->createBomItem(34, 'Tritanium', 1000, 500, 5.5, false, null, null, null, null, null, null);
        $this->bomItemRepository->method('findBy')->willReturn([$bomItem]);

        $result = $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $this->assertCount(1, $result);
        $resource = $result[0];
        $this->assertInstanceOf(ProjectBomLineResource::class, $resource);
        $this->assertSame(34, $resource->typeId);
        $this->assertSame('Tritanium', $resource->typeName);
        $this->assertSame(1000, $resource->requiredQuantity);
        $this->assertSame(500, $resource->fulfilledQuantity);
        $this->assertSame(500, $resource->remainingQuantity);
        $this->assertSame(50.0, $resource->fulfillmentPercent);
        $this->assertSame(5.5, $resource->estimatedPrice);
        $this->assertSame(5500.0, $resource->estimatedTotal); // 5.5 * 1000
        $this->assertFalse($resource->isJob);
        $this->assertNull($resource->jobGroup);
        $this->assertFalse($resource->isFulfilled);
    }

    public function testMapsJobBomItemToResource(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);

        $bomItem = $this->createBomItem(
            11399, 'Ferox', 100, 0, null,
            true, 'final', 'manufacturing', 34, 10, 20, 100,
        );
        $this->bomItemRepository->method('findBy')->willReturn([$bomItem]);

        $result = $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $resource = $result[0];
        $this->assertTrue($resource->isJob);
        $this->assertSame('final', $resource->jobGroup);
        $this->assertSame('manufacturing', $resource->activityType);
        $this->assertSame(34, $resource->parentTypeId);
        $this->assertSame(10, $resource->meLevel);
        $this->assertSame(20, $resource->teLevel);
        $this->assertSame(100, $resource->runs);
        $this->assertNull($resource->estimatedTotal); // No price for jobs
    }

    #[Group('issue-2154')]
    public function testJobLineCarriesTheRunsOfItsDeliveredJobMatchesOnly(): void
    {
        $line = $this->createBomItem(self::HAIL_L, 'Hail L', 3, 0, null, true, 'final', 'manufacturing', null, 0, 0, 3);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1)->setStatus('delivered')->setRuns(2));
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(2)->setStatus('active')->setRuns(1));

        self::assertSame(2, $this->bomLineOf($line)->deliveredRuns);
    }

    #[Group('issue-2154')]
    public function testJobLineWithoutDeliveredJobMatchHasNoDeliveredRuns(): void
    {
        $line = $this->createBomItem(self::HAIL_L, 'Hail L', 3, 0, null, true, 'final', 'manufacturing', null, 0, 0, 3);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(2)->setStatus('active')->setRuns(3));

        self::assertSame(0, $this->bomLineOf($line)->deliveredRuns);
    }

    public function testEstimatedTotalIsNullWhenNoPriceSet(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);

        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);

        $bomItem = $this->createBomItem(34, 'Tritanium', 1000, 0, null, false, null, null, null, null, null, null);
        $this->bomItemRepository->method('findBy')->willReturn([$bomItem]);

        $result = $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $this->assertNull($result[0]->estimatedTotal);
    }

    #[Group('issue-538')]
    public function testMaterialLineWithAPriceCarriesThePercentileSourceOfTheBom(): void
    {
        $this->assertSame(
            ['market' => 'jita', 'side' => 'sell', 'method' => 'percentile', 'coveragePercent' => null, 'percentile' => 5.0],
            $this->bomLineOf($this->createBomItem(34, 'Tritanium', 1000, 0, 5.0, false, null, null, null, null, null, null))->estimatedPriceSource,
        );
    }

    #[Group('issue-538')]
    public function testJobLineHasNoPriceSourceEvenWhenItCarriesAPrice(): void
    {
        $ferox = $this->createBomItem(11399, 'Ferox', 100, 0, 12.0, true, 'final', 'manufacturing', 34, 10, 20, 100);

        $this->assertNull($this->bomLineOf($ferox)->estimatedPriceSource);
    }

    #[Group('issue-538')]
    public function testMaterialLineWithoutPriceHasNoPriceSource(): void
    {
        $this->assertNull($this->bomLineOf($this->createBomItem(35, 'Pyerite', 600, 0, null, false, null, null, null, null, null, null))->estimatedPriceSource);
    }

    private function bomLineOf(IndustryProjectBomLine $bomItem): ProjectBomLineResource
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);
        $this->bomItemRepository->method('findBy')->willReturn([$bomItem]);

        return $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0];
    }

    #[DataProvider('acceptedMemberAccessMatrix')]
    public function testBomIsReadByTheOwnerAndAcceptedMembersOnly(string $profile, string $expectedOutcome): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn($this->userWithProfile($profile));

        self::assertSame($expectedOutcome, $this->readSabreBatchBom($this->sabreBatch->getId()));
    }

    public function testBomOfAnUnknownProjectIsNotFound(): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn($this->userOfCorporation(self::FOREIGN_CORPORATION_ID));

        self::assertSame(self::PROJECT_NOT_FOUND, $this->readSabreBatchBom(Uuid::v4()));
    }

    public function testBomListsOnlyTheItemsOfTheRequestedProject(): void
    {
        $this->createSabreBatch();
        $this->security->method('getUser')->willReturn($this->sabreBatchOwner);
        $ferox = $this->createBomItem(11399, 'Ferox', 7, 2, null, true, 'final', 'manufacturing', null, 10, 20, 7);
        $tritanium = $this->createBomItem(34, 'Tritanium', 150, 40, null, false, null, null, 11399, null, null, null);
        $bomItemRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomItemRepository->method('findBy')->willReturnCallback(
            fn (array $criteria): array => $criteria === ['project' => $this->sabreBatch] ? [$ferox, $tritanium] : [],
        );
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            $bomItemRepository,
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        $result = $provider->provide(new GetCollection(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(['Ferox', 'Tritanium'], array_map(fn (ProjectBomLineResource $item) => $item->typeName, $result));
    }

    #[Group('issue-866')]
    public function testMaterialLineReadsTheContainerStockAsFulfilled(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock(null, [11478 => 2]), 55, 0);

        self::assertSame(2, $result->fulfilledQuantity);
        self::assertSame(53, $result->remainingQuantity);
        self::assertEqualsWithDelta(3.64, $result->fulfillmentPercent, 0.01);
        self::assertFalse($result->isFulfilled);
        self::assertSame(53, $result->freeQuantity);
        self::assertSame(2, $result->containerQuantity);
        self::assertSame('known', $result->containerStockState);
    }

    #[Group('issue-866')]
    public function testMaterialLineOfAnUnreadableContainerKeepsTheContributionsAndFlagsTheStockUnknown(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock('container_not_found'), 55, 10);

        self::assertSame(10, $result->fulfilledQuantity);
        self::assertSame(45, $result->remainingQuantity);
        self::assertNull($result->containerQuantity);
        self::assertSame('unknown', $result->containerStockState);
    }

    #[Group('issue-866')]
    public function testFinalJobLineIgnoresTheContainerStock(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock(null, [11478 => 300]), 300, 20, true, 'final');

        self::assertSame(20, $result->fulfilledQuantity);
        self::assertNull($result->containerQuantity);
        self::assertSame('none', $result->containerStockState);
    }

    #[Group('issue-1013')]
    public function testComponentJobLineReadsTheContainerStockAsFulfilled(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock(null, [11478 => 300]), 300, 20, true);

        self::assertSame(300, $result->fulfilledQuantity);
        self::assertSame(0, $result->remainingQuantity);
        self::assertTrue($result->isFulfilled);
        self::assertSame(300, $result->containerQuantity);
        self::assertSame('known', $result->containerStockState);
    }

    #[Group('issue-1770')]
    public function testASoloProjectNeverFlagsItsContainerStockAsUnclaimed(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 0, 12.5, group: false);

        self::assertSame(80, $result->containerQuantity);
        self::assertNull($result->unclaimedQuantity);
        self::assertNull($result->unclaimedValue);
    }

    #[Group('issue-1013')]
    public function testComponentJobLinePartlyCoveredByTheContainerKeepsTheRemainingQuantityToLaunch(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock(null, [11478 => 120]), 300, 0, true);

        self::assertSame(120, $result->fulfilledQuantity);
        self::assertSame(180, $result->remainingQuantity);
        self::assertFalse($result->isFulfilled);
        self::assertSame(120, $result->containerQuantity);
    }

    #[Group('issue-1013')]
    public function testComponentJobLineOfAnUnreadableContainerIsNeverCoveredAndFlagsTheStockUnknown(): void
    {
        $result = $this->readMaterialLineWith(new ProjectContainerStock('container_not_found'), 300, 20, true);

        self::assertSame(20, $result->fulfilledQuantity);
        self::assertFalse($result->isFulfilled);
        self::assertNull($result->containerQuantity);
        self::assertSame('unknown', $result->containerStockState);
    }

    #[Group('issue-1006')]
    public function testContainerStockNobodyClaimedIsUnclaimedAndValuedAtTheLaunchPrice(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 0, 12.5);

        self::assertSame(80, $result->unclaimedQuantity);
        self::assertSame(12.5, $result->launchPrice);
        self::assertSame(1000.0, $result->unclaimedValue);
    }

    #[Group('issue-1006')]
    public function testClaimedUnitsAreSubtractedFromTheUnclaimedQuantity(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 30, 12.5);

        self::assertSame(50, $result->unclaimedQuantity);
        self::assertSame(625.0, $result->unclaimedValue);
    }

    #[Group('issue-1006')]
    public function testUnclaimedStockOfAProjectWithoutALaunchPriceHasNoValue(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 0, null);

        self::assertSame(80, $result->unclaimedQuantity);
        self::assertNull($result->launchPrice);
        self::assertNull($result->unclaimedValue);
    }

    #[Group('issue-1006')]
    public function testUnclaimedQuantityIsUnknownWhenTheContainerStockIsUnreadable(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock('container_not_found'), 100, 0, 12.5);

        self::assertNull($result->unclaimedQuantity);
        self::assertNull($result->unclaimedValue);
    }

    #[Group('issue-1006')]
    public function testUnclaimedQuantityIsNotComputedBeforeTheProjectStarts(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::Draft, new ProjectContainerStock(null, [11478 => 80]), 100, 0, null);

        self::assertNull($result->unclaimedQuantity);
    }

    #[Group('issue-1006')]
    public function testUnclaimedQuantityIsStillReadWhileTheProjectIsSelling(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::Selling, new ProjectContainerStock(null, [11478 => 80]), 100, 0, 12.5);

        self::assertSame(80, $result->unclaimedQuantity);
    }

    #[Group('issue-1006')]
    public function testFinalJobLineHasNoUnclaimedStock(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 0, null, true, 'final');

        self::assertNull($result->unclaimedQuantity);
        self::assertNull($result->unclaimedValue);
    }

    #[Group('issue-1013')]
    public function testComponentJobLineCarriesTheUnclaimedStockValuedAtTheLaunchPrice(): void
    {
        $result = $this->readUnclaimedLine(ProjectStatus::InProgress, new ProjectContainerStock(null, [11478 => 80]), 100, 30, 12.5, true);

        self::assertSame(50, $result->unclaimedQuantity);
        self::assertSame(625.0, $result->unclaimedValue);
    }

    private function readUnclaimedLine(ProjectStatus $status, ProjectContainerStock $stock, int $required, int $claimed, ?float $launchPrice, bool $isJob = false, string $jobGroup = 'component', bool $group = true): ProjectBomLineResource
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = (new IndustryProject($user))->changeLifecycle(ProjectLifecycle::reaching($status));
        if ($group) {
            $project->enrol((new \App\Entity\IndustryProjectParticipant())->setUser($this->createUserStub())->setRole(\App\Enum\ParticipantRole::Member)->setStatus(\App\Enum\ParticipantStatus::Accepted));
        }
        $this->projectRepository->method('find')->willReturn($project);
        $line = $this->createBomItem(11478, 'R.A.M.- Starship Tech', $required, 0, null, $isJob, $isJob ? $jobGroup : null, null, null, null, null, null);
        $line->setLaunchPrice($launchPrice);
        $this->bomItemRepository->method('findBy')->willReturn([$line]);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumClaimedMaterialQuantityByLine')->willReturn([$line->getId()->toRfc4122() => $claimed]);
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $contributions,
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf($stock),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        return $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0];
    }

    private function readMaterialLineWith(ProjectContainerStock $stock, int $required, int $contributed, bool $isJob = false, string $jobGroup = 'component'): ProjectBomLineResource
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = new IndustryProject($user);
        $this->projectRepository->method('find')->willReturn($project);
        $line = $this->createBomItem(11478, 'R.A.M.- Starship Tech', $required, $contributed, null, $isJob, $isJob ? $jobGroup : null, null, null, null, null, null);
        $this->bomItemRepository->method('findBy')->willReturn([$line]);
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf($stock),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        return $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0];
    }

    #[Group('issue-907')]
    public function testManufacturingJobLineCarriesTheNameOfItsBlueprint(): void
    {
        $line = $this->readSingleLine($this->createBomItem(self::FEROX, 'Ferox', 7, 0, null, true, 'final', 'manufacturing', null, 10, 20, 7));

        $this->assertSame('Ferox Blueprint', $line->blueprintName);
    }

    #[Group('issue-907')]
    public function testReactionJobLineCarriesTheNameOfItsFormula(): void
    {
        $line = $this->readSingleLine($this->createBomItem(self::NOCXIUM_ATOMS, 'Nocxium Atoms', 3, 0, null, true, 'component', 'reaction', null, null, null, 3));

        $this->assertSame('Nocxium Atoms Reaction Formula', $line->blueprintName);
    }

    #[Group('issue-907')]
    public function testJobLineWhoseBlueprintIsUnknownHasNoBlueprintName(): void
    {
        $line = $this->readSingleLine($this->createBomItem(self::UNKNOWN_PRODUCT, 'Mystery Hull', 1, 0, null, true, 'final', 'manufacturing', null, 10, 20, 1));

        $this->assertNull($line->blueprintName);
    }

    #[Group('issue-907')]
    public function testMaterialLineHasNoBlueprintNameEvenWhenSomethingBuildsIt(): void
    {
        $line = $this->readSingleLine($this->createBomItem(self::FEROX, 'Ferox', 7, 0, 5.5, false, null, null, null, null, null, null));

        $this->assertNull($line->blueprintName);
    }

    #[Group('issue-907')]
    public function testNamesOfSeveralJobLinesStayWithTheirOwnLine(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $this->projectRepository->method('find')->willReturn(new IndustryProject($user));
        $this->bomItemRepository->method('findBy')->willReturn([
            $this->createBomItem(self::FEROX, 'Ferox', 7, 0, null, true, 'final', 'manufacturing', null, 10, 20, 7),
            $this->createBomItem(self::NOCXIUM_ATOMS, 'Nocxium Atoms', 3, 0, null, true, 'component', 'reaction', null, null, null, 3),
            $this->createBomItem(self::UNKNOWN_PRODUCT, 'Mystery Hull', 1, 0, null, true, 'final', 'manufacturing', null, 10, 20, 1),
        ]);

        $names = array_map(
            static fn (ProjectBomLineResource $line): ?string => $line->blueprintName,
            $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]),
        );

        $this->assertSame(['Ferox Blueprint', 'Nocxium Atoms Reaction Formula', null], $names);
    }

    #[Group('issue-1005')]
    public function testReservationNoLongerCarriesAPendingQuantity(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $reservations = $this->createStub(IndustryProjectLineReservationRepository::class);
        $reservations->method('findByProject')->willReturn([
            new IndustryProjectLineReservation($line, $setup['mine'], 50),
            new IndustryProjectLineReservation($line, $setup['other'], 30),
        ]);

        $resource = $this->readPendingScenario($setup, [$line->getId()->toRfc4122() => [$setup['mine']->getId()->toRfc4122() => 20]], $reservations);

        self::assertSame(
            [['quantity' => 50, 'isMine' => true], ['quantity' => 30, 'isMine' => false]],
            array_map(
                static fn (array $reservation): array => ['quantity' => $reservation['quantity'], 'isMine' => $reservation['isMine']],
                $resource->reservations,
            ),
        );
        foreach ($resource->reservations as $reservation) {
            self::assertArrayNotHasKey('pendingQuantity', $reservation);
        }
    }

    #[Group('issue-1301')]
    public function testReservationExposesItsExpiryFortyEightHoursAfterItWasMadeInAtomFormat(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $reservations = $this->createStub(IndustryProjectLineReservationRepository::class);
        $reservations->method('findByProject')->willReturn([
            new IndustryProjectLineReservation($line, $setup['mine'], 50, new \DateTimeImmutable('2026-11-21 10:15:00')),
            new IndustryProjectLineReservation($line, $setup['other'], 30, new \DateTimeImmutable('2026-11-22 01:40:30')),
        ]);

        $resource = $this->readPendingScenario($setup, [], $reservations);

        self::assertCount(2, $resource->reservations);
        foreach ($resource->reservations as $reservation) {
            self::assertArrayHasKey('expiresAt', $reservation);
            $keys = array_keys($reservation);
            sort($keys);
            self::assertSame(['characterName', 'expiresAt', 'isMine', 'participantId', 'quantity'], $keys);
        }
        self::assertSame(
            [[50, '2026-11-23T10:15:00+00:00'], [30, '2026-11-24T01:40:30+00:00']],
            array_map(
                static fn (array $reservation): array => [$reservation['quantity'], $reservation['expiresAt']],
                $resource->reservations,
            ),
        );
    }

    #[Group('issue-1093')]
    public function testFulfilledLineWithReservationsHiddenStillCarriesItsPendingContributions(): void
    {
        $setup = $this->pendingScenario(150, 150);
        $line = $setup['line'];
        $reservations = $this->createStub(IndustryProjectLineReservationRepository::class);
        $reservations->method('findByProject')->willReturn([new IndustryProjectLineReservation($line, $setup['mine'], 150)]);
        $pending = [$line->getId()->toRfc4122() => [$setup['mine']->getId()->toRfc4122() => 120, $setup['other']->getId()->toRfc4122() => 30]];

        $resource = $this->readPendingScenario($setup, $pending, $reservations);

        self::assertTrue($resource->isFulfilled);
        self::assertSame([], $resource->reservations);
        self::assertSame(
            [
                ['participantId' => $setup['mine']->getId()->toRfc4122(), 'characterName' => 'Aria Solberg', 'quantity' => 120, 'isMine' => true],
                ['participantId' => $setup['other']->getId()->toRfc4122(), 'characterName' => 'Cora Vance', 'quantity' => 30, 'isMine' => false],
            ],
            $resource->pendingContributions,
        );
    }

    #[Group('issue-1093')]
    public function testPendingContributionWithoutReservationIsExposed(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $pending = [$line->getId()->toRfc4122() => [$setup['other']->getId()->toRfc4122() => 40]];

        $resource = $this->readPendingScenario($setup, $pending, $this->createStub(IndustryProjectLineReservationRepository::class));

        self::assertSame([], $resource->reservations);
        self::assertSame(
            [['participantId' => $setup['other']->getId()->toRfc4122(), 'characterName' => 'Cora Vance', 'quantity' => 40, 'isMine' => false]],
            $resource->pendingContributions,
        );
    }

    #[Group('issue-1093')]
    public function testLineWithoutPendingContributionHasNone(): void
    {
        $setup = $this->pendingScenario(150, 0);

        $resource = $this->readPendingScenario($setup, [], $this->createStub(IndustryProjectLineReservationRepository::class));

        self::assertSame([], $resource->pendingContributions);
    }

    #[Group('issue-1093')]
    public function testPendingContributionsStayWithTheirOwnLine(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $otherLine = $this->createBomItem(38, 'Nocxium', 80, 0, null, false, null, null, null, null, null, null);
        $setup['lines'][] = $otherLine;
        $pending = [$otherLine->getId()->toRfc4122() => [$setup['mine']->getId()->toRfc4122() => 7]];

        $resources = $this->readPendingScenarioLines($setup, $pending, $this->createStub(IndustryProjectLineReservationRepository::class));

        self::assertSame([[], [7]], array_map(
            static fn (ProjectBomLineResource $resource): array => array_column($resource->pendingContributions, 'quantity'),
            $resources,
        ));
        self::assertSame($line->getId()->toString(), $resources[0]->id);
    }

    #[Group('issue-1093')]
    public function testPendingContributionsAreSortedByCharacterNameWhateverTheQueryOrder(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $pending = [$line->getId()->toRfc4122() => [$setup['other']->getId()->toRfc4122() => 40, $setup['mine']->getId()->toRfc4122() => 10]];

        $resource = $this->readPendingScenario($setup, $pending, $this->createStub(IndustryProjectLineReservationRepository::class));

        self::assertSame(['Aria Solberg', 'Cora Vance'], array_column($resource->pendingContributions, 'characterName'));
    }

    #[Group('issue-1093')]
    public function testPendingContributionsSortIgnoringTheCaseOfTheName(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $setup['viewer']->getMainCharacter()->setName('zed Alpha');
        $line = $setup['line'];
        $pending = [$line->getId()->toRfc4122() => [$setup['mine']->getId()->toRfc4122() => 10, $setup['other']->getId()->toRfc4122() => 40]];

        $resource = $this->readPendingScenario($setup, $pending, $this->createStub(IndustryProjectLineReservationRepository::class));

        self::assertSame(['Cora Vance', 'zed Alpha'], array_column($resource->pendingContributions, 'characterName'));
    }

    #[Group('issue-1093')]
    public function testPendingContributionOfAnUnknownParticipantIsRefused(): void
    {
        $setup = $this->pendingScenario(150, 0);
        $line = $setup['line'];
        $pending = [$line->getId()->toRfc4122() => [Uuid::v4()->toRfc4122() => 10]];

        $this->expectException(\LogicException::class);

        $this->readPendingScenario($setup, $pending, $this->createStub(IndustryProjectLineReservationRepository::class));
    }

    /**
     * @return array{viewer: User, mine: IndustryProjectParticipant, other: IndustryProjectParticipant, project: IndustryProject, line: IndustryProjectBomLine, lines: list<IndustryProjectBomLine>}
     */
    private function pendingScenario(int $required, int $fulfilled): array
    {
        $viewerMain = (new Character())->setEveCharacterId(2981000011)->setName('Aria Solberg');
        $viewer = (new User())->addCharacter($viewerMain)->setMainCharacter($viewerMain);
        (new \ReflectionProperty(User::class, 'id'))->setValue($viewer, Uuid::v4());
        $otherMain = (new Character())->setEveCharacterId(2981000012)->setName('Cora Vance');
        $otherUser = (new User())->addCharacter($otherMain)->setMainCharacter($otherMain);
        (new \ReflectionProperty(User::class, 'id'))->setValue($otherUser, Uuid::v4());
        $project = new IndustryProject($viewer);
        $project->enrolOwner();
        $mine = $project->getOwnerParticipant();
        $other = (new IndustryProjectParticipant())->setUser($otherUser)->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Accepted);
        $project->enrol($other);
        $line = $this->createBomItem(self::FEROX, 'Ferox', $required, $fulfilled, null, false, null, null, null, null, null, null);

        return ['viewer' => $viewer, 'mine' => $mine, 'other' => $other, 'project' => $project, 'line' => $line, 'lines' => [$line]];
    }

    /**
     * @param array{viewer: User, mine: IndustryProjectParticipant, other: IndustryProjectParticipant, project: IndustryProject, line: IndustryProjectBomLine, lines: list<IndustryProjectBomLine>} $setup
     * @param array<string, array<string, int>> $pending
     */
    private function readPendingScenario(array $setup, array $pending, IndustryProjectLineReservationRepository $reservations): ProjectBomLineResource
    {
        return $this->readPendingScenarioLines($setup, $pending, $reservations)[0];
    }

    /**
     * @param array{viewer: User, mine: IndustryProjectParticipant, other: IndustryProjectParticipant, project: IndustryProject, line: IndustryProjectBomLine, lines: list<IndustryProjectBomLine>} $setup
     * @param array<string, array<string, int>> $pending
     *
     * @return list<ProjectBomLineResource>
     */
    private function readPendingScenarioLines(array $setup, array $pending, IndustryProjectLineReservationRepository $reservations): array
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($setup['viewer']);
        $this->projectRepository->method('find')->willReturn($setup['project']);
        $this->bomItemRepository->method('findBy')->willReturn($setup['lines']);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('sumPendingQuantityByLineAndParticipant')->willReturn($pending);
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $reservations,
            $contributions,
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        return array_values($provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]));
    }

    #[Group('issue-1316')]
    public function testInventionLineCarriesTheSuccessfulRunsOfItsJobMatchAndTheExpectedBlueprintCopies(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $this->projectRepository->method('find')->willReturn(new IndustryProject($user));
        $line = $this->createBomItem(self::HAIL_L, 'Hail L', 59, 0, null, true, 'blueprint', 'invention', null, 0, 0, 59);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(7_316_001)->setStatus('delivered')->setRuns(59)->setSuccessfulRuns(21));
        $this->bomItemRepository->method('findBy')->willReturn([$line]);
        $catalog = $this->createStub(InventionCatalog::class);
        $catalog->method('inventionOf')->willReturnCallback(
            static fn (int $productTypeId): ?InventionRecipe => self::HAIL_L === $productTypeId
                ? new InventionRecipe(self::HAIL_L_BLUEPRINT, self::T1_PRODUCT_OF_HAIL_L, 0.34, new Runs(10), [])
                : null,
        );
        $provider = $this->providerExpectingCopiesFrom(new InventionLineExpectedCopies($catalog, InMemoryDecryptors::none(), new ProjectInventorSkills($this->createStub(InventorSkills::class))));

        $resource = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0];

        self::assertArrayHasKey('successfulRuns', $resource->jobMatches[0]);
        self::assertSame(21, $resource->jobMatches[0]['successfulRuns']);
        self::assertEqualsWithDelta(20.06, $resource->expectedBlueprintCopies, 0.000001);
    }

    #[Group('issue-1718')]
    public function testInventionLineCarriesTheChanceToGetEnoughBlueprintCopiesWithItsAttempts(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = new IndustryProject($user);
        $manufacturing = $this->createBomItem(self::HAIL_L, 'Hail L', 30, 0, null, true, 'component', 'manufacturing', null, 0, 0, 30);
        $invention = $this->createBomItem(self::HAIL_L, 'Hail L', 8, 0, null, true, 'blueprint', 'invention', null, 0, 0, 8);
        $project->addBomLine($manufacturing);
        $project->addBomLine($invention);
        $this->projectRepository->method('find')->willReturn($project);
        $this->bomItemRepository->method('findBy')->willReturn([$manufacturing, $invention]);
        $provider = $this->providerExpectingCopiesFrom($this->expectedCopiesOfHailL());

        $resources = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $inventionResource = $this->resourceOfActivity($resources, 'invention');
        self::assertIsArray($inventionResource->inventionConfidence);
        self::assertSame(['neededCopies', 'chance', 'attemptsFor80', 'attemptsFor90'], array_keys($inventionResource->inventionConfidence));
        self::assertSame(3, $inventionResource->inventionConfidence['neededCopies']);
        self::assertEqualsWithDelta(0.548081262893, $inventionResource->inventionConfidence['chance'], 0.000_000_001);
        self::assertSame(12, $inventionResource->inventionConfidence['attemptsFor80']);
        self::assertSame(14, $inventionResource->inventionConfidence['attemptsFor90']);
    }

    #[Group('issue-1718')]
    public function testLineThatIsNoInventionCarriesNoInventionConfidence(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = new IndustryProject($user);
        $manufacturing = $this->createBomItem(self::HAIL_L, 'Hail L', 30, 0, null, true, 'component', 'manufacturing', null, 0, 0, 30);
        $invention = $this->createBomItem(self::HAIL_L, 'Hail L', 8, 0, null, true, 'blueprint', 'invention', null, 0, 0, 8);
        $project->addBomLine($manufacturing);
        $project->addBomLine($invention);
        $this->projectRepository->method('find')->willReturn($project);
        $this->bomItemRepository->method('findBy')->willReturn([$manufacturing, $invention]);
        $provider = $this->providerExpectingCopiesFrom($this->expectedCopiesOfHailL());

        $resources = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $manufacturingResource = $this->resourceOfActivity($resources, 'manufacturing');
        self::assertNull($manufacturingResource->inventionConfidence);
    }

    #[Group('issue-1718')]
    public function testInventionLineWithoutRecipeCarriesNoInventionConfidence(): void
    {
        $line = $this->createBomItem(self::HAIL_L, 'Hail L', 8, 0, null, true, 'blueprint', 'invention', null, 0, 0, 8);

        $resource = $this->readSingleLine($line);

        self::assertNull($resource->inventionConfidence);
    }

    /**
     * @param list<ProjectBomLineResource> $resources
     */
    private function resourceOfActivity(array $resources, string $activityType): ProjectBomLineResource
    {
        foreach ($resources as $resource) {
            if ($activityType === $resource->activityType) {
                return $resource;
            }
        }

        self::fail('No resource of activity ' . $activityType);
    }

    private function expectedCopiesOfHailL(): InventionLineExpectedCopies
    {
        $catalog = $this->createStub(InventionCatalog::class);
        $catalog->method('inventionOf')->willReturnCallback(
            static fn (int $productTypeId): ?InventionRecipe => self::HAIL_L === $productTypeId
                ? new InventionRecipe(self::HAIL_L_BLUEPRINT, self::T1_PRODUCT_OF_HAIL_L, 0.34, new Runs(10), [])
                : null,
        );

        return new InventionLineExpectedCopies($catalog, InMemoryDecryptors::none(), new ProjectInventorSkills($this->createStub(InventorSkills::class)));
    }

    private function readSingleLine(IndustryProjectBomLine $line): ProjectBomLineResource
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $this->projectRepository->method('find')->willReturn(new IndustryProject($user));
        $this->bomItemRepository->method('findBy')->willReturn([$line]);

        return $this->provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()])[0];
    }

    private function withoutInventionRecipes(): InventionLineExpectedCopies
    {
        return new InventionLineExpectedCopies($this->createStub(InventionCatalog::class), $this->createStub(Decryptors::class), new ProjectInventorSkills($this->createStub(InventorSkills::class)));
    }

    private function providerExpectingCopiesFrom(InventionLineExpectedCopies $expectedCopies): ProjectBomProvider
    {
        return new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')),
            $this->blueprintNames(),
            $expectedCopies);
    }

    private function blueprintNames(): PlanningBlueprintNames
    {
        $products = $this->createStub(IndustryActivityProductRepository::class);
        $products->method('findBlueprintTypeIdsByProduct')->willReturnCallback(
            static fn (array $productTypeIds, int $activityId): array => array_intersect_key(
                match ($activityId) {
                    1 => [self::FEROX => 16_228],
                    11 => [self::NOCXIUM_ATOMS => 46_170],
                },
                array_flip($productTypeIds),
            ),
        );
        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findByTypeIds')->willReturnCallback(
            static function (array $typeIds): array {
                $known = [16_228 => 'Ferox Blueprint', 46_170 => 'Nocxium Atoms Reaction Formula'];
                $found = [];
                foreach ($typeIds as $typeId) {
                    if (isset($known[$typeId])) {
                        $found[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName($known[$typeId]);
                    }
                }

                return $found;
            },
        );

        return new PlanningBlueprintNames($products, $types);
    }

    #[Group('issue-1709')]
    public function testLinesReducedByTheContainerStockOfAnIntermediateCarryTheirNetFiguresInTheExistingFields(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = (new IndustryProject($user))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $project->enrol((new \App\Entity\IndustryProjectParticipant())->setUser($this->createUserStub())->setRole(\App\Enum\ParticipantRole::Member)->setStatus(\App\Enum\ParticipantStatus::Accepted));
        $this->projectRepository->method('find')->willReturn($project);
        $crystalliteAlloy = $this->createBomItem(self::CRYSTALLITE_ALLOY, 'Crystallite Alloy', 1_000, 0, 120.0, true, 'component', 'reaction', null, 0, 0, 5);
        $cobalt = $this->createBomItem(self::COBALT, 'Cobalt', 500, 0, 4.5, false, null, null, null, null, null, null);
        $cobalt->setLaunchPrice(5.0);
        $this->bomItemRepository->method('findBy')->willReturn([$crystalliteAlloy, $cobalt]);
        $grossPlan = self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 0, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 5)])], [self::COBALT => 500]);
        $nettedPlan = self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 300, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 4)])], [self::COBALT => 400]);
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(
                new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY => 300, self::COBALT => 450]),
                StockNettedLines::of([$crystalliteAlloy, $cobalt], $grossPlan, $nettedPlan),
            ),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        [$crystalliteAlloyLine, $cobaltLine] = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        self::assertSame(
            [4, 1_100, 132_000.0, 300, 800, false, 800],
            [$crystalliteAlloyLine->runs, $crystalliteAlloyLine->requiredQuantity, $crystalliteAlloyLine->estimatedTotal, $crystalliteAlloyLine->fulfilledQuantity, $crystalliteAlloyLine->remainingQuantity, $crystalliteAlloyLine->isFulfilled, $crystalliteAlloyLine->freeQuantity],
        );
        self::assertSame(
            [400, 1_800.0, 400, 0, 100.0, true, 0, 400, 2_000.0],
            [$cobaltLine->requiredQuantity, $cobaltLine->estimatedTotal, $cobaltLine->fulfilledQuantity, $cobaltLine->remainingQuantity, $cobaltLine->fulfillmentPercent, $cobaltLine->isFulfilled, $cobaltLine->freeQuantity, $cobaltLine->unclaimedQuantity, $cobaltLine->unclaimedValue],
        );
    }

    #[Group('issue-1709')]
    public function testNetFiguresReachTheLinesReadFromTheRepositoryWhateverTheirInstance(): void
    {
        $user = $this->createUserStub();
        $this->security->method('getUser')->willReturn($user);
        $project = (new IndustryProject($user))->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->projectRepository->method('find')->willReturn($project);
        $crystalliteAlloy = $this->createBomItem(self::CRYSTALLITE_ALLOY, 'Crystallite Alloy', 1_000, 0, 120.0, true, 'component', 'reaction', null, 0, 0, 5);
        $cobalt = $this->createBomItem(self::COBALT, 'Cobalt', 500, 0, 4.5, false, null, null, null, null, null, null);
        $project->addBomLine($crystalliteAlloy);
        $project->addBomLine($cobalt);
        $this->bomItemRepository->method('findBy')->willReturn([clone $crystalliteAlloy, clone $cobalt]);
        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturn(new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 0, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 5)])], [self::COBALT => 500]), []));
        $projectService->method('planWithIntermediateStockOf')->willReturn(new PlannedProduction(self::planOf([self::CRYSTALLITE_ALLOY => self::intermediateOf(1_000, 300, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY, 4)])], [self::COBALT => 400]), []));
        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturn(new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY => 300, self::COBALT => 450]));
        $consumptionReader = $this->createStub(StartedJobConsumptionReader::class);
        $consumptionReader->method('of')->willReturn(StartedJobConsumption::none());
        $memory = new ReadScopeMemory();
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->projectRepository,
            $this->bomItemRepository,
            new ProjectAccessChecker($this->memberRepository),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            new ProjectContainerFulfillment($containerService, $consumptionReader, $memory, new ProjectStockNetting($projectService, new ProjectJobMaterialNeedsLoader($projectService, $memory, $this->launchedJobNeeds()))),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        [$crystalliteAlloyLine, $cobaltLine] = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        self::assertSame([4, 1_100, 300, 800], [$crystalliteAlloyLine->runs, $crystalliteAlloyLine->requiredQuantity, $crystalliteAlloyLine->fulfilledQuantity, $crystalliteAlloyLine->remainingQuantity]);
        self::assertSame([400, 400, 0], [$cobaltLine->requiredQuantity, $cobaltLine->fulfilledQuantity, $cobaltLine->remainingQuantity]);
    }

    private function containerFulfillmentOf(ProjectContainerStock $stock, ?StockNettedLines $nettedLines = null): ProjectContainerFulfillment
    {
        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturn($stock);

        $consumptionReader = $this->createStub(StartedJobConsumptionReader::class);
        $consumptionReader->method('of')->willReturn(StartedJobConsumption::none());

        if (null === $nettedLines) {
            return new ProjectContainerFulfillment($containerService, $consumptionReader, new ReadScopeMemory(), new NoStockNetting());
        }

        $stockNetting = $this->createStub(ProjectStockNetting::class);
        $stockNetting->method('of')->willReturn($nettedLines);

        return new ProjectContainerFulfillment($containerService, $consumptionReader, new ReadScopeMemory(), $stockNetting);
    }

    private function readSabreBatchBom(Uuid $projectId): string
    {
        $bomItemRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomItemRepository->method('findBy')->willReturn([
            $this->createBomItem(11399, 'Ferox', 7, 2, null, true, 'final', 'manufacturing', null, 10, 20, 7),
        ]);
        $provider = new ProjectBomProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            $bomItemRepository,
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $this->createStub(IndustryProjectLineReservationRepository::class),
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(ProjectJobLocationResolver::class),
            $this->containerFulfillmentOf(new ProjectContainerStock('no_container_name')),
            $this->blueprintNames(),
            $this->withoutInventionRecipes());

        return $this->outcomeOf(fn () => $provider->provide(new GetCollection(), ['projectId' => $projectId->toRfc4122()]));
    }

    // ===========================================
    // Helpers
    // ===========================================

    private function createUserStub(?int $corporationId = null): User&Stub
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::v4());
        $user->method('getCorporationId')->willReturn($corporationId);

        return $user;
    }

    private function createBomItem(
        int $typeId,
        string $typeName,
        int $requiredQuantity,
        int $fulfilledQuantity,
        ?float $estimatedPrice,
        bool $isJob,
        ?string $jobGroup,
        ?string $activityType,
        ?int $parentTypeId,
        ?int $meLevel,
        ?int $teLevel,
        ?int $runs,
    ): IndustryProjectBomLine {
        $item = new IndustryProjectBomLine();
        $item->setTypeId($typeId);
        $item->setTypeName($typeName);
        $item->setRequiredQuantity($requiredQuantity);
        $item->setFulfilledQuantity($fulfilledQuantity);
        $item->setEstimatedPrice($estimatedPrice);
        $item->setIsJob($isJob);
        $item->setJobGroup($jobGroup);
        $item->setActivityType($activityType);
        $item->setParentTypeId($parentTypeId);
        $item->setMeLevel($meLevel);
        $item->setTeLevel($teLevel);
        $item->setRuns($runs);

        $reflection = new \ReflectionProperty(IndustryProjectBomLine::class, 'id');
        $reflection->setValue($item, Uuid::v4());

        return $item;
    }
}
