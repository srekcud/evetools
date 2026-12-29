<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProjectStatus;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class ProjectLifecycle
{
    private const array TRANSITIONS = [
        'draft' => [ProjectStatus::Published, ProjectStatus::InProgress],
        'published' => [ProjectStatus::InProgress],
        'in_progress' => [ProjectStatus::Selling],
        'selling' => [ProjectStatus::Completed],
        'completed' => [],
    ];

    private const array PERSONAL_USE_TRANSITIONS = [
        ...self::TRANSITIONS,
        'in_progress' => [ProjectStatus::Completed],
    ];

    public const string SURPLUS_STORING_REFUSAL = 'The surplus can be stored once the project is selling or completed';

    private const array SURPLUS_STORING_STATUSES = [ProjectStatus::Selling, ProjectStatus::Completed];

    private function __construct(
        #[ORM\Column(type: 'string', length: 20, enumType: ProjectStatus::class)]
        private ProjectStatus $status,
        #[ORM\Column(type: 'datetime_immutable', nullable: true)]
        private ?\DateTimeImmutable $completedAt,
        #[ORM\Column(type: 'datetime_immutable', nullable: true)]
        private ?\DateTimeImmutable $surplusStoredAt,
    ) {
    }

    public static function draft(): self
    {
        return new self(ProjectStatus::Draft, null, null);
    }

    public static function reaching(ProjectStatus $status, ?\DateTimeImmutable $completedAt = null): self
    {
        if (null !== $completedAt && ProjectStatus::Completed !== $status) {
            throw new \InvalidArgumentException('A completion date only applies to a completed project.');
        }

        return new self($status, $completedAt, null);
    }

    public function publish(): self
    {
        return $this->transitionedTo(ProjectStatus::Published, false, null);
    }

    public function start(): self
    {
        return $this->transitionedTo(ProjectStatus::InProgress, false, null);
    }

    public function startSelling(): self
    {
        return $this->transitionedTo(ProjectStatus::Selling, false, null);
    }

    public function complete(\DateTimeImmutable $at, bool $personalUse): self
    {
        return $this->transitionedTo(ProjectStatus::Completed, $personalUse, $at);
    }

    public function moveTo(ProjectStatus $target, bool $personalUse, \DateTimeImmutable $at): self
    {
        return $this->transitionedTo($target, $personalUse, $at);
    }

    public function canStoreSurplus(): bool
    {
        return \in_array($this->status, self::SURPLUS_STORING_STATUSES, true);
    }

    public function storingSurplus(\DateTimeImmutable $at): self
    {
        if (!$this->canStoreSurplus()) {
            throw new \DomainException(self::SURPLUS_STORING_REFUSAL);
        }

        if ($this->isSurplusStored()) {
            throw new \DomainException('The surplus is already stored');
        }

        return new self($this->status, $this->completedAt, $at);
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function isCompleted(): bool
    {
        return ProjectStatus::Completed === $this->status;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function isSurplusStored(): bool
    {
        return null !== $this->surplusStoredAt;
    }

    public function getSurplusStoredAt(): ?\DateTimeImmutable
    {
        return $this->surplusStoredAt;
    }

    private function transitionedTo(ProjectStatus $target, bool $personalUse, ?\DateTimeImmutable $at): self
    {
        if (!$this->allows($target, $personalUse)) {
            throw new \DomainException(sprintf('Cannot transition from "%s" to "%s"', $this->status->value, $target->value));
        }

        return new self($target, ProjectStatus::Completed === $target ? $at : $this->completedAt, $this->surplusStoredAt);
    }

    private function allows(ProjectStatus $target, bool $personalUse): bool
    {
        $transitions = $personalUse ? self::PERSONAL_USE_TRANSITIONS : self::TRANSITIONS;

        return \in_array($target, $transitions[$this->status->value], true);
    }
}
