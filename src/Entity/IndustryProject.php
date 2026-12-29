<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributionStatus;
use App\Enum\MineralPlan;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\PlanStatus;
use App\Enum\ProjectStatus;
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

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $name = null;

    #[ORM\ManyToOne(targetEntity: IndustryProjectTemplate::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?IndustryProjectTemplate $template = null;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectStatus::class)]
    private ProjectStatus $status = ProjectStatus::Draft;

    #[ORM\Column(type: 'string', length: 20, enumType: PlanStatus::class, options: ['default' => PlanStatus::Ready->value])]
    private PlanStatus $planStatus = PlanStatus::Ready;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $planError = null;

    /** @var array{requestId: string, workStations: array<string, string|null>, blacklistTypeIds: int[]|null, markets: array<int|string, string>}|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $pendingPlan = null;

    #[ORM\Column(type: 'string', length: 10, unique: true)]
    private string $shortLinkCode;

    /** @var array<string, int>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $lineRentalRatesOverride = null;

    /** @var int[] */
    #[ORM\Column(type: 'json')]
    private array $blacklistGroupIds = [];

    /** @var int[] */
    #[ORM\Column(type: 'json')]
    private array $blacklistTypeIds = [];

    #[ORM\Column(type: 'float', nullable: true)]
    private ?float $brokerFeePercent = null;

    #[ORM\Column(type: 'float', nullable: true)]
    private ?float $salesTaxPercent = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $acceptsOutsideFavoriteSystem = false;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $excludesInvention = false;

    #[ORM\ManyToOne(targetEntity: Character::class)]
    #[ORM\JoinColumn(name: 'invention_inventor_id', nullable: true, onDelete: 'SET NULL')]
    private ?Character $inventionInventor = null;

    /** @var list<int>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $producerCharacterIds = null;

    /** @var array<string, array{structureId: string, recommendedStructureId: string|null}>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $workStations = null;

    #[ORM\Column(type: 'float', options: ['default' => self::DEFAULT_MINIMUM_OUTSIDE_SAVING])]
    private float $minimumOutsideSaving = self::DEFAULT_MINIMUM_OUTSIDE_SAVING;

    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?int $sellStructureId = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $sellStructureName = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $mineralPlan = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private bool $private = true;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $personalUse = false;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $surplusStoredAt = null;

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

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->shortLinkCode = self::generateShortLinkCode();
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

    public function setOwner(User $owner): static
    {
        $this->owner = $owner;
        return $this;
    }

    public function isPersonalUse(): bool
    {
        return $this->personalUse;
    }

    public function setPersonalUse(bool $personalUse): static
    {
        $this->personalUse = $personalUse;

        return $this;
    }

    public function getSellStructureId(): ?int
    {
        return $this->sellStructureId;
    }

    public function getSellStructureName(): ?string
    {
        return $this->sellStructureName;
    }

    public function getMineralPlan(): MineralPlan
    {
        return null === $this->mineralPlan ? MineralPlan::Minerals : MineralPlan::from($this->mineralPlan);
    }

    public function setMineralPlan(MineralPlan $mineralPlan): static
    {
        $this->mineralPlan = $mineralPlan->value;

        return $this;
    }

    public function setSellStructure(?int $id, ?string $name): static
    {
        $this->sellStructureId = $id;
        $this->sellStructureName = $name;

        return $this;
    }

    public function getTemplate(): ?IndustryProjectTemplate
    {
        return $this->template;
    }

    public function setTemplate(?IndustryProjectTemplate $template): static
    {
        $this->template = $template;
        return $this;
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
        return $this->name;
    }

    public function getDisplayName(): ?string
    {
        if (null !== $this->name && '' !== trim($this->name)) {
            return $this->name;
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

    public function setName(?string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getPlanStatus(): PlanStatus
    {
        return $this->planStatus;
    }

    public function getPlanError(): ?string
    {
        return $this->planError;
    }

    public function isPlanComputing(): bool
    {
        return PlanStatus::Computing === $this->planStatus;
    }

    public function isAwaitingPlanComputation(string $requestId): bool
    {
        return $this->isPlanComputing() && ($this->pendingPlan['requestId'] ?? null) === $requestId;
    }

    /**
     * @return array<string, string|null>
     */
    public function getPendingPlanWorkStations(): array
    {
        return $this->pendingPlan['workStations'] ?? [];
    }

    /**
     * @return int[]|null
     */
    public function getPendingPlanBlacklistTypeIds(): ?array
    {
        return $this->pendingPlan['blacklistTypeIds'] ?? null;
    }

    /**
     * @return array<int|string, string>
     */
    public function getPendingPlanMarkets(): array
    {
        return $this->pendingPlan['markets'] ?? [];
    }

    /**
     * @param array<string, string|null> $workStations
     * @param int[]|null $blacklistTypeIds
     * @param array<int|string, string> $markets
     */
    public function requestPlanComputation(string $requestId, array $workStations, ?array $blacklistTypeIds, array $markets): static
    {
        $this->pendingPlan = [
            'requestId' => $requestId,
            'workStations' => array_replace($this->getPendingPlanWorkStations(), $workStations),
            'blacklistTypeIds' => $blacklistTypeIds ?? $this->getPendingPlanBlacklistTypeIds(),
            'markets' => array_replace($this->getPendingPlanMarkets(), $markets),
        ];
        $this->planStatus = PlanStatus::Computing;
        $this->planError = null;

        return $this;
    }

    public function markPlanReady(): static
    {
        $this->planStatus = PlanStatus::Ready;
        $this->planError = null;
        $this->pendingPlan = null;

        return $this;
    }

    public function failPlanComputation(?string $error): static
    {
        $this->planStatus = PlanStatus::Failed;
        $this->planError = $error;
        $this->pendingPlan = null;

        return $this;
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function setStatus(ProjectStatus $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function isCompleted(): bool
    {
        return $this->status === ProjectStatus::Completed;
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }

    public function setPrivate(bool $private): static
    {
        $this->private = $private;
        return $this;
    }

    public function isAcceptsOutsideFavoriteSystem(): bool
    {
        return $this->acceptsOutsideFavoriteSystem;
    }

    public function setAcceptsOutsideFavoriteSystem(bool $acceptsOutsideFavoriteSystem): static
    {
        $this->acceptsOutsideFavoriteSystem = $acceptsOutsideFavoriteSystem;
        return $this;
    }

    /**
     * @return array<string, array{structureId: string, recommendedStructureId: string|null}>
     */
    public function getWorkStations(): array
    {
        return $this->workStations ?? [];
    }

    /**
     * @param array<string, array{structureId: string, recommendedStructureId: string|null}> $workStations
     */
    public function setWorkStations(array $workStations): static
    {
        $this->workStations = [] === $workStations ? null : $workStations;
        return $this;
    }

    public function getInventionInventor(): ?Character
    {
        return $this->inventionInventor;
    }

    public function setInventionInventor(?Character $inventionInventor): static
    {
        $this->inventionInventor = $inventionInventor;

        return $this;
    }

    public function isExcludesInvention(): bool
    {
        return $this->excludesInvention;
    }

    public function setExcludesInvention(bool $excludesInvention): static
    {
        $this->excludesInvention = $excludesInvention;
        return $this;
    }

    /**
     * @return list<int>|null
     */
    public function getProducerCharacterIds(): ?array
    {
        return $this->producerCharacterIds;
    }

    /**
     * @param list<int>|null $producerCharacterIds
     */
    public function setProducerCharacterIds(?array $producerCharacterIds): static
    {
        $this->producerCharacterIds = $producerCharacterIds;
        return $this;
    }

    public function getMinimumOutsideSaving(): float
    {
        return $this->minimumOutsideSaving;
    }

    public function setMinimumOutsideSaving(float $minimumOutsideSaving): static
    {
        $this->minimumOutsideSaving = $minimumOutsideSaving;
        return $this;
    }

    public function getSaleSettings(): ProjectSaleSettings
    {
        return ProjectSaleSettings::unset();
    }

    public function changeSaleSettings(ProjectSaleSettings $saleSettings): static
    {
        return $this;
    }

    public function getProductionSettings(): ProjectProductionSettings
    {
        return ProjectProductionSettings::defaults();
    }

    public function changeProductionSettings(ProjectProductionSettings $productionSettings): static
    {
        return $this;
    }

    public function getShortLinkCode(): string
    {
        return $this->shortLinkCode;
    }

    public function setShortLinkCode(string $shortLinkCode): static
    {
        $this->shortLinkCode = $shortLinkCode;
        return $this;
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

    public function addContainerAt(string $name, int $locationId): IndustryProjectContainer
    {
        $container = (new IndustryProjectContainer($this, $name))->locateAt($locationId);
        $this->containers->add($container);

        return $container;
    }

    /** @param list<string> $containerNames */
    public function setContainerNames(array $containerNames): static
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

    /** @return array<string, int>|null */
    public function getLineRentalRatesOverride(): ?array
    {
        return $this->lineRentalRatesOverride;
    }

    /** @param array<string, int>|null $rates */
    public function setLineRentalRatesOverride(?array $rates): static
    {
        $this->lineRentalRatesOverride = $rates;
        return $this;
    }

    /** @return int[] */
    public function getBlacklistGroupIds(): array
    {
        return $this->blacklistGroupIds;
    }

    /** @param int[] $ids */
    public function setBlacklistGroupIds(array $ids): static
    {
        $this->blacklistGroupIds = $ids;
        return $this;
    }

    /** @return int[] */
    public function getBlacklistTypeIds(): array
    {
        return $this->blacklistTypeIds;
    }

    /** @param int[] $ids */
    public function setBlacklistTypeIds(array $ids): static
    {
        $this->blacklistTypeIds = $ids;
        return $this;
    }

    public function getBrokerFeePercent(): ?float
    {
        return $this->brokerFeePercent;
    }

    public function setBrokerFeePercent(?float $brokerFeePercent): static
    {
        $this->brokerFeePercent = $brokerFeePercent;
        return $this;
    }

    public function getSalesTaxPercent(): ?float
    {
        return $this->salesTaxPercent;
    }

    public function setSalesTaxPercent(?float $salesTaxPercent): static
    {
        $this->salesTaxPercent = $salesTaxPercent;
        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;
        return $this;
    }

    public function getSurplusStoredAt(): ?\DateTimeImmutable
    {
        return $this->surplusStoredAt;
    }

    public function getSurplusStoredBy(): ?User
    {
        return $this->surplusStoredBy;
    }

    public function markSurplusStored(User $user, \DateTimeImmutable $storedAt): static
    {
        $this->surplusStoredBy = $user;
        $this->surplusStoredAt = $storedAt;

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

    public function addItem(IndustryProjectProduct $item): static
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
        return $this->addMember(
            (new IndustryProjectParticipant())
                ->setUser($this->owner)
                ->setRole(ParticipantRole::Owner)
                ->setStatus(ParticipantStatus::Accepted),
        );
    }

    public function addMember(IndustryProjectParticipant $member): static
    {
        if (!$this->members->contains($member)) {
            $this->members->add($member);
            $member->setProject($this);
        }
        return $this;
    }

    /** @return Collection<int, IndustryProjectBomLine> */
    public function getBomItems(): Collection
    {
        return $this->bomItems;
    }

    public function addBomItem(IndustryProjectBomLine $bomItem): static
    {
        if (!$this->bomItems->contains($bomItem)) {
            $this->bomItems->add($bomItem);
            $bomItem->setProject($this);
        }
        return $this;
    }

    public function removeBomItem(IndustryProjectBomLine $bomItem): static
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

    public function addContribution(IndustryProjectContribution $contribution): static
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

    public function addSale(IndustryProjectSale $sale): static
    {
        if (!$this->sales->contains($sale)) {
            $this->sales->add($sale);
            $sale->setProject($this);
        }
        return $this;
    }
}
