<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class SkillCoverage
{
    /**
     * @param list<SkillGap> $gaps
     */
    public function __construct(public array $gaps)
    {
    }

    public function isCovered(): bool
    {
        return [] === $this->gaps;
    }

    public function knownMissingCount(): int
    {
        return \count(array_filter($this->gaps, static fn (SkillGap $gap): bool => !$gap->isUnknown()));
    }

    public function unknownCount(): int
    {
        return \count(array_filter($this->gaps, static fn (SkillGap $gap): bool => $gap->isUnknown()));
    }
}
