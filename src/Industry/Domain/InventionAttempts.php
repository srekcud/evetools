<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class InventionAttempts
{
    private const int FLOATING_POINT_NOISE_DECIMALS = 9;
    private const float EIGHTY_PERCENT = 0.8;
    private const float NINETY_PERCENT = 0.9;
    private const float CERTAINTY = 1.0;
    private const float NO_CHANCE = 0.0;
    private const int MAXIMUM_ATTEMPTS_SEARCHED = 100_000;

    public static function needed(Runs $runsToInvent, int $baseRuns, float $baseProbability, ?Decryptor $decryptor, InventionSkills $skills = new InventionSkills()): int
    {
        $chance = self::planningChance($baseProbability, $decryptor, $skills);
        $outcome = InventionOutcome::of(new Runs($baseRuns), $decryptor);

        return (int) ceil(round($runsToInvent->value / ($chance->value * $outcome->runs->value), self::FLOATING_POINT_NOISE_DECIMALS));
    }

    public static function expectedBlueprintCopies(int $attempts, float $baseProbability, ?Decryptor $decryptor, InventionSkills $skills = new InventionSkills()): float
    {
        return $attempts * self::planningChance($baseProbability, $decryptor, $skills)->value;
    }

    public static function copiesConfidence(int $attempts, Runs $runsToInvent, int $baseRuns, float $baseProbability, ?Decryptor $decryptor, InventionSkills $skills = new InventionSkills()): InventionCopiesConfidence
    {
        $successProbability = self::planningChance($baseProbability, $decryptor, $skills)->value;
        $outcome = InventionOutcome::of(new Runs($baseRuns), $decryptor);
        $neededCopies = (int) ceil($runsToInvent->value / $outcome->runs->value);

        return new InventionCopiesConfidence(
            $neededCopies,
            self::chanceOfAtLeast($neededCopies, $attempts, $successProbability),
            self::fewestAttemptsReaching(self::EIGHTY_PERCENT, $neededCopies, $successProbability),
            self::fewestAttemptsReaching(self::NINETY_PERCENT, $neededCopies, $successProbability),
        );
    }

    private static function fewestAttemptsReaching(float $targetChance, int $neededCopies, float $successProbability): int
    {
        for ($attempts = $neededCopies; $attempts < self::MAXIMUM_ATTEMPTS_SEARCHED; ++$attempts) {
            if (round(self::chanceOfAtLeast($neededCopies, $attempts, $successProbability), self::FLOATING_POINT_NOISE_DECIMALS) >= $targetChance) {
                return $attempts;
            }
        }

        return self::MAXIMUM_ATTEMPTS_SEARCHED;
    }

    private static function chanceOfAtLeast(int $neededCopies, int $attempts, float $successProbability): float
    {
        if ($attempts < $neededCopies) {
            return self::NO_CHANCE;
        }
        if ($successProbability >= self::CERTAINTY) {
            return self::CERTAINTY;
        }

        $failureProbability = self::CERTAINTY - $successProbability;
        $oddsOfOneMoreSuccess = $successProbability / $failureProbability;
        $probabilityOfExactly = $failureProbability ** $attempts;
        $chanceOfFewerThanNeeded = 0.0;
        for ($successes = 0; $successes < $neededCopies; ++$successes) {
            $chanceOfFewerThanNeeded += $probabilityOfExactly;
            $probabilityOfExactly *= ($attempts - $successes) / ($successes + 1) * $oddsOfOneMoreSuccess;
        }

        return max(self::NO_CHANCE, self::CERTAINTY - $chanceOfFewerThanNeeded);
    }

    private static function planningChance(float $baseProbability, ?Decryptor $decryptor, InventionSkills $skills): InventionChance
    {
        return InventionChance::of($baseProbability, $skills->firstScience, $skills->secondScience, $skills->encryption, $decryptor);
    }
}
