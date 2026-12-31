<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectParticipant;
use App\Entity\IndustryProjectPurchase;
use App\Entity\IndustryProjectSale;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\Project\DerivedContributionService;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectDistributionService;
use Doctrine\ORM\EntityManagerInterface;

final class DemoIndustry
{
    public const int T2_PRODUCT_TYPE_ID = 12005;
    public const int COMPLETED_PRODUCT_TYPE_ID = 2185;
    public const int GROUP_PRODUCT_TYPE_ID = 17478;

    private const string ACTIVE_PROJECT_NAME = 'Ishtar batch for the Meridian doctrine';
    private const string COMPLETED_PROJECT_NAME = 'Hammerhead II restock';
    private const string GROUP_PROJECT_NAME = 'Retrievers for the newcomers of the corporation';
    private const float BROKER_FEE_PERCENT = 1.0;
    private const float SALES_TAX_PERCENT = 3.37;
    private const float SALE_PRICE_FACTOR = 1.04;
    private const int ACTIVE_PROJECT_RUNS = 8;
    private const float JOB_INSTALL_FEE_RATE = 0.02;
    private const float COMPLETED_PROJECT_NET_MARGIN_PERCENT = 20.0;
    private const float FIRST_SALE_SHARE = 0.6;
    private const int SURPLUS_LINE_STEP = 3;
    private const int SURPLUS_DIVISOR = 10;
    private const float PERCENT = 100.0;
    private const string FINAL_JOB_GROUP = 'final';
    private const string PURCHASE_SOURCE = 'manual';
    private const string SALE_VENUE = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';
    private const string JOB_STATUS_ACTIVE = 'active';
    private const string JOB_STATUS_DELIVERED = 'delivered';
    private const int ESI_MANUFACTURING_ACTIVITY_ID = 1;
    private const int ESI_REACTION_ACTIVITY_ID = 11;
    private const array ACTIVE_JOB_ENDS = ['+3 hours', '+9 hours', '+1 day', '+2 days'];

