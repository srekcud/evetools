<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\JobMatching;

use App\Industry\Domain\JobMatching\CandidateJob;
use App\Industry\Domain\JobMatching\CandidateLine;
use App\Industry\Domain\JobMatching\CandidateProject;
use App\Industry\Domain\JobMatching\EligiblePair;
use App\Industry\Domain\JobMatching\JobAssignment;
use App\Industry\Domain\JobMatching\JobMatchPlan;
use App\Industry\Domain\JobMatching\JobMatchPlanner;
use App\Industry\Domain\JobMatching\MatchSignal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(JobMatchPlanner::class)]
#[Group('issue-1719')]
final class JobMatchPlannerSpreadCopyJobTest extends TestCase
{
    private const string PROJECT_A = 'project-a';
    private const string PROJECT_B = 'project-b';
    private const string INSTALLER = 'installer-7';
    private const int FIRST_COPY_JOB = 7_719_001;
    private const int SECOND_COPY_JOB = 7_719_002;
    private const int JOB_STATION = 1_035_466_617_946;
    private const int OTHER_STATION = 1_035_466_617_951;

    public function testACopyJobOfTenRunsCoversTheTenCopyLinesOfOneRunWithTheLowestIdsAndTheStructureSignal(): void
    {
        $lines = $this->copyLinesOf(self::PROJECT_A, 16, self::JOB_STATION);

        $plan = $this->planAllPairs([$this->projectA()], $lines, [$this->spreadableJob(self::FIRST_COPY_JOB, 10, self::JOB_STATION)]);

        self::assertSame(
            $this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 1, 10, 1, ['structure']),
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobThatFitsOneCopyLineIsLinkedWholeToItAsBefore(): void
    {
        $line = new CandidateLine(self::PROJECT_A.'-line-01', self::PROJECT_A, 16);

        $plan = $this->planAllPairs([$this->projectA()], [$line], [$this->spreadableJob(self::FIRST_COPY_JOB, 10)]);

        self::assertEquals([new JobAssignment(self::FIRST_COPY_JOB, self::PROJECT_A.'-line-01', [])], $plan->assignments);
        self::assertNull($plan->assignments[0]->runs);
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobOfTwentyRunsFillsTheSixteenCopyLinesAndLeavesTheExcessFreeWithoutAnyJobToAssign(): void
    {
        $lines = $this->copyLinesOf(self::PROJECT_A, 16);

        $plan = $this->planAllPairs([$this->projectA()], $lines, [$this->spreadableJob(self::FIRST_COPY_JOB, 20)]);

        self::assertSame(
            $this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 1, 16, 1, []),
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testTwoCopyJobsAreSpreadByAscendingJobIdAndTheFirstReducesTheRemaindersOfTheSecond(): void
    {
        $lines = $this->copyLinesOf(self::PROJECT_A, 16);

        $plan = $this->planAllPairs(
            [$this->projectA()],
            $lines,
            [$this->spreadableJob(self::SECOND_COPY_JOB, 6), $this->spreadableJob(self::FIRST_COPY_JOB, 10)],
        );

        self::assertSame(
            [
                ...$this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 1, 10, 1, []),
                ...$this->partsOnLines(self::SECOND_COPY_JOB, self::PROJECT_A, 11, 16, 1, []),
            ],
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testTheWholeJobLinksOfThePassComeBeforeTheSpreadOfALowerJobId(): void
    {
        $lines = [
            new CandidateLine(self::PROJECT_A.'-line-01', self::PROJECT_A, 3),
            ...array_map(
                static fn (int $index): CandidateLine => new CandidateLine(\sprintf('%s-line-%02d', self::PROJECT_A, $index), self::PROJECT_A, 1),
                range(2, 5),
            ),
        ];

        $plan = $this->planAllPairs(
            [$this->projectA()],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 4), $this->spreadableJob(self::SECOND_COPY_JOB, 3)],
        );

        self::assertSame(
            [
                self::PROJECT_A.'-line-01' => [self::SECOND_COPY_JOB, null, ['exact_fit']],
                ...$this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 2, 5, 1, []),
            ],
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobThatNoProjectClearlyWinsIsNotSpreadAndStaysAJobToAssignWithEveryLineOversized(): void
    {
        $lines = [...$this->copyLinesOf(self::PROJECT_A, 16), ...$this->copyLinesOf(self::PROJECT_B, 16)];

        $plan = $this->planAllPairs(
            [$this->projectA(), new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-12-02 14:00:00'))],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 10)],
        );

        self::assertSame([], $plan->assignments);
        self::assertCount(1, $plan->unassignedJobs);
        self::assertSame(self::FIRST_COPY_JOB, $plan->unassignedJobs[0]->jobId);
        self::assertCount(32, $plan->unassignedJobs[0]->candidates);
        self::assertSame([true], array_values(array_unique(array_map(
            static fn ($candidate): bool => $candidate->oversized,
            $plan->unassignedJobs[0]->candidates,
        ))));
    }

    public function testACopyJobOfLowerIdThatNoProjectClearlyWinsDoesNotPreventTheSpreadOfTheNextCopyJob(): void
    {
        $lines = [...$this->copyLinesOf(self::PROJECT_A, 16), ...$this->copyLinesOf(self::PROJECT_B, 16, self::OTHER_STATION)];

        $plan = $this->planAllPairs(
            [$this->projectA(), new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-12-02 14:00:00'))],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 10), $this->spreadableJob(self::SECOND_COPY_JOB, 6, self::OTHER_STATION)],
        );

        self::assertSame(
            $this->partsOnLines(self::SECOND_COPY_JOB, self::PROJECT_B, 1, 6, 1, ['structure']),
            $this->assignmentsByLine($plan),
        );
        self::assertCount(1, $plan->unassignedJobs);
        self::assertSame(self::FIRST_COPY_JOB, $plan->unassignedJobs[0]->jobId);
    }

    public function testACopyJobIsSpreadOnlyOverTheLinesOfTheProjectThatWinsByTheStructureSignal(): void
    {
        $lines = [...$this->copyLinesOf(self::PROJECT_A, 16, self::JOB_STATION), ...$this->copyLinesOf(self::PROJECT_B, 16, self::OTHER_STATION)];

        $plan = $this->planAllPairs(
            [new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-11-20 08:00:00')), $this->projectA()],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 10, self::JOB_STATION)],
        );

        self::assertSame(
            $this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 1, 10, 1, ['structure']),
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobIsNeverSpreadOverTheLinesOfAProjectThatDoesNotWinWhenTheWinnerHasTooFewRunsLeft(): void
    {
        $lines = [...$this->copyLinesOf(self::PROJECT_A, 4, self::JOB_STATION), ...$this->copyLinesOf(self::PROJECT_B, 16, self::OTHER_STATION)];

        $plan = $this->planAllPairs(
            [$this->projectA(), new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-12-02 14:00:00'))],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 6, self::JOB_STATION)],
        );

        self::assertSame(
            $this->partsOnLines(self::FIRST_COPY_JOB, self::PROJECT_A, 1, 4, 1, ['structure']),
            $this->assignmentsByLine($plan),
        );
    }

    public function testACandidateJobIsNotSpreadableByDefault(): void
    {
        self::assertFalse((new CandidateJob(self::FIRST_COPY_JOB, 10, self::INSTALLER))->spreadable);
    }

    public function testEachLineReceivesTheSmallerOfItsRemainderAndTheRunsLeftByAscendingLineIdWithoutExactFit(): void
    {
        $lines = [
            new CandidateLine(self::PROJECT_A.'-line-04', self::PROJECT_A, 1),
            new CandidateLine(self::PROJECT_A.'-line-03', self::PROJECT_A, 1),
            new CandidateLine(self::PROJECT_A.'-line-02', self::PROJECT_A, 1),
            new CandidateLine(self::PROJECT_A.'-line-01', self::PROJECT_A, 5),
        ];

        $plan = $this->planAllPairs([$this->projectA()], $lines, [$this->spreadableJob(self::FIRST_COPY_JOB, 6)]);

        self::assertSame(
            [
                self::PROJECT_A.'-line-01' => [self::FIRST_COPY_JOB, 5, []],
                self::PROJECT_A.'-line-02' => [self::FIRST_COPY_JOB, 1, []],
            ],
            $this->assignmentsByLine($plan),
        );
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobLargerThanTheOnlyCopyLineFillsItAndLeavesTheExcessFree(): void
    {
        $line = new CandidateLine(self::PROJECT_A.'-line-01', self::PROJECT_A, 3);

        $plan = $this->planAllPairs([$this->projectA()], [$line], [$this->spreadableJob(self::SECOND_COPY_JOB, 5)]);

        self::assertSame([self::PROJECT_A.'-line-01' => [self::SECOND_COPY_JOB, 3, []]], $this->assignmentsByLine($plan));
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testTheLinesWithTheBestStaticScoreAreFilledFirstWhateverTheirId(): void
    {
        $lines = [
            new CandidateLine(self::PROJECT_A.'-line-01', self::PROJECT_A, 1),
            new CandidateLine(self::PROJECT_A.'-line-02', self::PROJECT_A, 1),
            new CandidateLine(self::PROJECT_A.'-line-03', self::PROJECT_A, 1, self::JOB_STATION),
        ];

        $plan = $this->planAllPairs([$this->projectA()], $lines, [$this->spreadableJob(self::FIRST_COPY_JOB, 2, self::JOB_STATION)]);

        self::assertSame(
            [
                self::PROJECT_A.'-line-01' => [self::FIRST_COPY_JOB, 1, []],
                self::PROJECT_A.'-line-03' => [self::FIRST_COPY_JOB, 1, ['structure']],
            ],
            $this->assignmentsByLine($plan),
        );
    }

    public function testACopyJobThatFitsALineOfAnotherProjectIsLinkedWholeToItAndNeverSpread(): void
    {
        $lines = [...$this->copyLinesOf(self::PROJECT_A, 16, self::JOB_STATION), new CandidateLine(self::PROJECT_B.'-line-01', self::PROJECT_B, 16)];

        $plan = $this->planAllPairs(
            [$this->projectA(), new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-12-02 14:00:00'))],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 10, self::JOB_STATION)],
        );

        self::assertEquals([new JobAssignment(self::FIRST_COPY_JOB, self::PROJECT_B.'-line-01', [])], $plan->assignments);
        self::assertSame([], $plan->unassignedJobs);
    }

    public function testACopyJobFittingALineOfEachOfTwoProjectsWithoutASignalIsNotSpreadOverTheOneRunLinesAndStaysToAssignWithItsFittingLinesNotOversized(): void
    {
        $fittingLineOfA = new CandidateLine(self::PROJECT_A.'-line-00', self::PROJECT_A, 10);
        $fittingLineOfB = new CandidateLine(self::PROJECT_B.'-line-00', self::PROJECT_B, 10);
        $lines = [$fittingLineOfA, ...$this->copyLinesOf(self::PROJECT_A, 16), $fittingLineOfB];

        $plan = $this->planAllPairs(
            [$this->projectA(), new CandidateProject(self::PROJECT_B, new \DateTimeImmutable('2026-12-02 14:00:00'))],
            $lines,
            [$this->spreadableJob(self::FIRST_COPY_JOB, 10)],
        );

        self::assertSame([], $plan->assignments);
        self::assertCount(1, $plan->unassignedJobs);
        $oversizedByLine = [];
        foreach ($plan->unassignedJobs[0]->candidates as $candidate) {
            $oversizedByLine[$candidate->lineId] = $candidate->oversized;
        }
        self::assertFalse($oversizedByLine[self::PROJECT_A.'-line-00']);
        self::assertFalse($oversizedByLine[self::PROJECT_B.'-line-00']);
    }

    private function projectA(): CandidateProject
    {
        return new CandidateProject(self::PROJECT_A, new \DateTimeImmutable('2026-12-01 09:00:00'));
    }

    private function spreadableJob(int $jobId, int $runs, ?int $stationId = null): CandidateJob
    {
        return new CandidateJob($jobId, $runs, self::INSTALLER, stationId: $stationId, spreadable: true);
    }

    private function copyLinesOf(string $projectId, int $count, ?int $plannedStructureId = null): array
    {
        return array_map(
            static fn (int $index): CandidateLine => new CandidateLine(\sprintf('%s-line-%02d', $projectId, $index), $projectId, 1, $plannedStructureId),
            range(1, $count),
        );
    }

    private function partsOnLines(int $jobId, string $projectId, int $firstIndex, int $lastIndex, int $runs, array $signals): array
    {
        $parts = [];
        foreach (range($firstIndex, $lastIndex) as $index) {
            $parts[\sprintf('%s-line-%02d', $projectId, $index)] = [$jobId, $runs, $signals];
        }

        return $parts;
    }

    private function assignmentsByLine(JobMatchPlan $plan): array
    {
        $byLine = [];
        foreach ($plan->assignments as $assignment) {
            $byLine[$assignment->lineId] = [
                $assignment->jobId,
                $assignment->runs,
                array_map(static fn (MatchSignal $signal): string => $signal->value, $assignment->signals),
            ];
        }
        ksort($byLine);

        return $byLine;
    }

    private function planAllPairs(array $projects, array $lines, array $jobs): JobMatchPlan
    {
        $pairs = [];
        foreach ($jobs as $job) {
            foreach ($lines as $line) {
                $pairs[] = new EligiblePair($job->jobId, $line->id);
            }
        }

        return JobMatchPlanner::plan($projects, $lines, $jobs, $pairs);
    }
}
