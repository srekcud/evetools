<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Enum\ProjectStatus;

final readonly class UnclaimedStock
{
    public static function quantityOf(?int $containerQuantity, int $requiredQuantity, int $claimedQuantity, int $producedQuantity = 0): ?int
    {
        if (null === $containerQuantity) {
            return null;
        }

        return max(0, min($containerQuantity, $requiredQuantity) - $claimedQuantity - $producedQuantity);
    }

    public static function producedByLinkedJobsOf(IndustryProjectBomLine $line): int
    {
        $countedRuns = $line->isComponentJob() ? $line->getCountedRuns() : 0;

        return $countedRuns > 0 ? $line->getQuantityOfRuns($countedRuns) : 0;
    }

    public static function ofLine(IndustryProject $project, IndustryProjectBomLine $line, ProjectLineFulfillments $fulfillments, int $claimedQuantity): ?int
    {
        if (!\in_array($project->getStatus(), [ProjectStatus::InProgress, ProjectStatus::Selling], true) || !$project->hasUnclaimedStock()) {
            return null;
        }

        return self::quantityOf($fulfillments->containerQuantityOf($line), $fulfillments->requiredOf($line), $claimedQuantity, self::producedByLinkedJobsOf($line));
    }

    public static function valueOf(?int $unclaimedQuantity, ?float $launchPrice): ?float
    {
        if (null === $unclaimedQuantity || null === $launchPrice) {
            return null;
        }

        return $unclaimedQuantity * $launchPrice;
    }
}
