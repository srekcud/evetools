<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectDeclaredBlueprintCopy;
use App\Entity\IndustryProjectProduct;
use App\Entity\User;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\InventionSkillLevels;
use App\Industry\Domain\Runs;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\Project\InventionLineExpectedCopies;
use App\Service\Industry\Project\ProjectInventorSkills;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventionLineExpectedCopies::class)]
#[Group('issue-1316')]
final class InventionLineExpectedCopiesTest extends TestCase
{
    private const int HAIL_L = 12_779;
    private const int HAIL_L_BLUEPRINT = 12_780;
    private const int T1_PRODUCT_OF_HAIL_L = 12_778;
    private const int PRODUCT_WITHOUT_BASE_PROBABILITY = 990_004;
    private const int RIFTER = 587;
    private const int INTACT_RELIC = 990_007;
    private const int MALFUNCTIONING_RELIC = 990_009;
    private const float EXACT_PROBABILITY_DELTA = 0.000_000_001;

    private InventionSkillLevels $inventorLevels;

    protected function setUp(): void
    {
        $this->inventorLevels = InventionSkillLevels::none();
    }

    public function testInventionLineExpectsItsAttemptsTimesTheBaseProbabilityOfTheRecipe(): void
    {
        $project = $this->projectOf();
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 59);

        $expectedCopies = $this->expectedCopies()->of($project, $line);

