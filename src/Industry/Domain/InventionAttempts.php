<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class InventionAttempts
{
    private const int NO_SKILL_LEVEL = 0;
    private const int FLOATING_POINT_NOISE_DECIMALS = 9;

    public static function needed(Runs $runsToInvent, int $baseRuns, float $baseProbability, ?Decryptor $decryptor): int
    {
        $chance = self::planningChance($baseProbability, $decryptor);
        $outcome = InventionOutcome::of(new Runs($baseRuns), $decryptor);

        return (int) ceil(round($runsToInvent->value / ($chance->value * $outcome->runs->value), self::FLOATING_POINT_NOISE_DECIMALS));
    }

    public static function expectedBlueprintCopies(int $attempts, float $baseProbability, ?Decryptor $decryptor): float
    {
        return $attempts * self::planningChance($baseProbability, $decryptor)->value;
    }

    public static function copiesConfidence(int $attempts, Runs $runsToInvent, int $baseRuns, float $baseProbability, ?Decryptor $decryptor): InventionCopiesConfidence
    {
        return new InventionCopiesConfidence(0, -1.0, 0, 0);
    }

    private static function planningChance(float $baseProbability, ?Decryptor $decryptor): InventionChance
    {
        return InventionChance::of($baseProbability, self::NO_SKILL_LEVEL, self::NO_SKILL_LEVEL, self::NO_SKILL_LEVEL, $decryptor);
    }
}
