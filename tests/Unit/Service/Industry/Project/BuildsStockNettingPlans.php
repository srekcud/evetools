<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Intermediate;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;

trait BuildsStockNettingPlans
{
    private static function reactionJobOf(int $productTypeId, int $runs): Job
    {
        return new Job($productTypeId, ActivityKind::Reaction, new Runs($runs), new MaterialEfficiency(0), new TimeEfficiency(0), []);
    }

    private static function intermediateOf(int $demand, int $consumedStock, int $unitsPerRun, array $jobs): Intermediate
    {
        $runs = array_sum(array_map(static fn (Job $job): int => $job->runs->value, $jobs));
        $quantityProduced = $runs * $unitsPerRun;

        return new Intermediate(
            new Quantity($demand),
            new Quantity($consumedStock),
            new Quantity($quantityProduced),
            new Quantity(max(0, $consumedStock + $quantityProduced - $demand)),
            $jobs,
        );
    }

    private static function planOf(array $intermediatesByTypeId, array $leafQuantitiesByTypeId): Plan
    {
        $jobs = [];
        foreach ($intermediatesByTypeId as $intermediate) {
            foreach ($intermediate->jobs as $job) {
                $jobs[] = $job;
            }
        }

        return new Plan(
            $jobs,
            array_map(static fn (int $quantity): Quantity => new Quantity($quantity), $leafQuantitiesByTypeId),
            $intermediatesByTypeId,
        );
    }
}