        self::assertEqualsWithDelta(20.06, $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1711')]
    public function testInventorOfTheProjectRaisesTheProbabilityOfTheInventionLine(): void
    {
        $project = $this->projectOf();
        $project->setInventionInventor(new Character());
        $this->inventorLevels = new InventionSkillLevels(4, 4, 4);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 44);

        $expectedCopies = $this->expectedCopies()->of($project, $line);

        self::assertEqualsWithDelta(44 * 0.34 * (1 + 8 / 30 + 4 / 40), $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1711')]
    public function testInventorWithUnknownSkillsKeepsTheProbabilityWithoutSkills(): void
    {
        $project = $this->projectOf();
        $project->setInventionInventor(new Character());
        $this->inventorLevels = new InventionSkillLevels(4, null, 4);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 59);

        $expectedCopies = $this->expectedCopies()->of($project, $line);

        self::assertEqualsWithDelta(20.06, $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    public function testDecryptorChosenOnTheProductOfTheProjectChangesTheProbabilityOfTheInventionLine(): void
    {
        $project = $this->projectOf(InMemoryDecryptors::ATTAINMENT);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 24);

        $expectedCopies = $this->expectedCopies()->of($project, $line);

        self::assertEqualsWithDelta(14.688, $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1490')]
    public function testRelicChosenOnTheProductOfTheProjectGivesTheProbabilityOfTheInventionLine(): void
    {
        $project = $this->projectOf();
        $project->getItems()->first()->setInventionSourceTypeId(self::MALFUNCTIONING_RELIC);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 10);

        $expectedCopies = $this->expectedCopiesOnRelics()->of($project, $line);

        self::assertEqualsWithDelta(2.1, $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1490')]
    public function testProductWithoutChosenRelicKeepsTheProbabilityOfTheDefaultRelic(): void
    {
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 10);

        $expectedCopies = $this->expectedCopiesOnRelics()->of($this->projectOf(), $line);

        self::assertEqualsWithDelta(2.6, $expectedCopies, self::EXACT_PROBABILITY_DELTA);
    }

    #[DataProvider('linesWithoutExpectedBlueprintCopiesProvider')]
    public function testLineThatIsNoInventionOrCannotBePricedExpectsNoCopiesAtAll(int $typeId, string $activityType, ?int $runs): void
    {
        $project = $this->projectOf();
        $line = $this->line($typeId, $activityType, $runs);

        $expectedCopies = $this->expectedCopies()->of($project, $line);

        self::assertNull($expectedCopies);
    }

    /**
     * @return iterable<string, array{int, string, ?int}>
     */
    public static function linesWithoutExpectedBlueprintCopiesProvider(): iterable
    {
        yield 'manufacturing line of an invented product' => [self::HAIL_L, IndustryProjectBomLine::ACTIVITY_MANUFACTURING, 59];
        yield 'copy line of an invented product' => [self::HAIL_L, IndustryProjectBomLine::ACTIVITY_COPY, 59];
        yield 'invention whose recipe has no base probability' => [self::PRODUCT_WITHOUT_BASE_PROBABILITY, IndustryProjectBomLine::ACTIVITY_INVENTION, 12];
        yield 'invention of a product without recipe' => [self::RIFTER, IndustryProjectBomLine::ACTIVITY_INVENTION, 12];
        yield 'invention line without runs' => [self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, null];
    }

    #[Group('issue-1718')]
    public function testConfidenceCountsTheCopiesWantedFromTheManufacturingRunsOfTheProduct(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 30);
        $project->addBomItem($this->line(self::RIFTER, IndustryProjectBomLine::ACTIVITY_MANUFACTURING, 500));
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertSame(3, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.548081262893, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        self::assertSame(12, $confidence->attemptsForEightyPercent);
        self::assertSame(14, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testConfidenceAddsUpTheRunsOfEveryManufacturingLineOfTheProduct(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 20);
        $project->addBomItem($this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_MANUFACTURING, 10));
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertSame(3, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.548081262893, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1718')]
    public function testConfidenceLeavesOutTheRunsCoveredByTheDeclaredBlueprintCopies(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 30);
        $project->replaceDeclaredBlueprintCopies([new IndustryProjectDeclaredBlueprintCopy(self::HAIL_L, 10)]);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertSame(2, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.815615568304, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        self::assertSame(8, $confidence->attemptsForEightyPercent);
        self::assertSame(10, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    #[DataProvider('declaredRunsCoveringTheManufacturingProvider')]
    public function testConfidenceIsUnknownWhenTheDeclaredBlueprintCopiesCoverEveryManufacturingRun(int $declaredRuns): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 30);
        $project->replaceDeclaredBlueprintCopies([new IndustryProjectDeclaredBlueprintCopy(self::HAIL_L, $declaredRuns)]);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertNull($confidence);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function declaredRunsCoveringTheManufacturingProvider(): iterable
    {
        yield 'declared runs equal to the manufacturing runs' => [30];
        yield 'declared runs above the manufacturing runs' => [45];
    }

    #[Group('issue-1718')]
    public function testConfidenceIsUnknownWithoutManufacturingLineOfTheProduct(): void
    {
        $project = $this->projectManufacturing(self::RIFTER, 30);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertNull($confidence);
    }

    #[Group('issue-1718')]
    #[DataProvider('linesWithoutExpectedBlueprintCopiesProvider')]
    public function testConfidenceIsUnknownForALineThatIsNoInventionOrCannotBePriced(int $typeId, string $activityType, ?int $runs): void
    {
        $project = $this->projectManufacturing($typeId, 30);
        $line = $this->line($typeId, $activityType, $runs);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertNull($confidence);
    }

    #[Group('issue-1718')]
    public function testConfidenceUsesTheRelicChosenOnTheProduct(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 20);
        $project->getItems()->first()->setInventionSourceTypeId(self::MALFUNCTIONING_RELIC);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 10);

        $confidence = $this->expectedCopiesOnRelics()->confidenceOf($project, $line);

        self::assertSame(2, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.653628887610, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        self::assertSame(14, $confidence->attemptsForEightyPercent);
        self::assertSame(18, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testConfidenceKeepsTheDefaultRelicWhenNoneIsChosen(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 40);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 10);

        $confidence = $this->expectedCopiesOnRelics()->confidenceOf($project, $line);

        self::assertSame(2, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.777755028011, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        self::assertSame(11, $confidence->attemptsForEightyPercent);
        self::assertSame(14, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testConfidenceUsesTheProbabilityAndTheBlueprintCopyRunsOfTheDecryptorChosenOnTheProduct(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 31, InMemoryDecryptors::ATTAINMENT);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertSame(3, $confidence->neededCopies);
        self::assertEqualsWithDelta(0.957224148149, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        self::assertSame(6, $confidence->attemptsForEightyPercent);
        self::assertSame(7, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testConfidenceIsUnknownWhenTheDecryptorChosenOnTheProductIsUnknown(): void
    {
        $project = $this->projectManufacturing(self::HAIL_L, 30, 990_011);
        $line = $this->line(self::HAIL_L, IndustryProjectBomLine::ACTIVITY_INVENTION, 8);

        $confidence = $this->expectedCopies()->confidenceOf($project, $line);

        self::assertNull($confidence);
    }

    private function projectManufacturing(int $typeId, int $runs, ?int $decryptorTypeIdOfHailL = null): IndustryProject
    {
        $project = $this->projectOf($decryptorTypeIdOfHailL);
        $project->addBomItem($this->line($typeId, IndustryProjectBomLine::ACTIVITY_MANUFACTURING, $runs));

        return $project;
    }

    private function expectedCopies(): InventionLineExpectedCopies
    {
        $catalog = $this->createStub(InventionCatalog::class);
        $catalog->method('inventionOf')->willReturnCallback(
            static fn (int $productTypeId): ?InventionRecipe => match ($productTypeId) {
                self::HAIL_L => new InventionRecipe(self::HAIL_L_BLUEPRINT, self::T1_PRODUCT_OF_HAIL_L, 0.34, new Runs(10), []),
                self::PRODUCT_WITHOUT_BASE_PROBABILITY => new InventionRecipe(990_005, 990_006, null, new Runs(10), []),
                default => null,
            },
        );

        return new InventionLineExpectedCopies($catalog, InMemoryDecryptors::ofTheSde(), $this->inventorSkills());
    }

    private function inventorSkills(): ProjectInventorSkills
    {
        $inventorSkills = $this->createStub(InventorSkills::class);
        $inventorSkills->method('levelsFor')->willReturnCallback(fn (): InventionSkillLevels => $this->inventorLevels);

        return new ProjectInventorSkills($inventorSkills);
    }

    private function expectedCopiesOnRelics(): InventionLineExpectedCopies
    {
        $relics = [
            new InventionRecipe(self::INTACT_RELIC, null, 0.26, new Runs(20), []),
            new InventionRecipe(self::MALFUNCTIONING_RELIC, null, 0.21, new Runs(10), []),
        ];

        return new InventionLineExpectedCopies(new InMemoryInventionCatalog([], [self::HAIL_L => $relics]), InMemoryDecryptors::ofTheSde(), $this->inventorSkills());
    }

    private function projectOf(?int $decryptorTypeIdOfHailL = null): IndustryProject
    {
        $project = (new IndustryProject())->setOwner(new User());
        $project->addItem(
            (new IndustryProjectProduct())
                ->setTypeId(self::HAIL_L)
                ->setTypeName('Hail L')
                ->setRuns(10)
                ->setInventionDecryptorTypeId($decryptorTypeIdOfHailL),
        );

        return $project;
    }

    private function line(int $typeId, string $activityType, ?int $runs): IndustryProjectBomLine
    {
        return (new IndustryProjectBomLine())
            ->setTypeId($typeId)
            ->setTypeName('Line of ' . $typeId)
            ->setRequiredQuantity($runs ?? 1)
            ->setIsJob(true)
            ->setJobGroup('blueprint')
            ->setActivityType($activityType)
            ->setRuns($runs);
    }
}
