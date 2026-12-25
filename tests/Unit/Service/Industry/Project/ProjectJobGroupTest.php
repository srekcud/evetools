<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Service\Industry\Project\ProjectJobGroup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectJobGroup::class)]
#[Group('issue-1719')]
final class ProjectJobGroupTest extends TestCase
{
    private const int SPREAD_JOB = 7_719_301;
    private const int OTHER_JOB = 7_719_302;
    private const int THIRD_JOB = 7_719_303;
    private const string ARIA = 'Aria Solberg';
    private const string URIEL = 'Uriel Kade';

    public function testPartsOfASpreadJobFormOneGroupWithTheSumOfTheirRunsAndCostWhileAnotherJobOfTheSameInstallerOnOneOfTheLinesStaysItsOwnGroup(): void
    {
        $lines = $this->copyLines(4);
        $links = [
            $this->part($lines[0], self::SPREAD_JOB, 3, 30_000.0, self::ARIA),
            $this->part($lines[1], self::SPREAD_JOB, 3, 30_000.0, self::ARIA),
            $this->part($lines[2], self::SPREAD_JOB, 4, 40_000.0, self::ARIA),
            $this->part($lines[0], self::OTHER_JOB, 2, 7_000.0, self::ARIA),
        ];

        $groups = ProjectJobGroup::groupsOf($links);

        self::assertSame(
            [[[self::SPREAD_JOB], 1, 10, 100_000.0], [[self::OTHER_JOB], 1, 2, 7_000.0]],
            array_map(static fn (ProjectJobGroup $group): array => [$group->jobIds(), $group->jobCount(), $group->runs(), $group->cost()], $groups),
        );
    }

    public function testTwoSpreadJobsOfTheSameInstallerOverTheSameLinesStayTwoGroupsOfOneJobEach(): void
    {
        $lines = $this->copyLines(4);
        $links = [
            $this->part($lines[0], self::SPREAD_JOB, 1, 10_000.0, self::ARIA),
            $this->part($lines[1], self::SPREAD_JOB, 1, 10_000.0, self::ARIA),
            $this->part($lines[0], self::OTHER_JOB, 1, 5_000.0, self::ARIA),
            $this->part($lines[1], self::OTHER_JOB, 1, 5_000.0, self::ARIA),
        ];

        $groups = ProjectJobGroup::groupsOf($links);

        self::assertSame(
            [[[self::SPREAD_JOB], 1, 2, 20_000.0], [[self::OTHER_JOB], 1, 2, 10_000.0]],
            array_map(static fn (ProjectJobGroup $group): array => [$group->jobIds(), $group->jobCount(), $group->runs(), $group->cost()], $groups),
        );
    }

    public function testSpreadJobsOfTwoInstallersStayTwoGroupsEachNamedAfterItsInstaller(): void
    {
        $lines = $this->copyLines(4);
        $links = [
            $this->part($lines[0], self::SPREAD_JOB, 1, 10_000.0, self::ARIA),
            $this->part($lines[1], self::SPREAD_JOB, 1, 10_000.0, self::ARIA),
            $this->part($lines[2], self::THIRD_JOB, 2, 6_000.0, self::URIEL),
            $this->part($lines[3], self::THIRD_JOB, 2, 6_000.0, self::URIEL),
        ];

        $groups = ProjectJobGroup::groupsOf($links);

        self::assertSame(
            [[self::ARIA, 1, 2], [self::URIEL, 1, 4]],
            array_map(static fn (ProjectJobGroup $group): array => [$group->installerName(), $group->jobCount(), $group->runs()], $groups),
        );
    }

    public function testTwoJobsOfTheSameInstallerOnOneLineStillFormOneGroupOfTwoJobs(): void
    {
        $line = $this->copyLines(1)[0];
        $links = [
            $this->part($line, self::SPREAD_JOB, 5, 50_000.0, self::ARIA),
            $this->part($line, self::OTHER_JOB, 3, 30_000.0, self::ARIA),
        ];

        $groups = ProjectJobGroup::groupsOf($links);

        self::assertCount(1, $groups);
        self::assertSame([[self::SPREAD_JOB, self::OTHER_JOB], 2, 8, 80_000.0], [$groups[0]->jobIds(), $groups[0]->jobCount(), $groups[0]->runs(), $groups[0]->cost()]);
    }

    private function copyLines(int $count): array
    {
        $lines = [];
        foreach (range(1, $count) as $index) {
            $line = (new IndustryProjectBomLine())->setTypeId(1_719_001)->setTypeName('Hammerhead I')->setIsJob(true)->setJobGroup('blueprint')->setActivityType('copy')->setRuns(1);
            (new \ReflectionProperty(IndustryProjectBomLine::class, 'id'))->setValue($line, Uuid::fromString(\sprintf('01970000-0000-7000-8000-0000000017%02d', $index)));
            $lines[] = $line;
        }

        return $lines;
    }

    private function part(IndustryProjectBomLine $line, int $esiJobId, int $runs, float $cost, string $installerName): IndustryProjectJobMatch
    {
        $match = (new IndustryProjectJobMatch())
            ->setEsiJobId($esiJobId)
            ->setStatus('active')
            ->setRuns($runs)
            ->setCost($cost)
            ->setCharacterName($installerName);
        $line->addJobMatch($match);

        return $match;
    }
}
