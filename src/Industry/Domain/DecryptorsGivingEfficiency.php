<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class DecryptorsGivingEfficiency
{
    /**
     * @param list<Decryptor> $decryptors
     *
     * @return list<Decryptor> the decryptors whose invention gives exactly the efficiencies, in the order given
     */
    public static function among(array $decryptors, Runs $baseRuns, MaterialEfficiency $materialEfficiency, TimeEfficiency $timeEfficiency): array
    {
        $found = [];
        foreach ($decryptors as $decryptor) {
            $outcome = InventionOutcome::of($baseRuns, $decryptor);
            if ($outcome->materialEfficiency->value === $materialEfficiency->value && $outcome->timeEfficiency->value === $timeEfficiency->value) {
                $found[] = $decryptor;
            }
        }

        return $found;
    }
}
