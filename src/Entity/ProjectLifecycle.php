<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProjectStatus;

final class ProjectLifecycle
{
    private function __construct()
    {
    }

    public static function draft(): self
    {
        return new self();
    }

    public static function reaching(ProjectStatus $status, ?\DateTimeImmutable $completedAt = null): self
    {
        return new self();
    }

    public function publish(): self
    {
        return $this;
    }

    public function start(): self
    {
        return $this;
    }

    public function startSelling(): self
    {
        return $this;
    }

    public function complete(\DateTimeImmutable $at, bool $personalUse): self
    {
        return $this;
    }

    public function moveTo(ProjectStatus $target, bool $personalUse, \DateTimeImmutable $at): self
    {
        return $this;
    }

    public function canStoreSurplus(): bool
    {
        return false;
    }

    public function storingSurplus(\DateTimeImmutable $at): self
    {
        return $this;
    }

    public function getStatus(): ProjectStatus
    {
        return ProjectStatus::Draft;
    }

    public function isCompleted(): bool
    {
        return false;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return null;
    }

    public function isSurplusStored(): bool
    {
        return false;
    }

    public function getSurplusStoredAt(): ?\DateTimeImmutable
    {
        return null;
    }
}
