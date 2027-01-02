<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributionStatus;
use App\Enum\MineralPlan;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\PlanStatus;
use App\Enum\ProjectStatus;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Repository\IndustryProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: IndustryProjectRepository::class)]
#[ORM\Table(name: 'industry_projects')]
#[ORM\Index(columns: ['owner_id'])]
#[ORM\Index(columns: ['status'])]
class IndustryProject
{
    public const float DEFAULT_MINIMUM_OUTSIDE_SAVING = 500000.0;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Embedded(class: ProjectIdentity::class, columnPrefix: false)]
    private ProjectIdentity $identity;

    #[ORM\Embedded(class: ProjectUsage::class, columnPrefix: false)]
    private ProjectUsage $usage;

    #[ORM\ManyToOne(targetEntity: IndustryProjectTemplate::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?IndustryProjectTemplate $template = null;

    #[ORM\Embedded(class: ProjectLifecycle::class, columnPrefix: false)]
    private ProjectLifecycle $lifecycle;

    #[ORM\Embedded(class: ProjectPlanComputation::class, columnPrefix: false)]
    private ProjectPlanComputation $planComputation;

    #[ORM\Embedded(class: ProjectSaleSettings::class, columnPrefix: false)]
    private ProjectSaleSettings $saleSettings;

    #[ORM\Embedded(class: ProjectProductionSettings::class, columnPrefix: false)]
    private ProjectProductionSettings $productionSettings;

    #[ORM\Column(type: 'string', length: 10, unique: true)]
    private string $shortLinkCode;

    #[ORM\ManyToOne(targetEntity: Character::class)]
    #[ORM\JoinColumn(name: 'invention_inventor_id', nullable: true, onDelete: 'SET NULL')]
    private ?Character $inventionInventor = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $mineralPlan = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $surplusStoredBy = null;

    /** @var Collection<int, IndustryProjectProduct> */
    #[ORM\OneToMany(targetEntity: IndustryProjectProduct::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $items;

    /** @var Collection<int, IndustryProjectParticipant> */
    #[ORM\OneToMany(targetEntity: IndustryProjectParticipant::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $members;

    /** @var Collection<int, IndustryProjectContainer> */
    #[ORM\OneToMany(targetEntity: IndustryProjectContainer::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $containers;

    /** @var Collection<int, IndustryProjectBomLine> */
    #[ORM\OneToMany(targetEntity: IndustryProjectBomLine::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $bomItems;

    /** @var Collection<int, IndustryProjectContribution> */
    #[ORM\OneToMany(targetEntity: IndustryProjectContribution::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $contributions;

    /** @var Collection<int, IndustryProjectSale> */
    #[ORM\OneToMany(targetEntity: IndustryProjectSale::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $sales;

    /** @var Collection<int, IndustryProjectDeclaredBlueprintCopy> */
    #[ORM\OneToMany(targetEntity: IndustryProjectDeclaredBlueprintCopy::class, mappedBy: 'project', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $declaredBlueprintCopies;

    public function __construct(User $owner, ?IndustryProjectTemplate $template = null)
    {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->template = $template;
        $this->createdAt = new \DateTimeImmutable();
        $this->shortLinkCode = self::generateShortLinkCode();
        $this->identity = ProjectIdentity::unnamed();
        $this->usage = ProjectUsage::privateProject();
        $this->lifecycle = ProjectLifecycle::draft();
        $this->planComputation = ProjectPlanComputation::ready();
        $this->saleSettings = ProjectSaleSettings::unset();
        $this->productionSettings = ProjectProductionSettings::defaults();
        $this->items = new ArrayCollection();
        $this->members = new ArrayCollection();
        $this->containers = new ArrayCollection();
        $this->bomItems = new ArrayCollection();
        $this->contributions = new ArrayCollection();
        $this->sales = new ArrayCollection();
        $this->declaredBlueprintCopies = new ArrayCollection();
    }

    private static function generateShortLinkCode(): string
    {
        return substr(bin2hex(random_bytes(5)), 0, 10);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function isPersonalUse(): bool
    {
        return $this->usage->isPersonalUse();
    }

    public function getSellStructureId(): ?int
    {
        return $this->saleSettings->getSellStructureId();
    }

    public function getSellStructureName(): ?string
    {
        return $this->saleSettings->getSellStructureName();
    }

    public function getMineralPlan(): MineralPlan
    {
        return null === $this->mineralPlan ? MineralPlan::Minerals : MineralPlan::from($this->mineralPlan);
    }

    public function chooseMineralPlan(MineralPlan $mineralPlan): static
    {
        if ($this->lifecycle->isCompleted()) {
            throw new \DomainException('The project is completed, the plan of its minerals can no longer be chosen');
        }

        $this->mineralPlan = $mineralPlan->value;

        return $this;
    }

    public function getTemplate(): ?IndustryProjectTemplate
    {
        return $this->template;
    }

    public function isSoloProjectOf(User $user): bool
    {
        if ($this->owner !== $user) {
            return false;
        }

        foreach ($this->members as $member) {
            if ($member->getStatus() === ParticipantStatus::Accepted && $member->getUser() !== $user) {
                return false;
            }
        }

        return true;
    }

    public function hasUnclaimedStock(): bool
    {
        return !$this->isSoloProjectOf($this->owner);
    }

    public function isSoleReviewingOwner(User $user): bool
    {
        if ($this->owner !== $user) {
            return false;
        }

        foreach ($this->members as $member) {
            $canReview = $member->getStatus() === ParticipantStatus::Accepted
                && \in_array($member->getRole(), [ParticipantRole::Owner, ParticipantRole::Admin], true);
            if ($canReview && $member->getUser() !== $user) {
                return false;
            }
        }

        return true;
    }

    public function canReviewContribution(IndustryProjectContribution $contribution, User $reviewer): bool
    {
        return $contribution->getMember()->getUser() !== $reviewer || $this->isSoleReviewingOwner($reviewer);
    }

    public function pendingContributionCountReviewableBy(User $reviewer): int
    {
        return $this->contributions->filter(
            fn (IndustryProjectContribution $contribution): bool => $contribution->getStatus() === ContributionStatus::Pending
                && 0 === $contribution->getAwaitingQuantity()
                && $this->canReviewContribution($contribution, $reviewer),
        )->count();
    }

    public function isAcceptedMember(User $user): bool
    {
        if ($this->owner === $user) {
            return true;
        }

        return $this->members->exists(
            static fn (int $key, IndustryProjectParticipant $member): bool => $member->getUser() === $user
                && $member->getStatus() === ParticipantStatus::Accepted,
        );
    }

    /**
     * @return list<User> the owner first, then the accepted participants in the order they joined
     */
    public function acceptedUsers(): array
    {
        $users = [$this->owner];
        foreach ($this->members as $member) {
            $participant = $member->getUser();
            if (ParticipantStatus::Accepted === $member->getStatus() && null !== $participant && !\in_array($participant, $users, true)) {
                $users[] = $participant;
            }
        }

        return $users;
    }

    public function isManagedBy(User $user): bool
    {
        if ($this->owner === $user) {
            return true;
        }

        return $this->members->exists(
            static fn (int $key, IndustryProjectParticipant $member): bool => $member->getUser() === $user
                && $member->getStatus() === ParticipantStatus::Accepted
                && \in_array($member->getRole(), [ParticipantRole::Owner, ParticipantRole::Admin], true),
        );
    }

    public function pendingJoinRequestCount(): int
    {
        return $this->members->filter(
            static fn (IndustryProjectParticipant $member): bool => $member->getStatus() === ParticipantStatus::Pending,
        )->count();
    }

    public function transferOwnershipTo(IndustryProjectParticipant $member): void
    {
        $newOwner = $member->getUser();
        if ($member->getProject() !== $this || $newOwner === null) {
            throw new \DomainException('Ownership can only be transferred to a member of the project with an account.');
        }

        $member->setRole(ParticipantRole::Owner);
        $this->owner = $newOwner;

        foreach ($this->bomItems as $bomLine) {
            $bomLine->getJobMatches()->clear();
            $bomLine->getPurchases()->clear();
        }
    }

    public function getName(): ?string
    {
        return $this->identity->getName();
    }

    public function getDisplayName(): ?string
    {
        $name = $this->identity->getName();
        if (null !== $name && '' !== trim($name)) {
            return $name;
        }

        $runsByType = [];
        $typeNames = [];
        foreach ($this->items as $item) {
            $runsByType[$item->getTypeId()] = ($runsByType[$item->getTypeId()] ?? 0) + $item->getRuns();
            $typeNames[$item->getTypeId()] ??= $item->getTypeName();
        }

        if ([] === $runsByType) {
            return null;
        }

        $firstTypeId = array_key_first($runsByType);
        $label = sprintf('%sx %s', number_format($runsByType[$firstTypeId]), $typeNames[$firstTypeId]);
        $otherTypeCount = \count($runsByType) - 1;

        return 0 === $otherTypeCount ? $label : sprintf('%s +%d', $label, $otherTypeCount);
    }

    public function getPlanStatus(): PlanStatus
    {
        return $this->planComputation->getStatus();
    }

    public function getPlanError(): ?string
    {
        return $this->planComputation->getError();
    }

    public function isPlanComputing(): bool
    {
        return $this->planComputation->isComputing();
    }

    public function isAwaitingPlanComputation(string $requestId): bool
    {
        return $this->planComputation->isAwaiting($requestId);
    }

    /**
     * @return array<string, string|null>
     */
    public function getPendingPlanWorkStations(): array
    {
        return $this->planComputation->getPendingWorkStations();
    }

    /**
     * @return int[]|null
     */
    public function getPendingPlanBlacklistTypeIds(): ?array
    {
        return $this->planComputation->getPendingBlacklistTypeIds();
    }

    /**
     * @return array<int|string, string>
     */
    public function getPendingPlanMarkets(): array
    {
        return $this->planComputation->getPendingMarkets();
    }

    /**
     * @param array<string, string|null> $workStations
     * @param int[]|null $blacklistTypeIds
     * @param array<int|string, string> $markets
     */
    public function requestPlanComputation(string $requestId, array $workStations, ?array $blacklistTypeIds, array $markets): static
    {
        $this->planComputation = $this->planComputation->requestedWith($requestId, $workStations, $blacklistTypeIds, $markets);

        return $this;
    }

    public function markPlanReady(): static
    {
        $this->planComputation = ProjectPlanComputation::ready();

        return $this;
    }

    public function failPlanComputation(?string $error): static
    {
        $this->planComputation = $this->planComputation->failed($error);

        return $this;
    }

    public function getStatus(): ProjectStatus
    {
        return $this->lifecycle->getStatus();
    }

    public function isCompleted(): bool
    {
        return $this->lifecycle->isCompleted();
    }

    public function getLifecycle(): ProjectLifecycle
    {
        return $this->lifecycle;
    }

    public function advanceTo(ProjectStatus $target, \DateTimeImmutable $at): static
    {
        $this->lifecycle = $this->lifecycle->moveTo($target, $this->usage->isPersonalUse(), $at);

        return $this;
    }

    public function changeLifecycle(ProjectLifecycle $lifecycle): static
    {
        $this->lifecycle = $lifecycle;

        return $this;
    }

    public function getIdentity(): ProjectIdentity
    {
        return $this->identity;
    }

    public function getUsage(): ProjectUsage
    {
        return $this->usage;
    }

    public function rename(?string $name): static
    {
        $this->identity = $this->identity->renamed($name);

        return $this;
    }

    public function writeNotes(?string $notes): static
    {
        $this->identity = $this->identity->withNotes($notes);

        return $this;
    }

    public function makePrivate(): static
    {
        $this->usage = $this->usage->madePrivate();

        return $this;
    }

    public function share(): static
    {
        $this->usage = $this->usage->shared();

        return $this;
    }

    public function intendForPersonalUse(): static
    {
        if (ProjectStatus::Draft !== $this->lifecycle->getStatus()) {
            throw new \DomainException('Personal use is chosen when the project is created');
        }

        $this->usage = $this->usage->forPersonalUse();

        return $this;
    }

    public function changeIdentity(ProjectIdentity $identity): static
    {
        $this->identity = $identity;

        return $this;
    }

    public function changeUsage(ProjectUsage $usage): static
    {
        $this->usage = $usage;

        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->usage->isPrivate();
    }

    public function isAcceptsOutsideFavoriteSystem(): bool
    {
        return $this->productionSettings->isAcceptsOutsideFavoriteSystem();
    }

    /**
     * @return array<string, array{structureId: string, recommendedStructureId: string|null}>
     */
    public function getWorkStations(): array
    {
        return $this->productionSettings->getWorkStations();
    }

    public function getInventionInventor(): ?Character
    {
        return $this->inventionInventor;
    }

    public function chooseInventionInventor(?Character $inventionInventor): static
    {
        $this->inventionInventor = $inventionInventor;

        return $this;
    }

    public function isExcludesInvention(): bool
    {
        return $this->productionSettings->isExcludesInvention();
    }

    /**
     * @return list<int>|null
     */
    public function getProducerCharacterIds(): ?array
    {
        return $this->productionSettings->getProducerCharacterIds();
    }

    public function getMinimumOutsideSaving(): float
    {
        return $this->productionSettings->getMinimumOutsideSaving();
    }

    public function isFixedRuns(): bool
    {
        return $this->productionSettings->isFixedRuns();
    }

    public function getMaxJobDurationDays(): ?float
    {
        return $this->productionSettings->getMaxJobDurationDays();
    }

    public function getRawMaterialSafetyMargin(): ?RawMaterialSafetyMargin
    {
        return $this->productionSettings->getRawMaterialSafetyMargin();
    }

    public function applyRawMaterialSafetyMargin(RawMaterialSafetyMargin $margin): void
    {
        foreach ($this->bomItems as $line) {
            $line->applyRawMaterialSafetyMargin($margin);
        }
    }

    public function getSaleSettings(): ProjectSaleSettings
    {
        return $this->saleSettings;
    }

    public function changeSaleSettings(ProjectSaleSettings $saleSettings): static
    {
        $this->saleSettings = $saleSettings;

        return $this;
    }

    public function getProductionSettings(): ProjectProductionSettings
    {
        return $this->productionSettings;
    }

    public function changeProductionSettings(ProjectProductionSettings $productionSettings): static
    {
        $this->productionSettings = $productionSettings;

        return $this;
    }

    public function getShortLinkCode(): string
    {
        return $this->shortLinkCode;
    }

    /** @return Collection<int, IndustryProjectContainer> */
    public function getContainers(): Collection
    {
        return $this->containers;
    }

    /** @return list<string> */
    public function getContainerNames(): array
    {
        $namesByKey = [];
        foreach ($this->containers as $container) {
            $namesByKey[IndustryProjectContainer::keyOf($container->getName())] ??= $container->getName();
        }

        return array_values($namesByKey);
    }

    public function placeContainerAt(string $name, int $locationId): IndustryProjectContainer
    {
        foreach ($this->containers as $existingContainer) {
            if ($existingContainer->getLocationId() === $locationId) {
                throw new \DomainException('The project already has a container at this location');
            }
        }

        $container = (new IndustryProjectContainer($this, $name))->locateAt($locationId);
        $this->containers->add($container);

        return $container;
    }

    /** @param list<string> $containerNames */
    public function declareContainers(array $containerNames): static
    {
        $wantedNamesByKey = [];
        foreach ($containerNames as $containerName) {
            $trimmedName = trim($containerName);
            $key = IndustryProjectContainer::keyOf($trimmedName);
            if ('' !== $key && !isset($wantedNamesByKey[$key])) {
                $wantedNamesByKey[$key] = $trimmedName;
            }
        }

        $keptKeys = [];
        foreach ($this->containers->toArray() as $container) {
            $key = IndustryProjectContainer::keyOf($container->getName());
            if (isset($wantedNamesByKey[$key]) && $wantedNamesByKey[$key] === $container->getName()) {
                $keptKeys[$key] = true;
            } else {
                $this->containers->removeElement($container);
            }
        }

        foreach ($wantedNamesByKey as $key => $name) {
            if (!isset($keptKeys[$key])) {
                $this->containers->add(new IndustryProjectContainer($this, $name));
            }
        }

        return $this;
    }

    /** @return array<string, int|float>|null */
    public function getLineRentalRatesOverride(): ?array
    {
        return $this->productionSettings->getLineRentalRatesOverride();
    }

    /** @return int[] */
    public function getBlacklistGroupIds(): array
    {
        return $this->productionSettings->getBlacklistGroupIds();
    }

    /** @return int[] */
    public function getBlacklistTypeIds(): array
    {
        return $this->productionSettings->getBlacklistTypeIds();
    }

    public function getBrokerFeePercent(): ?float
    {
        return $this->saleSettings->getBrokerFeePercent();
    }

    public function getSalesTaxPercent(): ?float
    {
        return $this->saleSettings->getSalesTaxPercent();
    }

    public function getNotes(): ?string
    {
        return $this->identity->getNotes();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function markUpdated(\DateTimeImmutable $at): static
    {
        if ($at < $this->createdAt) {
            throw new \DomainException('The project cannot be updated before it was created');
        }

        $this->updatedAt = $at;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->lifecycle->getCompletedAt();
    }

    public function getSurplusStoredAt(): ?\DateTimeImmutable
    {
        return $this->lifecycle->getSurplusStoredAt();
    }

    public function getSurplusStoredBy(): ?User
    {
        return $this->surplusStoredBy;
    }

    public function markSurplusStored(User $user, \DateTimeImmutable $storedAt): static
    {
        $this->lifecycle = $this->lifecycle->storingSurplus($storedAt);
        $this->surplusStoredBy = $user;

        return $this;
    }

    /** @return Collection<int, IndustryProjectProduct> */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function getItemTypeName(int $typeId): ?string
    {
        foreach ($this->items as $item) {
            if ($item->getTypeId() === $typeId) {
                return $item->getTypeName();
            }
        }

        return null;
    }

    public function addProduct(IndustryProjectProduct $item): static
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setProject($this);
        }
        return $this;
    }

    /** @return Collection<int, IndustryProjectParticipant> */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function getOwnerParticipant(): IndustryProjectParticipant
    {
        foreach ($this->members as $member) {
            if ($member->getUser() === $this->owner) {
                return $member;
            }
        }

        throw new \LogicException(sprintf('Project %s has no participant for its owner.', $this->id->toRfc4122()));
    }

    public function enrolOwner(): static
    {
        return $this->enrol(
            (new IndustryProjectParticipant())
                ->setUser($this->owner)
                ->setRole(ParticipantRole::Owner)
                ->setStatus(ParticipantStatus::Accepted),
        );
    }

    public function enrol(IndustryProjectParticipant $member): static
    {
        if ($this->members->contains($member)) {
            return $this;
        }

        $user = $member->getUser();
        if (null !== $user) {
            foreach ($this->members as $existingMember) {
                if ($existingMember->getUser() === $user) {
                    throw new \DomainException('The user already takes part in the project');
                }
            }
        }

        $this->members->add($member);
        $member->setProject($this);

        return $this;
    }

    /** @return Collection<int, IndustryProjectBomLine> */
    public function getBomItems(): Collection
    {
        return $this->bomItems;
    }

    public function addBomLine(IndustryProjectBomLine $bomItem): static
    {
        if (!$this->bomItems->contains($bomItem)) {
            $this->bomItems->add($bomItem);
            $bomItem->setProject($this);
        }
        return $this;
    }

    public function dropBomLine(IndustryProjectBomLine $bomItem): static
    {
        $this->bomItems->removeElement($bomItem);

        return $this;
    }

    /** @return Collection<int, IndustryProjectDeclaredBlueprintCopy> */
    public function getDeclaredBlueprintCopies(): Collection
    {
        return $this->declaredBlueprintCopies;
    }

    /** @param list<IndustryProjectDeclaredBlueprintCopy> $declaredBlueprintCopies */
    public function replaceDeclaredBlueprintCopies(array $declaredBlueprintCopies): static
    {
        $existingByProductTypeId = [];
        foreach ($this->declaredBlueprintCopies as $existingCopy) {
            $existingByProductTypeId[$existingCopy->getProductTypeId()] = $existingCopy;
        }

        $retainedCopies = [];
        foreach ($declaredBlueprintCopies as $declaredBlueprintCopy) {
            $existingCopy = $existingByProductTypeId[$declaredBlueprintCopy->getProductTypeId()] ?? null;
            if (null !== $existingCopy && $existingCopy !== $declaredBlueprintCopy) {
                $retainedCopies[] = $existingCopy->setRuns($declaredBlueprintCopy->getRuns());
            } else {
                $retainedCopies[] = $declaredBlueprintCopy;
            }
        }

        $this->declaredBlueprintCopies->clear();
        foreach ($retainedCopies as $retainedCopy) {
            $this->declaredBlueprintCopies->add($retainedCopy->setProject($this));
        }

        return $this;
    }

    /** @return array<int, int> */
    public function declaredRunsByProductTypeId(): array
    {
        $runsByProductTypeId = [];
        foreach ($this->declaredBlueprintCopies as $declaredBlueprintCopy) {
            $runsByProductTypeId[$declaredBlueprintCopy->getProductTypeId()] = $declaredBlueprintCopy->getRuns();
        }

        return $runsByProductTypeId;
    }

    /** @return array<int, int> */
    public function inventionDecryptorsByProductTypeId(): array
    {
        $decryptorByProductTypeId = [];
        foreach ($this->items as $item) {
            $decryptorTypeId = $item->getInventionDecryptorTypeId();
            if (null !== $decryptorTypeId) {
                $decryptorByProductTypeId[$item->getTypeId()] = $decryptorTypeId;
            }
        }

        return $decryptorByProductTypeId;
    }

    /** @return array<int, int> */
    public function inventionSourcesByProductTypeId(): array
    {
        $sourceByProductTypeId = [];
        foreach ($this->items as $item) {
            $sourceTypeId = $item->getInventionSourceTypeId();
            if (null !== $sourceTypeId) {
                $sourceByProductTypeId[$item->getTypeId()] = $sourceTypeId;
            }
        }

        return $sourceByProductTypeId;
    }

    /** @return Collection<int, IndustryProjectContribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    public function receiveContribution(IndustryProjectContribution $contribution): static
    {
        if (!$this->contributions->contains($contribution)) {
            $this->contributions->add($contribution);
            $contribution->setProject($this);
        }
        return $this;
    }

    /** @return Collection<int, IndustryProjectSale> */
    public function getSales(): Collection
    {
        return $this->sales;
    }

    public function recordSale(IndustryProjectSale $sale): static
    {
        if (!$this->sales->contains($sale)) {
            $this->sales->add($sale);
            $sale->setProject($this);
        }
        return $this;
    }
}
