<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\Project\IndustryProjectService;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IndustryProjectService::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1716')]
final class IndustryProjectServiceIdenticalLinesTest extends TestCase
{
    use BuildsProjectServiceOnGoldenSde;

    private const int CAPITAL_PROPULSION_ENGINE = 21009;
    private const int CAPITAL_PROPULSION_ENGINE_ME = 5;
    private const int CAPITAL_PROPULSION_ENGINE_TE = 10;
    private const int CAPITAL_ARMOR_PLATES = 21017;
    private const int CAPITAL_ARMOR_PLATES_ME = 4;
    private const int CAPITAL_ARMOR_PLATES_TE = 8;
    private const int PYERITE = 35;
    private const int MEXALLON = 37;
    private const int ZYDRINE = 39;

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
    }

    public function testThreeIdenticalProjectProductsOfOneRunGiveTheBomOfOneProjectProductOfThreeRuns(): void
    {
        $identicalProjectProducts = $this->createProjectOf([
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
        ]);
        $oneProjectProductOfThreeRuns = $this->createProjectOf([self::capitalPropulsionEngine(3)]);

        self::assertSame($this->jobs($oneProjectProductOfThreeRuns), $this->jobs($identicalProjectProducts));
        self::assertSame($this->materials($oneProjectProductOfThreeRuns), $this->materials($identicalProjectProducts));
    }

    public function testThreeIdenticalProjectProductsRoundTheirMaterialsOnTheirCumulatedRuns(): void
    {
        $project = $this->createProjectOf([
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
        ]);

        self::assertSame(
            [self::PYERITE => 416_813, self::MEXALLON => 32_063, self::ZYDRINE => 1_625],
            $this->mineralsOf($project),
        );
        self::assertSame(
            [[self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 3, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE, 3]],
            $this->finalLines($project),
        );
    }

    public function testProjectProductsStayAsTypedAfterTheProjectIsCreated(): void
    {
        $project = $this->createProjectOf([
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
        ]);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 1, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE],
                [self::CAPITAL_PROPULSION_ENGINE, 1, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE],
                [self::CAPITAL_PROPULSION_ENGINE, 1, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE],
            ],
            array_map(
                static fn (IndustryProjectProduct $projectProduct): array => [$projectProduct->getTypeId(), $projectProduct->getRuns(), $projectProduct->getMeLevel(), $projectProduct->getTeLevel()],
                $project->getItems()->toArray(),
            ),
        );
    }

    public function testProjectProductOfAnotherMaterialEfficiencyIsNotMergedWithTheIdenticalOnes(): void
    {
        $project = $this->createProjectOf([
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1, materialEfficiency: 8),
        ]);
        $twoGroups = $this->createProjectOf([
            self::capitalPropulsionEngine(2),
            self::capitalPropulsionEngine(1, materialEfficiency: 8),
        ]);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 1, 8, self::CAPITAL_PROPULSION_ENGINE_TE, 1],
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 2, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE, 2],
            ],
            $this->finalLines($project),
        );
        self::assertSame(1_608, $this->materials($project)[self::ZYDRINE]);
        self::assertSame($this->jobs($twoGroups), $this->jobs($project));
        self::assertSame($this->materials($twoGroups), $this->materials($project));
    }

    public function testProjectProductOfAnotherTimeEfficiencyIsNotMergedWithTheIdenticalOnes(): void
    {
        $project = $this->createProjectOf([
            self::capitalPropulsionEngine(1),
            self::capitalPropulsionEngine(1, timeEfficiency: 14),
            self::capitalPropulsionEngine(1),
        ]);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 1, self::CAPITAL_PROPULSION_ENGINE_ME, 14, 1],
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 2, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE, 2],
            ],
            $this->finalLines($project),
        );
        self::assertSame(1_625, $this->materials($project)[self::ZYDRINE]);
    }

    public function testStockOfTheProductIsTakenOnceFromTheCumulatedRunsOfIdenticalProjectProducts(): void
    {
        $project = $this->capitalArmorPlatesProjectWithStock(2);

        self::assertSame(
            [[self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final', 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE, 3]],
            $this->finalLines($project),
        );
        self::assertSame(591, $this->materials($project)[self::ZYDRINE]);
    }

    public function testIdenticalProjectProductsWhoseCumulatedRunsAreCoveredByTheStockGiveOneCoveredFinalLine(): void
    {
        $project = $this->capitalArmorPlatesProjectWithStock(3);

        self::assertSame(
            [[self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final', 0, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE, 3]],
            $this->jobs($project),
        );
        self::assertSame([], $this->materials($project));
    }

    public function testReactionProjectProductsTypedWithDifferentEfficienciesAreMergedAtTheReactionEfficiency(): void
    {
        $project = $this->createProjectOf([
            [self::FERNITE_CARBIDE, 1, 10, 20],
            [self::FERNITE_CARBIDE, 1, 2, 4],
        ]);
        $oneProjectProductOfTwoRuns = $this->createProjectOf([[self::FERNITE_CARBIDE, 2, 0, 0]]);

        self::assertSame([[self::FERNITE_CARBIDE, 'reaction', 'final', 2, 0, 0, 20_000]], $this->finalLines($project));
        self::assertSame($this->jobs($oneProjectProductOfTwoRuns), $this->jobs($project));
    }

    public function testSingleProjectProductKeepsItsBom(): void
    {
        $project = $this->createProjectOf([self::capitalPropulsionEngine(3)]);

        self::assertSame(
            [[self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 3, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE, 3]],
            $this->finalLines($project),
        );
        self::assertSame(
            [self::PYERITE => 416_813, self::MEXALLON => 32_063, self::ZYDRINE => 1_625],
            $this->mineralsOf($project),
        );
    }

    public function testProjectProductsOfDifferentTypesAreNeverMerged(): void
    {
        $project = $this->createProjectOf([
            self::capitalPropulsionEngine(2),
            [self::CAPITAL_ARMOR_PLATES, 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE],
        ]);

        self::assertSame(
            [
                [self::CAPITAL_PROPULSION_ENGINE, 'manufacturing', 'final', 2, self::CAPITAL_PROPULSION_ENGINE_ME, self::CAPITAL_PROPULSION_ENGINE_TE, 2],
                [self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final', 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE, 1],
            ],
            $this->finalLines($project),
        );
        self::assertSame(1_674, $this->materials($project)[self::ZYDRINE]);
    }

    private static function capitalPropulsionEngine(int $runs, int $materialEfficiency = self::CAPITAL_PROPULSION_ENGINE_ME, int $timeEfficiency = self::CAPITAL_PROPULSION_ENGINE_TE): array
    {
        return [self::CAPITAL_PROPULSION_ENGINE, $runs, $materialEfficiency, $timeEfficiency];
    }

    private function createProjectOf(array $projectProducts): IndustryProject
    {
        return $this->projectService->createProject($this->owner, new CreateProjectData(
            name: 'Identical lines',
            items: array_map(fn (array $projectProduct): array => [
                'typeId' => $projectProduct[0],
                'typeName' => $this->sde['typeNames'][(string) $projectProduct[0]],
                'runs' => $projectProduct[1],
                'meLevel' => $projectProduct[2],
                'teLevel' => $projectProduct[3],
            ], $projectProducts),
        ));
    }

    private function capitalArmorPlatesProjectWithStock(int $stock): IndustryProject
    {
        $project = $this->soloProjectOf([
            [self::CAPITAL_ARMOR_PLATES, 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE],
            [self::CAPITAL_ARMOR_PLATES, 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE],
            [self::CAPITAL_ARMOR_PLATES, 1, self::CAPITAL_ARMOR_PLATES_ME, self::CAPITAL_ARMOR_PLATES_TE],
        ]);
        $this->projectService->buildBom($project, $this->owner);
        $this->approvedMaterialContribution($project, $this->lineOf($project, self::CAPITAL_ARMOR_PLATES, 'manufacturing', 'final'), $stock);
        $this->projectService->buildBom($project, $this->owner);

        return $project;
    }

    private function finalLines(IndustryProject $project): array
    {
        return array_values(array_filter($this->jobs($project), static fn (array $job): bool => 'final' === $job[2]));
    }

    private function mineralsOf(IndustryProject $project): array
    {
        return array_intersect_key($this->materials($project), array_flip([self::PYERITE, self::MEXALLON, self::ZYDRINE]));
    }
}
