<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final class ProductionSchedule
{
    private const string LABORATORY_POOL = 'Laboratory';

    /**
     * @param list<ScheduleJob>                 $jobs
     * @param list<ScheduleWorker>              $workers
     * @param array<string, \DateTimeImmutable> $fixedEnds job id => imposed end; such a job is not scheduled
     */
    public static function earliest(array $jobs, array $workers, \DateTimeImmutable $start, array $fixedEnds = []): Schedule
    {
        $slotsFreeAt = self::initialSlots($workers, $start);
        $endsByJobId = [];
        $assignments = [];
        $unscheduled = [];

        foreach (self::inTopologicalOrder($jobs) as $job) {
            if (isset($fixedEnds[$job->id])) {
                $endsByJobId[$job->id] = $fixedEnds[$job->id];

                continue;
            }

            $dependencyEnds = [];
            foreach ($job->dependsOn as $dependencyId) {
                if (!isset($endsByJobId[$dependencyId])) {
                    $unscheduled[$job->id] = Schedule::DEPENDENCY_UNSCHEDULED;

                    continue 2;
                }
                $dependencyEnds[] = $endsByJobId[$dependencyId];
            }

            $assignment = self::bestAssignment($job, $workers, $slotsFreeAt, max([$start, ...$dependencyEnds]));
            if (null === $assignment) {
                $unscheduled[$job->id] = Schedule::NO_ELIGIBLE_WORKER;

                continue;
            }

            [$scheduledJob, $slotIndex] = $assignment;
            $slotsFreeAt[$scheduledJob->workerId][self::poolOf($job->activity)][$slotIndex] = $scheduledJob->end;
            $endsByJobId[$job->id] = $scheduledJob->end;
            $assignments[] = $scheduledJob;
        }

        return new Schedule($assignments, $unscheduled, self::planEnd($assignments, $unscheduled));
    }

    /**
     * @param list<ScheduleWorker> $workers
     *
     * @return array<string, array<string, array<int, \DateTimeImmutable>>> worker id => pool name => slot free time
     */
    private static function initialSlots(array $workers, \DateTimeImmutable $start): array
    {
        $slotsFreeAt = [];
        foreach ($workers as $worker) {
            $slotsFreeAt[$worker->id] = [
                ActivityKind::Manufacturing->name => array_pad([], max(0, $worker->manufacturingSlots), $start),
                ActivityKind::Reaction->name => array_pad([], max(0, $worker->reactionSlots), $start),
                self::LABORATORY_POOL => array_pad([], max(0, $worker->laboratorySlots), $start),
            ];
            foreach ($worker->heldSlots as $heldSlot) {
                if ($heldSlot->isHeldAt($start)) {
                    self::hold($slotsFreeAt[$worker->id][self::poolOf($heldSlot->activity)], $heldSlot->until, $start);
                }
            }
        }

        return $slotsFreeAt;
    }

    /**
     * @param array<int, \DateTimeImmutable> $slots
     */
    private static function hold(array &$slots, \DateTimeImmutable $until, \DateTimeImmutable $start): void
    {
        foreach ($slots as $index => $freeAt) {
            if ($freeAt == $start) {
                $slots[$index] = $until;

                return;
            }
        }
    }

    /**
     * @param list<ScheduleWorker>                                            $workers
     * @param array<string, array<string, array<int, \DateTimeImmutable>>>          $slotsFreeAt
     *
     * @return array{ScheduledJob, int}|null
     */
    private static function bestAssignment(ScheduleJob $job, array $workers, array $slotsFreeAt, \DateTimeImmutable $readyAt): ?array
    {
        $best = null;
        foreach ($workers as $worker) {
            $durationSeconds = $job->durationSecondsByWorker[$worker->id] ?? null;
            $slots = $slotsFreeAt[$worker->id][self::poolOf($job->activity)] ?? [];
            if (null === $durationSeconds || [] === $slots) {
                continue;
            }

            $slotIndex = self::firstFreeSlot($slots);
            $jobStart = max($readyAt, $slots[$slotIndex]);
            $jobEnd = $jobStart->modify(\sprintf('+%d seconds', $durationSeconds));
            if (null === $best || $jobEnd < $best[0]->end) {
                $best = [new ScheduledJob($job->id, $worker->id, $jobStart, $jobEnd), $slotIndex];
            }
        }

        return $best;
    }

    private static function poolOf(ActivityKind $activity): string
    {
        return $activity->isLaboratory() ? self::LABORATORY_POOL : $activity->name;
    }

    /**
     * @param non-empty-array<int, \DateTimeImmutable> $slots
     */
    private static function firstFreeSlot(array $slots): int
    {
        asort($slots);

        return array_key_first($slots);
    }

    /**
     * @param list<ScheduleJob> $jobs
     *
     * @return list<ScheduleJob>
     */
    private static function inTopologicalOrder(array $jobs): array
    {
        $knownIds = array_flip(array_map(static fn (ScheduleJob $job): string => $job->id, $jobs));
        foreach ($jobs as $job) {
            foreach ($job->dependsOn as $dependencyId) {
                if (!isset($knownIds[$dependencyId])) {
                    throw new \DomainException(\sprintf('Job "%s" depends on the unknown job "%s".', $job->id, $dependencyId));
                }
            }
        }

        $ordered = [];
        $placedIds = [];
        $remaining = $jobs;
        while ([] !== $remaining) {
            $next = null;
            foreach ($remaining as $index => $job) {
                if ([] === array_filter($job->dependsOn, static fn (string $dependencyId): bool => !isset($placedIds[$dependencyId]))) {
                    $next = $index;

                    break;
                }
            }
            if (null === $next) {
                throw new \DomainException('The job dependencies contain a cycle.');
            }

            $ordered[] = $remaining[$next];
            $placedIds[$remaining[$next]->id] = $remaining[$next]->id;
            unset($remaining[$next]);
        }

        return $ordered;
    }

    /**
     * @param list<ScheduledJob>    $assignments
     * @param array<string, string> $unscheduled
     */
    private static function planEnd(array $assignments, array $unscheduled): ?\DateTimeImmutable
    {
        if ([] !== $unscheduled || [] === $assignments) {
            return null;
        }

        return max(array_map(static fn (ScheduledJob $assignment): \DateTimeImmutable => $assignment->end, $assignments));
    }
}
