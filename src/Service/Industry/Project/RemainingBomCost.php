<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;

final readonly class RemainingBomCost
{
    private const array JOB_GROUPS_CONSUMING_MATERIALS = ['component', 'final'];

    /**
     * @param \Closure(): (array<string, array<int, int>>|null) $jobMaterialNeeds
     */
    public function of(IndustryProject $project, \Closure $jobMaterialNeeds): RemainingCost
    {
        $lines = array_values($project->getBomItems()->toArray());
        $consumers = $this->deliveredAndOpenConsumers($lines, $jobMaterialNeeds);

        $total = 0.0;
        $unknownLineCount = 0;
        $undeclaredConsumption = [];
        foreach ($lines as $line) {
            if ($line->isJob() || $line->getRemainingQuantity() === 0) {
                continue;
            }

            $estimatedPrice = $line->getEstimatedPrice();
            if ($consumers->areAllDelivered($line->getTypeId())) {
                $undeclaredConsumption[] = new UndeclaredConsumptionLine(
                    $line->getTypeId(),
                    $line->getTypeName(),
                    $line->getRemainingQuantity(),
                    null === $estimatedPrice ? null : $line->getRemainingQuantity() * $estimatedPrice,
                );
                continue;
            }

            if (null === $estimatedPrice) {
                ++$unknownLineCount;
                continue;
            }

            $total += $line->getRemainingQuantity() * $estimatedPrice;
        }

        return new RemainingCost($unknownLineCount > 0 ? null : $total, $unknownLineCount, $undeclaredConsumption);
    }

    /**
     * @param list<IndustryProjectBomLine>                      $lines
     * @param \Closure(): (array<string, array<int, int>>|null) $jobMaterialNeeds
     */
    private function deliveredAndOpenConsumers(array $lines, \Closure $jobMaterialNeeds): MaterialConsumers
    {
        $jobLines = array_values(array_filter(
            $lines,
            static fn (IndustryProjectBomLine $line): bool => $line->isJob() && \in_array($line->getJobGroup(), self::JOB_GROUPS_CONSUMING_MATERIALS, true),
        ));
        $hasDeliveredJob = [] !== array_filter($jobLines, static fn (IndustryProjectBomLine $line): bool => self::isDelivered($line));
        if (!$hasDeliveredJob) {
            return MaterialConsumers::none();
        }

        $needsByLineId = $jobMaterialNeeds();
        if (null === $needsByLineId) {
            return MaterialConsumers::none();
        }

        $consumers = MaterialConsumers::none();
        foreach ($jobLines as $line) {
            $needs = $needsByLineId[$line->getId()->toRfc4122()] ?? null;
            if (null === $needs) {
                if (!self::isDelivered($line)) {
                    return MaterialConsumers::none();
                }
                continue;
            }
            foreach (array_keys($needs) as $materialTypeId) {
                $consumers = $consumers->with($materialTypeId, self::isDelivered($line));
            }
        }

        return $consumers;
    }

    private static function isDelivered(IndustryProjectBomLine $line): bool
    {
        $runs = $line->getRuns();

        return null !== $runs && $runs > 0 && $line->getDeliveredRuns() >= $runs;
    }
}