    private int $nextJobId = DemoCast::FIRST_JOB_ID;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly IndustryProjectService $projectService,
        private readonly DerivedContributionService $derivedContributionService,
        private readonly DemoReference $reference,
        private readonly ProjectDistributionService $distributionService,
        private readonly DemoSellOrders $sellOrders,
        private readonly DemoCorporationAssets $corporationAssets,
        private readonly DemoBlueprints $blueprints,
        private readonly DemoStockpile $stockpile,
    ) {
    }

    public function seed(DemoWorld $world): void
    {
        $this->nextJobId = DemoCast::FIRST_JOB_ID;
        $activeProject = $this->seedActiveProject($world);
        $completedProject = $this->seedCompletedProject($world);
        $groupProject = $this->seedGroupProject($world);
        $this->blueprints->seed($world, [$activeProject, $completedProject, $groupProject]);
        $this->stockpile->seed($world, $activeProject, self::T2_PRODUCT_TYPE_ID);
    }

    private function seedActiveProject(DemoWorld $world): IndustryProject
    {
        $project = $this->createProject($world, self::ACTIVE_PROJECT_NAME, self::T2_PRODUCT_TYPE_ID, runs: self::ACTIVE_PROJECT_RUNS, meLevel: 2, teLevel: 4);
        $owner = $project->getOwnerParticipant();

        $stockedQuantities = [];
        foreach ($this->materialLines($project) as $index => $line) {
            if ($index % 4 !== 3) {
                $this->buy($line, $owner, $line->getRequiredQuantity());
            } else {
                $stockedQuantities[$line->getTypeId()] = ($stockedQuantities[$line->getTypeId()] ?? 0) + $line->getRequiredQuantity();
            }
        }
        foreach ($this->jobLines($project) as $index => $line) {
            match ($index % 3) {
                0 => $this->link($world, $line, $index, self::JOB_STATUS_DELIVERED, '-4 days', '-1 day'),
                1 => $this->link($world, $line, $index, self::JOB_STATUS_ACTIVE, '-1 day', self::ACTIVE_JOB_ENDS[$index % \count(self::ACTIVE_JOB_ENDS)]),
                default => null,
            };
        }
        $this->deriveContributions($project);
        $soldUnits = $this->unitsToSellForAProfit($project, self::T2_PRODUCT_TYPE_ID);
        $this->sell($project, $world->character(0), self::T2_PRODUCT_TYPE_ID, $soldUnits, '-1 day', $this->jitaSalePrice(self::T2_PRODUCT_TYPE_ID));
        $project->advanceTo(ProjectStatus::InProgress, new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->corporationAssets->stockProjectContainers($project, $stockedQuantities);
        $this->sellOrders->seed($world, self::T2_PRODUCT_TYPE_ID, $this->producedUnitsOf($project) - $soldUnits);

        return $project;
    }

    private function seedCompletedProject(DemoWorld $world): IndustryProject
    {
        $project = $this->createProject($world, self::COMPLETED_PROJECT_NAME, self::COMPLETED_PRODUCT_TYPE_ID, runs: 10, meLevel: 2, teLevel: 4);
        $owner = $project->getOwnerParticipant();

        foreach ($this->materialLines($project) as $index => $line) {
            $surplusQuantity = $index % self::SURPLUS_LINE_STEP === 0 ? max(1, intdiv($line->getRequiredQuantity(), self::SURPLUS_DIVISOR)) : 0;
            $this->buy($line, $owner, $line->getRequiredQuantity() + $surplusQuantity);
        }
        foreach ($this->jobLines($project) as $index => $line) {
            $this->link($world, $line, $index, self::JOB_STATUS_DELIVERED, '-16 days', '-12 days');
        }
        $this->deriveContributions($project);
        $producedUnits = $this->producedUnitsOf($project);
        $unitPrice = $this->unitPriceForNetMargin($project, $producedUnits);
        $firstSaleUnits = max(1, (int) round($producedUnits * self::FIRST_SALE_SHARE));
        $this->sell($project, $world->character(1), self::COMPLETED_PRODUCT_TYPE_ID, $firstSaleUnits, '-11 days', $unitPrice);
        $this->sell($project, $world->character(1), self::COMPLETED_PRODUCT_TYPE_ID, $producedUnits - $firstSaleUnits, '-10 days', $unitPrice);
        $project->advanceTo(ProjectStatus::InProgress, new \DateTimeImmutable());
        $project->advanceTo(ProjectStatus::Selling, new \DateTimeImmutable());
        $project->advanceTo(ProjectStatus::Completed, new \DateTimeImmutable('-10 days'));
        $this->entityManager->flush();

        return $project;
    }

    private function seedGroupProject(DemoWorld $world): IndustryProject
    {
        $project = $this->createProject($world, self::GROUP_PROJECT_NAME, self::GROUP_PRODUCT_TYPE_ID, runs: 3, meLevel: 10, teLevel: 20, private: false);
        $contributors = [$project->getOwnerParticipant()];
        foreach ($world->participants as $user) {
            $participant = (new IndustryProjectParticipant())
                ->setProject($project)
                ->setUser($user)
                ->setRole(ParticipantRole::Member)
                ->setStatus(ParticipantStatus::Accepted);
            $project->enrol($participant);
            $this->entityManager->persist($participant);
            $contributors[] = $participant;
        }
        $this->entityManager->flush();

        foreach ($this->materialLines($project) as $index => $line) {
            $this->buy($line, $contributors[$index % \count($contributors)], max(1, intdiv($line->getRequiredQuantity() * 3, 4)));
        }
        $this->deriveContributions($project);
        $project->advanceTo(ProjectStatus::InProgress, new \DateTimeImmutable());
        $this->entityManager->flush();

        return $project;
    }

    private function deriveContributions(IndustryProject $project): void
    {
        $this->entityManager->flush();
        foreach ($project->getBomItems() as $line) {
            $this->derivedContributionService->refreshLine($line);
        }
        $this->entityManager->flush();
    }

    private function createProject(DemoWorld $world, string $name, int $typeId, int $runs, int $meLevel, int $teLevel, bool $private = true): IndustryProject
    {
        return $this->projectService->createProject($world->owner, new CreateProjectData(
            name: $name,
            items: [[
                'typeId' => $typeId,
                'typeName' => $this->reference->typeName($typeId),
                'meLevel' => $meLevel,
                'teLevel' => $teLevel,
                'runs' => $runs,
            ]],
            brokerFeePercent: self::BROKER_FEE_PERCENT,
            salesTaxPercent: self::SALES_TAX_PERCENT,
            private: $private,
        ));
    }

    /**
     * @return list<IndustryProjectBomLine>
     */
    private function materialLines(IndustryProject $project): array
    {
        return array_values($project->getBomItems()->filter(static fn (IndustryProjectBomLine $line): bool => !$line->isJob())->toArray());
    }

    /**
     * @return list<IndustryProjectBomLine>
     */
    private function jobLines(IndustryProject $project): array
    {
        return array_values($project->getBomItems()->filter(static fn (IndustryProjectBomLine $line): bool => $line->isManufacturingOrReactionJob())->toArray());
    }

    private function buy(IndustryProjectBomLine $line, IndustryProjectParticipant $buyer, int $quantity): void
    {
        $unitPrice = $line->getEstimatedPrice() ?? $this->reference->jitaPrice($line->getTypeId());
        $purchase = (new IndustryProjectPurchase())
            ->setTypeId($line->getTypeId())
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->setTotalPrice($unitPrice * $quantity)
            ->setSource(self::PURCHASE_SOURCE)
            ->setBuyer($buyer);
        $line->addPurchase($purchase);
        $this->entityManager->persist($purchase);
    }

    private function link(DemoWorld $world, IndustryProjectBomLine $line, int $index, string $status, string $start, string $end): void
    {
        $character = $world->character($index);
        $runs = $line->getRuns() ?? throw new \LogicException(sprintf('The job line of type %d has no run count.', $line->getTypeId()));
        $job = new CachedIndustryJob();
        $job->setCharacter($character)
            ->setJobId($this->nextJobId++)
            ->setActivityId(match ($line->getActivityType()) {
                'manufacturing' => self::ESI_MANUFACTURING_ACTIVITY_ID,
                'reaction' => self::ESI_REACTION_ACTIVITY_ID,
                default => throw new \LogicException(sprintf('No ESI activity for the job line of type %d.', $line->getTypeId())),
            })
            ->setBlueprintTypeId($line->getTypeId())
            ->setProductTypeId($line->getTypeId())
            ->setRuns($runs)
            ->setSuccessfulRuns($status === self::JOB_STATUS_DELIVERED ? $runs : null)
            ->setCost(round($this->reference->jitaPrice($line->getTypeId()) * $line->getRequiredQuantity() * self::JOB_INSTALL_FEE_RATE, 2))
            ->setStatus($status)
            ->setStartDate(new \DateTimeImmutable($start))
            ->setEndDate(new \DateTimeImmutable($end));
        $this->entityManager->persist($job);

        $match = (new IndustryProjectJobMatch())
            ->setBomLine($line)
            ->setEsiJobId($job->getJobId())
            ->setRuns($runs)
            ->setCost($job->getCost())
            ->setStatus($status)
            ->setStartDate($job->getStartDate())
            ->setEndDate($job->getEndDate())
            ->setSuccessfulRuns($job->getSuccessfulRuns())
            ->setCharacterName($character->getName());
        $line->addJobMatch($match);
        $this->entityManager->persist($match);
    }

    private function producedUnitsOf(IndustryProject $project): int
    {
        $producedUnits = array_sum(array_map(
            static fn (IndustryProjectBomLine $line): int => $line->getRequiredQuantity(),
            array_filter($this->jobLines($project), static fn (IndustryProjectBomLine $line): bool => $line->getJobGroup() === self::FINAL_JOB_GROUP),
        ));

        return $producedUnits >= 2 ? $producedUnits : throw new \LogicException(sprintf('The demo project "%s" produces %d unit(s): at least two are needed to split the sales.', $project->getName(), $producedUnits));
    }

    private function unitPriceForNetMargin(IndustryProject $project, int $producedUnits): float
    {
        return $this->totalCostOf($project) / $producedUnits * (1 + self::COMPLETED_PROJECT_NET_MARGIN_PERCENT / self::PERCENT) / $this->keptRatioAfterFees();
    }

    private function unitsToSellForAProfit(IndustryProject $project, int $typeId): int
    {
        return (int) floor($this->totalCostOf($project) / ($this->jitaSalePrice($typeId) * $this->keptRatioAfterFees())) + 1;
    }

    private function totalCostOf(IndustryProject $project): float
    {
        return $this->distributionService->calculateDistribution($project)->totalProjectCost
            ?? throw new \LogicException(sprintf('The cost of the demo project "%s" is unknown.', $project->getName()));
    }

    private function keptRatioAfterFees(): float
    {
        return 1 - (self::BROKER_FEE_PERCENT + self::SALES_TAX_PERCENT) / self::PERCENT;
    }

    private function jitaSalePrice(int $typeId): float
    {
        return $this->reference->jitaPrice($typeId) * self::SALE_PRICE_FACTOR;
    }

    private function sell(IndustryProject $project, Character $seller, int $typeId, int $quantity, string $when, float $unitPrice): void
    {
        $sale = (new IndustryProjectSale())
            ->setProject($project)
            ->setTypeId($typeId)
            ->setTypeName($this->reference->typeName($typeId))
            ->setQuantity($quantity)
            ->setUnitPrice($unitPrice)
            ->setTotalPrice($unitPrice * $quantity)
            ->setVenue(self::SALE_VENUE)
            ->setSoldAt(new \DateTimeImmutable($when))
            ->setRecordedBy($project->getOwner())
            ->setSeller($seller);
        $project->recordSale($sale);
        $this->entityManager->persist($sale);
    }
}
