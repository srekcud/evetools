<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class SkillGap
{
    public function __construct(
        public int $skillId,
        public int $requiredLevel,
        public ?int $heldLevel,
    ) {
    }

    public function isUnknown(): bool
    {
        return null === $this->heldLevel;
    }
}
