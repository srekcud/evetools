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
use App\Service\Industry\IndustryBlacklistService;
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
    private const float JOB_INSTALL_FEE_RATE = 0.02;
    private const string PURCHASE_SOURCE = 'manual';
    private const string SALE_VENUE = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';
    private const string JOB_STATUS_ACTIVE = 'active';
    private const string JOB_STATUS_DELIVERED = 'delivered';
    private const int ESI_MANUFACTURING_ACTIVITY_ID = 1;
    private const int ESI_REACTION_ACTIVITY_ID = 11;
    private const array ACTIVE_JOB_ENDS = ['+3 hours', '+9 hours', '+1 day', '+2 days'];
    private const int ACTIVE_SOLD_QUANTITY = 1;
    private const int COMPLETED_FIRST_SALE_PERCENT = 60;
    private const int PERCENT = 100;
    private const string MANUFACTURING_ACTIVITY = 'manufacturing';
    private const array COMPLETED_BOUGHT_CATEGORY_KEYS = ['advanced_components', 'tools', 'fuel_blocks'];

    private int $nextJobId = DemoCast::FIRST_JOB_ID;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly IndustryProjectService $projectService,
        private readonly DerivedContributionService $derivedContributionService,
        private readonly DemoReference $reference,
        private readonly DemoSellOrders $sellOrders,
        private readonly ProjectDistributionService $distributionService,
    ) {
    }

    public function seed(DemoWorld $world): DemoIndustrySeeded
    {
        $this->nextJobId = DemoCast::FIRST_JOB_ID;
        $this->seedActiveProject($world);
        $completed = $this->seedCompletedProject($world);
        $this->seedGroupProject($world);

        return new DemoIndustrySeeded($this->distributionService->calculateDistribution($completed)->marginPercent);
    }

    private function seedActiveProject(DemoWorld $world): void
    {
        $project = $this->createProject($world, self::ACTIVE_PROJECT_NAME, self::T2_PRODUCT_TYPE_ID, runs: 4, meLevel: 2, teLevel: 4);
        $owner = $project->getOwnerParticipant();

        foreach ($this->materialLines($project) as $index => $line) {
            if ($index % 4 !== 3) {
                $this->buy($line, $owner, $line->getRequiredQuantity());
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
        $this->sell($project, $world->character(0), self::T2_PRODUCT_TYPE_ID, self::ACTIVE_SOLD_QUANTITY, '-1 day');
        $project->advanceTo(ProjectStatus::InProgress, new \DateTimeImmutable());
        $this->entityManager->flush();
        $this->sellOrders->seed($world, self::T2_PRODUCT_TYPE_ID, $this->producedQuantity($project, self::T2_PRODUCT_TYPE_ID) - self::ACTIVE_SOLD_QUANTITY);
    }

    private function seedCompletedProject(DemoWorld $world): IndustryProject
    {
        $project = $this->createProject(
            $world,
            self::COMPLETED_PROJECT_NAME,
            self::COMPLETED_PRODUCT_TYPE_ID,
            runs: 10,
            meLevel: 2,
            teLevel: 4,
            blacklistGroupIds: IndustryBlacklistService::resolveGroupIds([], self::COMPLETED_BOUGHT_CATEGORY_KEYS),
        );
        $owner = $project->getOwnerParticipant();

        foreach ($this->materialLines($project) as $line) {
            $this->buy($line, $owner, $line->getRequiredQuantity());
        }
        foreach ($this->jobLines($project) as $index => $line) {
            $this->link($world, $line, $index, self::JOB_STATUS_DELIVERED, '-16 days', '-12 days');
        }
        $this->deriveContributions($project);
        $produced = $this->producedQuantity($project, self::COMPLETED_PRODUCT_TYPE_ID);
        $firstSale = intdiv($produced * self::COMPLETED_FIRST_SALE_PERCENT, self::PERCENT);
        $this->sell($project, $world->character(1), self::COMPLETED_PRODUCT_TYPE_ID, $firstSale, '-11 days');
        $this->sell($project, $world->character(1), self::COMPLETED_PRODUCT_TYPE_ID, $produced - $firstSale, '-10 days');
        $project->advanceTo(ProjectStatus::InProgress, new \DateTimeImmutable());
        $project->advanceTo(ProjectStatus::Selling, new \DateTimeImmutable());
        $project->advanceTo(ProjectStatus::Completed, new \DateTimeImmutable('-10 days'));
        $this->entityManager->flush();

        return $project;
    }

    private function seedGroupProject(DemoWorld $world): void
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
    }

    private function deriveContributions(IndustryProject $project): void
    {
        $this->entityManager->flush();
        foreach ($project->getBomItems() as $line) {
            $this->derivedContributionService->refreshLine($line);
        }
        $this->entityManager->flush();
    }

    /**
     * @param list<int> $blacklistGroupIds
     */
    private function createProject(DemoWorld $world, string $name, int $typeId, int $runs, int $meLevel, int $teLevel, bool $private = true, array $blacklistGroupIds = []): IndustryProject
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
            blacklistGroupIds: $blacklistGroupIds,
            brokerFeePercent: self::BROKER_FEE_PERCENT,
            salesTaxPercent: self::SALES_TAX_PERCENT,
            private: $private,
        ));
    }

    private function producedQuantity(IndustryProject $project, int $productTypeId): int
    {
        foreach ($project->getBomItems() as $line) {
            if ($line->getTypeId() === $productTypeId && $line->getActivityType() === self::MANUFACTURING_ACTIVITY) {
                return $line->getRequiredQuantity();
            }
        }

        throw new \LogicException(sprintf('The demo project "%s" does not manufacture type %d.', $project->getName(), $productTypeId));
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
                self::MANUFACTURING_ACTIVITY => self::ESI_MANUFACTURING_ACTIVITY_ID,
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

    private function sell(IndustryProject $project, Character $seller, int $typeId, int $quantity, string $when): void
    {
        $unitPrice = $this->reference->jitaPrice($typeId) * self::SALE_PRICE_FACTOR;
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
