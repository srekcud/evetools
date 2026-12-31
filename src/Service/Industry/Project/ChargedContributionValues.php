<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProjectContribution;
use App\Enum\ContributionType;

final readonly class ChargedContributionValues
{
    /** @var array<string, int> */
    private array $contributedQuantityByLineId;

    /**
     * @param iterable<IndustryProjectContribution> $approvedContributions
     */
    public function __construct(iterable $approvedContributions, private bool $surplusIsStored = false)
    {
        $contributedQuantityByLineId = [];
        foreach ($approvedContributions as $contribution) {
            if (!self::isCappedByRequirement($contribution)) {
                continue;
            }
            $lineId = self::lineIdOf($contribution);
            $contributedQuantityByLineId[$lineId] = ($contributedQuantityByLineId[$lineId] ?? 0) + $contribution->getQuantity();
        }
        $this->contributedQuantityByLineId = $contributedQuantityByLineId;
    }

    public function of(IndustryProjectContribution $contribution): ?float
    {
        $value = $contribution->getEstimatedValue();
        if ($value === null || $this->surplusIsStored || !self::isCappedByRequirement($contribution)) {
            return $value;
        }

        $contributedQuantity = $this->contributedQuantityByLineId[self::lineIdOf($contribution)] ?? 0;
        $requiredQuantity = $contribution->getBomItem()?->getRequiredQuantity() ?? 0;
        if ($contributedQuantity <= $requiredQuantity) {
            return $value;
        }

        return $value * $requiredQuantity / $contributedQuantity;
    }

    private static function isCappedByRequirement(IndustryProjectContribution $contribution): bool
    {
        return $contribution->getBomItem() !== null && $contribution->getType() === ContributionType::Material;
    }

    private static function lineIdOf(IndustryProjectContribution $contribution): string
    {
        return $contribution->getBomItem()?->getId()->toRfc4122() ?? '';
    }
}
