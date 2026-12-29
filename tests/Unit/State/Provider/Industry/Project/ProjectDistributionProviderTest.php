<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Industry\Project\ProjectDistributionResource;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectSaleSettings;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\DistributionResult;
use App\Service\Industry\Project\ProjectDistributionService;
use App\Service\Industry\Project\ParticipantDistribution;
use App\Service\Industry\Project\UnclaimedStockLine;
use App\Service\Industry\Project\UnmatchedSale;
use App\Service\Industry\Project\UnsoldProduct;
use App\State\Provider\Industry\Project\ProjectDistributionProvider;
use App\Service\Industry\Project\ProjectAccessChecker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectDistributionProvider::class)]
class ProjectDistributionProviderTest extends TestCase
{
    use GroupProjectAccessProfiles;

    private const string ALICE_MEMBER_ID = '00000000-0000-0000-0000-0000000000a1';
    private const string DELETED_MEMBER_ID = '00000000-0000-0000-0000-0000000000d5';

    private Security&Stub $security;
    private ProjectDistributionProvider $provider;

    protected function setUp(): void
    {
        $this->createSabreBatch();
        $this->security = $this->createStub(Security::class);

        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 48_750_000.0,
            brokerFee: 1_755_000.0,
            salesTax: 1_462_500.0,
            netRevenue: 45_532_500.0,
            totalProjectCost: 37_940_000.0,
            marginPercent: 20.01,
            members: [
                new ParticipantDistribution(
                    memberId: self::ALICE_MEMBER_ID,
                    characterName: 'Alice Kaine',
                    totalCostsEngaged: 31_215_000.0,
                    materialCosts: 28_400_000.0,
                    jobInstallCosts: 1_865_000.0,
                    bpcCosts: 700_000.0,
                    lineRentalCosts: 250_000.0,
                    courierCosts: 376_550.0,
                    sharePercent: 82.27,
                    profitPart: 6_246_000.0,
                    payoutTotal: 37_461_000.0,
                ),
                new ParticipantDistribution(
                    memberId: self::DELETED_MEMBER_ID,
                    characterName: null,
                    totalCostsEngaged: 6_725_000.0,
                    materialCosts: 6_725_000.0,
                    jobInstallCosts: 0.0,
                    bpcCosts: 0.0,
                    lineRentalCosts: 0.0,
                    courierCosts: 0.0,
                    sharePercent: 17.73,
                    profitPart: 1_346_500.0,
                    payoutTotal: 8_071_500.0,
                ),
            ],
        ));

        $this->provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);
    }

    #[DataProvider('acceptedMemberAccessMatrix')]
    public function testDistributionIsReadByTheOwnerAndAcceptedMembersOnly(string $profile, string $expectedOutcome): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile($profile));

        self::assertSame($expectedOutcome, $this->outcomeOf(fn () => $this->distributionOf($this->sabreBatch->getId())));
    }

    public function testDistributionOfAnUnknownProjectIsNotFound(): void
    {
        $this->security->method('getUser')->willReturn($this->userOfCorporation(self::FOREIGN_CORPORATION_ID));

        self::assertSame(self::PROJECT_NOT_FOUND, $this->outcomeOf(fn () => $this->distributionOf(Uuid::v4())));
    }

    public function testDistributionWithoutUserIsUnauthorized(): void
    {
        $this->security->method('getUser')->willReturn(null);

        self::assertSame(self::UNAUTHORIZED, $this->outcomeOf(fn () => $this->distributionOf($this->sabreBatch->getId())));
    }

    public function testDistributionCarriesTheRevenueFeesAndEveryPayoutOfTheCalculation(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));

        $resource = $this->distributionOf($this->sabreBatch->getId());

        self::assertSame($this->sabreBatch->getId()->toRfc4122(), $resource->id);
        self::assertSame(
            [48_750_000.0, 1_755_000.0, 1_462_500.0, 45_532_500.0, 37_940_000.0, 20.01],
            [$resource->totalRevenue, $resource->brokerFee, $resource->salesTax, $resource->netRevenue, $resource->totalProjectCost, $resource->marginPercent],
        );
        self::assertSame(
            [
                [
                    'memberId' => self::ALICE_MEMBER_ID,
                    'characterName' => 'Alice Kaine',
                    'totalCostsEngaged' => 31_215_000.0,
                    'materialCosts' => 28_400_000.0,
                    'jobInstallCosts' => 1_865_000.0,
                    'bpcCosts' => 700_000.0,
                    'lineRentalCosts' => 250_000.0,
                    'courierCosts' => 376_550.0,
                    'sharePercent' => 82.27,
                    'profitPart' => 6_246_000.0,
                    'payoutTotal' => 37_461_000.0,
                ],
                [
                    'memberId' => self::DELETED_MEMBER_ID,
                    'characterName' => null,
                    'totalCostsEngaged' => 6_725_000.0,
                    'materialCosts' => 6_725_000.0,
                    'jobInstallCosts' => 0.0,
                    'bpcCosts' => 0.0,
                    'lineRentalCosts' => 0.0,
                    'courierCosts' => 0.0,
                    'sharePercent' => 17.73,
                    'profitPart' => 1_346_500.0,
                    'payoutTotal' => 8_071_500.0,
                ],
            ],
            $resource->members,
        );
    }

    #[Group('issue-1051')]
    public function testDistributionCarriesTheLinesStillHoldingUnclaimedStock(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 5_000.0,
            brokerFee: 100.0,
            salesTax: 150.0,
            netRevenue: 4_750.0,
            totalProjectCost: null,
            marginPercent: null,
            members: [],
            breakEvenUnknownReason: 'unclaimed_stock',
            unclaimedStockLines: [new UnclaimedStockLine('00000000-0000-0000-0000-000000105101', 34, 'Tritanium', 50)],
        ));
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertNull($resource->totalProjectCost);
        self::assertSame('unclaimed_stock', $resource->breakEvenUnknownReason);
        self::assertSame(
            [['bomLineId' => '00000000-0000-0000-0000-000000105101', 'typeId' => 34, 'typeName' => 'Tritanium', 'quantity' => 50]],
            $resource->unclaimedStockLines,
        );
    }

    #[Group('issue-1712')]
    public function testDistributionCarriesTheCommittedCostWhileTheTotalCostStaysUnknownWithUnclaimedStock(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 0.0,
            brokerFee: null,
            salesTax: null,
            netRevenue: null,
            totalProjectCost: null,
            marginPercent: null,
            members: [],
            unclaimedStockLines: [new UnclaimedStockLine('00000000-0000-0000-0000-000000171201', 35, 'Pyerite', 76)],
            committedCost: 6_250_000.0,
        ));
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(6_250_000.0, $resource->committedCost);
        self::assertNull($resource->totalProjectCost);
    }

    #[Group('issue-146')]
    public function testUndistributableDistributionReachesTheApiWithAnUnknownMarginShareProfitPartAndPayout(): void
    {
        $viewer = $this->userWithProfile(self::ACCEPTED_MEMBER);
        $this->security->method('getUser')->willReturn($viewer);
        $this->sabreBatch->changeSaleSettings(ProjectSaleSettings::unset()->withFees(3.6, 3.6));
        $lineRenter = $this->addSabreBatchMembership($this->userOfCorporation(self::FOREIGN_CORPORATION_ID), ParticipantRole::Member, ParticipantStatus::Accepted);
        $freeLineRental = (new IndustryProjectContribution())
            ->setMember($lineRenter)
            ->setType(ContributionType::LineRental)
            ->setQuantity(1)
            ->setEstimatedValue(0.0)
            ->setStatus(ContributionStatus::Approved);
        $contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $contributionRepository->method('findApprovedByProject')->willReturn([$freeLineRental]);
        $saleRepository = $this->createStub(IndustryProjectSaleRepository::class);
        $saleRepository->method('findBy')->willReturn([(new IndustryProjectSale())->setTypeId(11993)->setTypeName('Hammerhead II')->setQuantity(1)->setTotalPrice(1_000_000.0)]);
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            new ProjectDistributionService($contributionRepository, $saleRepository));

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(
            [1_000_000.0, 36_000.0, 36_000.0, 928_000.0, 0.0, null],
            [$resource->totalRevenue, $resource->brokerFee, $resource->salesTax, $resource->netRevenue, $resource->totalProjectCost, $resource->marginPercent],
        );
        self::assertSame(
            [
                [
                    'memberId' => $lineRenter->getId()->toRfc4122(),
                    'characterName' => 'Unknown',
                    'totalCostsEngaged' => 0.0,
                    'materialCosts' => 0.0,
                    'jobInstallCosts' => 0.0,
                    'bpcCosts' => 0.0,
                    'lineRentalCosts' => 0.0,
                    'courierCosts' => 0.0,
                    'sharePercent' => null,
                    'profitPart' => null,
                    'payoutTotal' => null,
                ],
            ],
            $resource->members,
        );
    }

    #[Group('issue-347')]
    public function testDistributionWithUnknownFeesReachesTheApiWithUnknownFeesNetRevenueMarginProfitPartAndPayout(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 12_300_000.0,
            brokerFee: null,
            salesTax: null,
            netRevenue: null,
            totalProjectCost: 9_400_000.0,
            marginPercent: null,
            members: [
                new ParticipantDistribution(
                    memberId: self::ALICE_MEMBER_ID,
                    characterName: 'Alice Kaine',
                    totalCostsEngaged: 9_400_000.0,
                    materialCosts: 9_400_000.0,
                    jobInstallCosts: 0.0,
                    bpcCosts: 0.0,
                    lineRentalCosts: 0.0,
                    courierCosts: 0.0,
                    sharePercent: 100.0,
                    profitPart: null,
                    payoutTotal: null,
                ),
            ],
        ));
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(
            [12_300_000.0, null, null, null, 9_400_000.0, null],
            [$resource->totalRevenue, $resource->brokerFee, $resource->salesTax, $resource->netRevenue, $resource->totalProjectCost, $resource->marginPercent],
        );
        self::assertSame(100.0, $resource->members[0]['sharePercent']);
        self::assertNull($resource->members[0]['profitPart']);
        self::assertNull($resource->members[0]['payoutTotal']);
    }

    #[Group('issue-363')]
    public function testApprovedContributionWithoutValueReachesTheApiAsAnUnknownCostMarginShareProfitPartAndPayoutWhileKnownRevenueIsKept(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $this->sabreBatch->changeSaleSettings(ProjectSaleSettings::unset()->withFees(2.0, 3.0));
        $knownMaterial = (new IndustryProjectContribution())
            ->setMember($this->addSabreBatchMembership($this->userOfCorporation(self::FOREIGN_CORPORATION_ID), ParticipantRole::Member, ParticipantStatus::Accepted))
            ->setType(ContributionType::Material)
            ->setQuantity(1_000)
            ->setEstimatedValue(3_000.0)
            ->setStatus(ContributionStatus::Approved);
        $unknownJobInstall = (new IndustryProjectContribution())
            ->setMember($this->addSabreBatchMembership($this->userOfCorporation(self::FOREIGN_CORPORATION_ID), ParticipantRole::Member, ParticipantStatus::Accepted))
            ->setType(ContributionType::JobInstall)
            ->setQuantity(5)
            ->setEstimatedValue(null)
            ->setStatus(ContributionStatus::Approved);
        $contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $contributionRepository->method('findApprovedByProject')->willReturn([$knownMaterial, $unknownJobInstall]);
        $saleRepository = $this->createStub(IndustryProjectSaleRepository::class);
        $saleRepository->method('findBy')->willReturn([(new IndustryProjectSale())->setTypeId(11993)->setTypeName('Hammerhead II')->setQuantity(1)->setTotalPrice(5_000.0)]);
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            new ProjectDistributionService($contributionRepository, $saleRepository));

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame(
            [5_000.0, 100.0, 150.0, 4_750.0, null, null],
            [$resource->totalRevenue, $resource->brokerFee, $resource->salesTax, $resource->netRevenue, $resource->totalProjectCost, $resource->marginPercent],
        );
        self::assertSame(
            [[3_000.0, null, null, null], [null, null, null, null]],
            array_map(
                static fn (array $member): array => [$member['totalCostsEngaged'], $member['sharePercent'], $member['profitPart'], $member['payoutTotal']],
                $resource->members,
            ),
        );
        self::assertNull($resource->members[1]['jobInstallCosts']);
    }

    #[Group('issue-323')]
    public function testAwaitingSalesUnsoldProductsAndProjectedMarginReachTheApi(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 1_200_000.0,
            brokerFee: 18_000.0,
            salesTax: 42_000.0,
            netRevenue: 1_140_000.0,
            totalProjectCost: 1_000_000.0,
            marginPercent: 14.0,
            members: [],
            awaitingSales: true,
            unsoldProducts: [
                new UnsoldProduct(587, 'Rifter', 20, 40_000.0),
                new UnsoldProduct(11_184, 'Hammerhead II', 7, null),
            ],
            projectedMarginPercent: 90.0,
        ));
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertTrue($resource->awaitingSales);
        self::assertSame(
            [
                ['typeId' => 587, 'typeName' => 'Rifter', 'unsoldQuantity' => 20, 'lastUnitPrice' => 40_000.0],
                ['typeId' => 11_184, 'typeName' => 'Hammerhead II', 'unsoldQuantity' => 7, 'lastUnitPrice' => null],
            ],
            $resource->unsoldProducts,
        );
        self::assertSame(90.0, $resource->projectedMarginPercent);
    }

    #[Group('issue-1376')]
    public function testUnmatchedSalesReachTheApiWithTheirQuantityAndRevenue(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));
        $distributionService = $this->createStub(ProjectDistributionService::class);
        $distributionService->method('calculateDistribution')->willReturn(new DistributionResult(
            totalRevenue: 33_300_000.0,
            brokerFee: 0.0,
            salesTax: 0.0,
            netRevenue: 33_300_000.0,
            totalProjectCost: 1_000_000.0,
            marginPercent: 3_230.0,
            members: [],
            unmatchedSales: [new UnmatchedSale(638, 'Raven', 3, 33_300_000.0)],
        ));
        $provider = new ProjectDistributionProvider(
            new AuthenticatedUser($this->security),
            $this->sabreBatchProjectRepository(),
            new ProjectAccessChecker($this->sabreBatchMemberRepository()),
            $distributionService);

        $resource = $provider->provide(new Get(), ['projectId' => $this->sabreBatch->getId()->toRfc4122()]);

        self::assertSame([['typeId' => 638, 'typeName' => 'Raven', 'quantity' => 3, 'revenue' => 33_300_000.0]], $resource->unmatchedSales);
    }

    #[Group('issue-323')]
    public function testDistributionWithEveryProductSoldReachesTheApiWithoutUnsoldProductsNorProjectedMargin(): void
    {
        $this->security->method('getUser')->willReturn($this->userWithProfile(self::ACCEPTED_MEMBER));

        $resource = $this->distributionOf($this->sabreBatch->getId());

        self::assertFalse($resource->awaitingSales);
        self::assertSame([], $resource->unsoldProducts);
        self::assertNull($resource->projectedMarginPercent);
    }

    private function distributionOf(Uuid $projectId): ProjectDistributionResource
    {
        return $this->provider->provide(new Get(), ['projectId' => $projectId->toRfc4122()]);
    }
}
