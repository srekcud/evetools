<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Industry\Domain\Plan;

final readonly class StockNettedLines
{
    public static function none(): self
    {
        return new self();
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    public static function of(array $bomLines, Plan $grossPlan, Plan $nettedPlan): self
    {
        return new self();
    }

    public function runsOf(IndustryProjectBomLine $line): ?int
    {
        return $line->getRuns();
    }

    public function requiredOf(IndustryProjectBomLine $line): int
    {
        return $line->getRequiredQuantity();
    }
}
