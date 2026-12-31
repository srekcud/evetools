<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectContribution;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Service\Industry\Project\ProjectDistributionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectDistributionService::class)]
final class ProjectDistributionServiceChargedStockTest extends TestCase
{
    public function testStockDeclaredBeyondTheRequirementOnlyCostsTheRequiredPart(): void
    {
        $project = new IndustryProject(new User());
        $line = (new IndustryProjectBomLine())->setRequiredQuantity(72);
        $member = $this->member($project);
        $this->approved($project, $member, $line, ContributionType::Material, 300, 3_000_000.0);
        $this->approved($project, $member, null, ContributionType::JobInstall, 1, 100_000.0);

        $distribution = $this->distributionOf($project);

        self::assertEqualsWithDelta(820_000.0, $distribution->totalProjectCost, 0.001);
        self::assertEqualsWithDelta(820_000.0, $distribution->committedCost, 0.001);
        self::assertEqualsWithDelta(720_000.0, $distribution->members[0]->materialCosts, 0.001);
        self::assertEqualsWithDelta(820_000.0, $distribution->members[0]->totalCostsEngaged, 0.001);
        self::assertEqualsWithDelta(100.0, $distribution->members[0]->sharePercent, 0.001);
    }

    public function testTheSharesSplitTheCostOfTheRequiredPartOnly(): void
    {
        $project = new IndustryProject(new User());
        $line = (new IndustryProjectBomLine())->setRequiredQuantity(100);
        $generous = $this->member($project);
        $modest = $this->member($project);
        $this->approved($project, $generous, $line, ContributionType::Material, 300, 3_000_000.0);
        $this->approved($project, $modest, $line, ContributionType::Material, 100, 1_000_000.0);

        $distribution = $this->distributionOf($project);

        self::assertEqualsWithDelta(1_000_000.0, $distribution->totalProjectCost, 0.001);
        $costByMember = [];
        foreach ($distribution->members as $memberDistribution) {
            $costByMember[$memberDistribution->memberId] = $memberDistribution->totalCostsEngaged;
        }
        self::assertEqualsWithDelta(750_000.0, $costByMember[$generous->getId()->toRfc4122()], 0.001);
        self::assertEqualsWithDelta(250_000.0, $costByMember[$modest->getId()->toRfc4122()], 0.001);
    }

    public function testPendingStockBeyondTheRequirementIsStillNotCounted(): void
    {
        $project = new IndustryProject(new User());
        $line = (new IndustryProjectBomLine())->setRequiredQuantity(10);
        $member = $this->member($project);
        $this->approved($project, $member, $line, ContributionType::Material, 10, 100_000.0);
        $this->approved($project, $member, $line, ContributionType::Material, 500, 5_000_000.0)->setStatus(ContributionStatus::Pending);

        self::assertEqualsWithDelta(100_000.0, $this->distributionOf($project)->totalProjectCost, 0.001);
    }

    private function distributionOf(IndustryProject $project): \App\Service\Industry\Project\DistributionResult
    {
        return (new ProjectDistributionService(
            $this->createStub(IndustryProjectContributionRepository::class),
            $this->createStub(IndustryProjectSaleRepository::class),
        ))->calculateDistributionFromLoadedCollections($project);
    }

    private function member(IndustryProject $project): IndustryProjectParticipant
    {
        $member = (new IndustryProjectParticipant())->setUser(new User());
        $member->setProject($project);

        return $member;
    }

    private function approved(
        IndustryProject $project,
        IndustryProjectParticipant $member,
        ?IndustryProjectBomLine $line,
        ContributionType $type,
        int $quantity,
        float $value,
    ): IndustryProjectContribution {
        $contribution = (new IndustryProjectContribution())
            ->setProject($project)
            ->setMember($member)
            ->setBomItem($line)
            ->setType($type)
            ->setQuantity($quantity)
            ->setEstimatedValue($value)
            ->setStatus(ContributionStatus::Approved);
        $project->receiveContribution($contribution);

        return $contribution;
    }
}
