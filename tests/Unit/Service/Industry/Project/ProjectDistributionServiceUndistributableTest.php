<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectSale;
use App\Entity\ProjectSaleSettings;
use App\Entity\User;
use App\Enum\ContributionType;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Service\Industry\Project\DistributionResult;
use App\Service\Industry\Project\ProjectDistributionService;
use App\Service\Industry\Project\ParticipantDistribution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectDistributionService::class)]
#[Group('issue-146')]
final class ProjectDistributionServiceUndistributableTest extends TestCase
{
    private const string ALICE_MEMBER_ID = '00000000-0000-0000-0000-0000000001a1';
    private const string BRANN_MEMBER_ID = '00000000-0000-0000-0000-0000000001b2';

    private IndustryProjectContributionRepository&Stub $contributionRepository;
    private IndustryProjectSaleRepository&Stub $saleRepository;
    private ProjectDistributionService $service;

    protected function setUp(): void
    {
        $this->contributionRepository = $this->createStub(IndustryProjectContributionRepository::class);
        $this->saleRepository = $this->createStub(IndustryProjectSaleRepository::class);
        $this->service = new ProjectDistributionService($this->contributionRepository, $this->saleRepository);
    }

    public function testSaleWhoseOnlyApprovedContributionIsAFreeLineRentalHasAnUnknownMargin(): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: 3.6, salesTaxPercent: 3.6),
            [1_000_000.0],
            [$this->contribution($alice, ContributionType::LineRental, 0.0)],
        );

        self::assertSame(
            [1_000_000.0, 36_000.0, 36_000.0, 928_000.0, 0.0, null],
            $this->totalsOf($result),
        );
    }

    public function testMemberOfAnUndistributableDistributionKeepsHisKnownCostsButHasNoShareNorProfitPartNorPayout(): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: 3.6, salesTaxPercent: 3.6),
            [1_000_000.0],
            [$this->contribution($alice, ContributionType::LineRental, 0.0)],
        );

        self::assertSame(
            [self::ALICE_MEMBER_ID => ['Alice Kaine', 0.0, 0.0, 0.0, 0.0, 0.0, null, null, null]],
            $this->membersOf($result),
        );
    }

    public function testDistributionWithoutSaleNorContributionHasAnUnknownMargin(): void
    {
        $result = $this->distributionOf($this->project(brokerFeePercent: 3.6, salesTaxPercent: 3.6), [], []);

        self::assertSame([0.0, 0.0, 0.0, null, 0.0, null], $this->totalsOf($result));
        self::assertSame([], $result->members);
    }

    public function testEveryMemberOfAnUndistributableDistributionHasAnUnknownShareProfitPartAndPayout(): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);
        $brann = $this->member('Brann Holt', self::BRANN_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: 2.0, salesTaxPercent: 1.0),
            [750_000.0],
            [
                $this->contribution($alice, ContributionType::LineRental, 0.0),
                $this->contribution($brann, ContributionType::Material, 0.0),
            ],
        );

        self::assertSame([750_000.0, 15_000.0, 7_500.0, 727_500.0, 0.0, null], $this->totalsOf($result));
        self::assertSame(
            [
                self::ALICE_MEMBER_ID => ['Alice Kaine', 0.0, 0.0, 0.0, 0.0, 0.0, null, null, null],
                self::BRANN_MEMBER_ID => ['Brann Holt', 0.0, 0.0, 0.0, 0.0, 0.0, null, null, null],
            ],
            $this->membersOf($result),
        );
    }

    public function testFreeLineRentalNextToAPricedMaterialHasAKnownZeroShareAndPayout(): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);
        $brann = $this->member('Brann Holt', self::BRANN_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: 0.0, salesTaxPercent: 0.0),
            [2_000_000.0],
            [
                $this->contribution($alice, ContributionType::LineRental, 0.0),
                $this->contribution($brann, ContributionType::Material, 1_000_000.0),
            ],
        );

        self::assertSame([2_000_000.0, 0.0, 0.0, 2_000_000.0, 1_000_000.0, 100.0], $this->totalsOf($result));
        self::assertSame(
            [
                self::ALICE_MEMBER_ID => ['Alice Kaine', 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0],
                self::BRANN_MEMBER_ID => ['Brann Holt', 1_000_000.0, 1_000_000.0, 0.0, 0.0, 0.0, 100.0, 1_000_000.0, 2_000_000.0],
            ],
            $this->membersOf($result),
        );
    }

    public function testOneIskOfApprovedCostIsEnoughToDistributeTheNetRevenue(): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: 0.0, salesTaxPercent: 0.0),
            [1_000.0],
            [$this->contribution($alice, ContributionType::JobInstall, 1.0)],
        );

        self::assertSame([1_000.0, 0.0, 0.0, 1_000.0, 1.0, 99_900.0], $this->totalsOf($result));
        self::assertSame(
            [self::ALICE_MEMBER_ID => ['Alice Kaine', 1.0, 0.0, 1.0, 0.0, 0.0, 100.0, 999.0, 1_000.0]],
            $this->membersOf($result),
        );
    }

    public static function projectsWithAnUnknownFeeProvider(): iterable
    {
        yield 'broker fee unknown' => [null, 3.375];
        yield 'sales tax unknown' => [1.38, null];
        yield 'both unknown' => [null, null];
    }

    #[Group('issue-347')]
    #[DataProvider('projectsWithAnUnknownFeeProvider')]
    public function testProjectWithAnUnknownFeeHasUnknownFeesAndNetRevenueAndNoMarginProfitPartNorPayoutButKnownShares(?float $brokerFeePercent, ?float $salesTaxPercent): void
    {
        $alice = $this->member('Alice Kaine', self::ALICE_MEMBER_ID);
        $brann = $this->member('Brann Holt', self::BRANN_MEMBER_ID);

        $result = $this->distributionOf(
            $this->project(brokerFeePercent: $brokerFeePercent, salesTaxPercent: $salesTaxPercent),
            [2_500_000.0],
            [
                $this->contribution($alice, ContributionType::Material, 900_000.0),
                $this->contribution($brann, ContributionType::JobInstall, 600_000.0),
            ],
        );

        self::assertSame([2_500_000.0, null, null, null, 1_500_000.0, null], $this->totalsOf($result));
        self::assertSame(
            [
                self::ALICE_MEMBER_ID => ['Alice Kaine', 900_000.0, 900_000.0, 0.0, 0.0, 0.0, 60.0, null, null],
                self::BRANN_MEMBER_ID => ['Brann Holt', 600_000.0, 0.0, 600_000.0, 0.0, 0.0, 40.0, null, null],
            ],
            $this->membersOf($result),
        );
    }

    private function distributionOf(IndustryProject $project, array $saleTotals, array $approvedContributions): DistributionResult
    {
        $this->saleRepository->method('findBy')->willReturn(array_map(
            static fn (float $totalPrice): IndustryProjectSale => (new IndustryProjectSale())->setTypeId(11993)->setTypeName('Hammerhead II')->setQuantity(1)->setTotalPrice($totalPrice),
            $saleTotals,
        ));
        $this->contributionRepository->method('findApprovedByProject')->willReturn($approvedContributions);

        return $this->service->calculateDistribution($project);
    }

    private function project(?float $brokerFeePercent, ?float $salesTaxPercent): IndustryProject
    {
        return (new IndustryProject(new User()))
            ->rename('Sabre batch')
            ->changeSaleSettings(ProjectSaleSettings::unset()->withFees($brokerFeePercent, $salesTaxPercent));
    }

    private function member(string $characterName, string $memberId): IndustryProjectParticipant
    {
        $user = new User();
        $character = (new Character())->setName($characterName);
        $user->addCharacter($character);
        $user->setMainCharacter($character);

        $member = (new IndustryProjectParticipant())->setUser($user);
        (new \ReflectionProperty(IndustryProjectParticipant::class, 'id'))->setValue($member, Uuid::fromString($memberId));

        return $member;
    }

    private function contribution(IndustryProjectParticipant $member, ContributionType $type, float $estimatedValue): IndustryProjectContribution
    {
        return (new IndustryProjectContribution())
            ->setMember($member)
            ->setType($type)
            ->setQuantity(1)
            ->setEstimatedValue($estimatedValue);
    }

    private function totalsOf(DistributionResult $result): array
    {
        return [$result->totalRevenue, $result->brokerFee, $result->salesTax, $result->netRevenue, $result->totalProjectCost, $result->marginPercent];
    }

    private function membersOf(DistributionResult $result): array
    {
        $members = [];
        foreach ($result->members as $member) {
            \assert($member instanceof ParticipantDistribution);
            $members[$member->memberId] = [
                $member->characterName,
                $member->totalCostsEngaged,
                $member->materialCosts,
                $member->jobInstallCosts,
                $member->bpcCosts,
                $member->lineRentalCosts,
                $member->sharePercent,
                $member->profitPart,
                $member->payoutTotal,
            ];
        }

        return $members;
    }
}
