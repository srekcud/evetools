<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Service\Industry\Project\IndustryProjectService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProjectService::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2186')]
final class IndustryProjectServiceFixedRunsTest extends TestCase
{
    use BuildsProjectServiceOnGoldenSde;

    private const int CAPITAL_ARMOR_PLATES = 21017;
    private const int CAPITAL_ARMOR_PLATES_ME = 4;
    private const int CAPITAL_ARMOR_PLATES_TE = 8;

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
    }

    public function testEachProjectProductIsOneJobWithItsOwnRuns(): void
    {
        $project = $this->fixedRunsProjectOf([2, 2, 1]);

        $this->projectService->buildBom($project, $this->owner);

        self::assertSame([1, 2, 2], $this->finalRuns($project));
    }

    public function testStockIsTakenOnceAcrossTheLines(): void
    {
        $project = $this->fixedRunsProjectWithStock(2);

        self::assertSame([1], $this->finalRuns($project));
    }

    public function testLinesAllCoveredByTheStockGiveOneCoveredFinalLine(): void
    {
        $project = $this->fixedRunsProjectWithStock(3);

        self::assertSame(
            [[self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final', 0, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE, 3]],
            $this->jobs($project),
        );
    }

    private function fixedRunsProjectOf(array $runsOfLines): IndustryProject
    {
        $project = $this->soloProjectOf(array_map(
            static fn (int $runs): array => [self::CAPITAL_ARMOR_PLATES, $runs, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE],
            $runsOfLines,
        ));
        $project->changeProductionSettings($project->getProductionSettings()->withFixedRuns(true));

        return $project;
    }

    private function fixedRunsProjectWithStock(int $stock): IndustryProject
    {
        $project = $this->fixedRunsProjectOf([1, 1, 1]);
        $this->projectService->buildBom($project, $this->owner);
        $this->approvedMaterialContribution($project, $this->lineOf($project, self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final'), $stock);
        $this->projectService->buildBom($project, $this->owner);

        return $project;
    }

    private function finalRuns(IndustryProject $project): array
    {
        return array_column(array_filter($this->jobs($project), static fn (array $job): bool => 'final' === $job[2]), 3);
    }
}
