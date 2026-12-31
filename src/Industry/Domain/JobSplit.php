<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final class JobSplit
{
    /**
     * Fewest elapsed runs for the line: at least one job per free slot, never more jobs than runs, never a job above the cap.
     * The biggest jobs go to the character with the most free slots; jobs beyond the free slots have no character.
     *
     * @param array<string, int> $freeSlotsByCharacterName
     *
     * @return list<LaunchJobGroup>
     */
    public static function of(Runs $remaining, Runs $cap, array $freeSlotsByCharacterName, ?Runs $durationCap = null, bool $spreadsOverFreeSlots = true): array
    {
        $cap = null !== $durationCap && $durationCap->value < $cap->value ? $durationCap : $cap;
        $freeSlots = array_filter($freeSlotsByCharacterName, static fn (int $free): bool => $free > 0);
        $jobCount = max((int) ceil($remaining->value / $cap->value), $spreadsOverFreeSlots ? min(array_sum($freeSlots), $remaining->value) : 1);
        $jobRuns = Runs::splitUnderCap($remaining, new Runs((int) ceil($remaining->value / $jobCount)));

        $characterNames = array_keys($freeSlots);
        usort($characterNames, static fn (string $first, string $second): int => [$freeSlots[$second], $first] <=> [$freeSlots[$first], $second]);
        $seats = [];
        foreach ($characterNames as $characterName) {
            array_push($seats, ...array_fill(0, $freeSlots[$characterName], $characterName));
        }

        $groups = [];
        foreach ($jobRuns as $index => $runs) {
            $characterName = $seats[$index] ?? null;
            $lastIndex = array_key_last($groups);
            if (null !== $lastIndex && $groups[$lastIndex]['characterName'] === $characterName && $groups[$lastIndex]['runs'] === $runs->value) {
                ++$groups[$lastIndex]['count'];
                continue;
            }
            $groups[] = ['characterName' => $characterName, 'runs' => $runs->value, 'count' => 1];
        }

        return array_map(static fn (array $group): LaunchJobGroup => new LaunchJobGroup($group['characterName'], $group['runs'], $group['count']), $groups);
    }
}
