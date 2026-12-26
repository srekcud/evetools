<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\Decryptor;
use App\Industry\Domain\InventionAttempts;
use App\Industry\Domain\InventionSkills;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventionAttempts::class)]
#[Group('issue-1205')]
final class InventionAttemptsTest extends TestCase
{
    private const int RUNS_TO_INVENT = 200;
    private const int BASE_RUNS = 10;
    private const float BASE_PROBABILITY = 0.34;
    private const float EXACT_PROBABILITY_DELTA = 0.000_000_001;

    #[DataProvider('attemptsProvider')]
    public function testAttemptsAreTheRunsToInventOverTheChanceTimesTheRunsOfTheInventedBlueprintCopyRoundedUp(
        int $runsToInvent,
        int $baseRuns,
        float $baseProbability,
        ?Decryptor $decryptor,
        int $expectedAttempts,
    ): void {
        $attempts = InventionAttempts::needed(new Runs($runsToInvent), $baseRuns, $baseProbability, $decryptor);

        $this->assertSame($expectedAttempts, $attempts);
    }

    /**
     * @return iterable<string, array{int, int, float, ?Decryptor, int}>
     */
    public static function attemptsProvider(): iterable
    {
        yield 'no decryptor: ceil(200 / (0.34 x 10)) = 59' => [self::RUNS_TO_INVENT, self::BASE_RUNS, self::BASE_PROBABILITY, null, 59];
        yield 'Attainment x1.8 +4 runs: ceil(200 / (0.612 x 14)) = 24' => [self::RUNS_TO_INVENT, self::BASE_RUNS, self::BASE_PROBABILITY, self::attainment(), 24];
        yield 'Augmentation x0.6 +9 runs: ceil(200 / (0.204 x 19)) = 52' => [self::RUNS_TO_INVENT, self::BASE_RUNS, self::BASE_PROBABILITY, self::augmentation(), 52];
        yield 'no decryptor, Hail L: ceil(15 / (0.4 x 4)) = 10' => [15, 4, 0.4, null, 10];
        yield 'Attainment, Prototype Ammunition L: ceil(50 / (0.9 x 6)) = 10' => [50, 2, 0.5, self::attainment(), 10];
        yield 'exact ratio adds no extra attempt: 29 / (0.29 x 100) = 1' => [29, 100, 0.29, null, 1];
    }

    public function testChanceCappedAtOneIsUsedBeforeDividing(): void
    {
        $attempts = InventionAttempts::needed(new Runs(self::RUNS_TO_INVENT), self::BASE_RUNS, 0.6, self::optimizedAttainment());

        $this->assertSame(17, $attempts);
    }

    #[Group('issue-1316')]
    public function testExpectedBlueprintCopiesAreTheAttemptsTimesTheProbabilityWithoutRounding(): void
    {
        $expectedCopies = InventionAttempts::expectedBlueprintCopies(59, self::BASE_PROBABILITY, null);

        $this->assertEqualsWithDelta(20.06, $expectedCopies, 0.000_000_001);
    }

    #[Group('issue-1316')]
    public function testExpectedBlueprintCopiesUseTheProbabilityOfTheDecryptor(): void
    {
        $expectedCopies = InventionAttempts::expectedBlueprintCopies(10, self::BASE_PROBABILITY, self::slightlyImprovingDecryptor());

        $this->assertEqualsWithDelta(3.74, $expectedCopies, 0.000_000_001);
    }

    #[Group('issue-1718')]
    public function testSixteenAttemptsAtNinetyEightPerMilleGiveSixtyFourPercentToGetThreeBlueprintCopies(): void
    {
        $confidence = InventionAttempts::copiesConfidence(16, new Runs(30), 10, 0.198, null);

        $this->assertSame(3, $confidence->neededCopies);
        $this->assertEqualsWithDelta(0.640721539187, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        $this->assertSame(21, $confidence->attemptsForEightyPercent);
        $this->assertSame(26, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testPlanningChanceOfTheConfidenceIsTheBaseProbabilityTimesTheDecryptorMultiplier(): void
    {
        $confidence = InventionAttempts::copiesConfidence(16, new Runs(30), 10, 0.18, new Decryptor(34210, new Multiplier(1.1), 0, 0, 0));

        $this->assertSame(3, $confidence->neededCopies);
        $this->assertEqualsWithDelta(0.640721539187, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        $this->assertSame(21, $confidence->attemptsForEightyPercent);
        $this->assertSame(26, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    #[DataProvider('neededCopiesProvider')]
    public function testNeededCopiesAreTheRunsToInventOverTheRunsOfTheBlueprintCopyRoundedUp(int $runsToInvent, int $baseRuns, ?Decryptor $decryptor, int $expectedCopies): void
    {
        $confidence = InventionAttempts::copiesConfidence(40, new Runs($runsToInvent), $baseRuns, 0.198, $decryptor);

        $this->assertSame($expectedCopies, $confidence->neededCopies);
    }

    /**
     * @return iterable<string, array{int, int, ?Decryptor, int}>
     */
    public static function neededCopiesProvider(): iterable
    {
        yield '31 runs on 10-run copies: ceil(31 / 10) = 4' => [31, 10, null, 4];
        yield '30 runs on 10-run copies: exactly 3' => [30, 10, null, 3];
        yield '1 run on 10-run copies: 1' => [1, 10, null, 1];
        yield '30 runs on 9-run copies: ceil(30 / 9) = 4' => [30, 9, null, 4];
        yield '30 runs on 9+1-run copies with the decryptor: exactly 3' => [30, 9, self::oneExtraRunDecryptor(), 3];
    }

    #[Group('issue-1718')]
    public function testMoreAttemptsThanPlannedGiveAHigherChanceToGetTheBlueprintCopies(): void
    {
        $confidence = InventionAttempts::copiesConfidence(25, new Runs(30), 10, 0.198, null);

        $this->assertEqualsWithDelta(0.897629854717, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
        $this->assertSame(21, $confidence->attemptsForEightyPercent);
        $this->assertSame(26, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testFewerAttemptsThanBlueprintCopiesWantedGiveNoChanceAtAll(): void
    {
        $confidence = InventionAttempts::copiesConfidence(2, new Runs(30), 10, 0.198, null);

        $this->assertSame(3, $confidence->neededCopies);
        $this->assertSame(0.0, $confidence->chance);
        $this->assertSame(21, $confidence->attemptsForEightyPercent);
        $this->assertSame(26, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testFewerAttemptsThanBlueprintCopiesWantedGiveExactlyNoChanceWhateverTheProbabilityRoundingNoise(): void
    {
        $confidence = InventionAttempts::copiesConfidence(2, new Runs(30), 10, 0.34, null);

        $this->assertSame(3, $confidence->neededCopies);
        $this->assertSame(0.0, $confidence->chance);
    }

    #[Group('issue-1718')]
    public function testAttemptsForEightyPercentAreReachedWhenTheChanceIsExactlyEightyPercent(): void
    {
        $confidence = InventionAttempts::copiesConfidence(1, new Runs(10), 10, 0.8, null);

        $this->assertSame(1, $confidence->neededCopies);
        $this->assertSame(1, $confidence->attemptsForEightyPercent);
        $this->assertSame(2, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testAttemptsForNinetyPercentAreReachedWhenTheChanceIsExactlyNinetyPercent(): void
    {
        $confidence = InventionAttempts::copiesConfidence(1, new Runs(10), 10, 0.9, null);

        $this->assertSame(1, $confidence->attemptsForEightyPercent);
        $this->assertSame(1, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testAsManyAttemptsAsBlueprintCopiesWantedNeedEveryAttemptToSucceed(): void
    {
        $confidence = InventionAttempts::copiesConfidence(3, new Runs(30), 10, 0.198, null);

        $this->assertEqualsWithDelta(0.007762392, $confidence->chance, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1718')]
    public function testCertainSuccessGivesCertaintyWithAsManyAttemptsAsBlueprintCopiesWanted(): void
    {
        $confidence = InventionAttempts::copiesConfidence(3, new Runs(30), 10, 0.6, self::optimizedAttainment());

        $this->assertSame(1.0, $confidence->chance);
        $this->assertSame(3, $confidence->neededCopies);
        $this->assertSame(3, $confidence->attemptsForEightyPercent);
        $this->assertSame(3, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testAttemptsForEightyAndNinetyPercentAreCountedFromTheBlueprintCopiesWantedWhateverTheAttemptsPlanned(): void
    {
        $confidence = InventionAttempts::copiesConfidence(1, new Runs(31), 10, 0.198, null);

        $this->assertSame(4, $confidence->neededCopies);
        $this->assertSame(27, $confidence->attemptsForEightyPercent);
        $this->assertSame(32, $confidence->attemptsForNinetyPercent);
    }

    #[Group('issue-1718')]
    public function testChanceReachesEightyPercentWithTheAttemptsForEightyPercentAndNotWithOneLess(): void
    {
        $confidence = InventionAttempts::copiesConfidence(16, new Runs(30), 10, 0.198, null);

        $atBoundary = InventionAttempts::copiesConfidence($confidence->attemptsForEightyPercent, new Runs(30), 10, 0.198, null);
        $oneBelow = InventionAttempts::copiesConfidence($confidence->attemptsForEightyPercent - 1, new Runs(30), 10, 0.198, null);

        $this->assertEqualsWithDelta(0.815474796584, $atBoundary->chance, self::EXACT_PROBABILITY_DELTA);
        $this->assertEqualsWithDelta(0.787684844315, $oneBelow->chance, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1718')]
    public function testChanceReachesNinetyPercentWithTheAttemptsForNinetyPercentAndNotWithOneLess(): void
    {
        $confidence = InventionAttempts::copiesConfidence(16, new Runs(30), 10, 0.198, null);

        $atBoundary = InventionAttempts::copiesConfidence($confidence->attemptsForNinetyPercent, new Runs(30), 10, 0.198, null);
        $oneBelow = InventionAttempts::copiesConfidence($confidence->attemptsForNinetyPercent - 1, new Runs(30), 10, 0.198, null);

        $this->assertEqualsWithDelta(0.912188712244, $atBoundary->chance, self::EXACT_PROBABILITY_DELTA);
        $this->assertEqualsWithDelta(0.897629854717, $oneBelow->chance, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1711')]
    public function testSkillsOfTheInventorRaiseTheChanceAndLowerTheAttempts(): void
    {
        $attempts = InventionAttempts::needed(new Runs(self::RUNS_TO_INVENT), self::BASE_RUNS, self::BASE_PROBABILITY, null, new InventionSkills(4, 4, 4));

        $this->assertSame(44, $attempts);
    }

    #[Group('issue-1711')]
    public function testSkillsAndDecryptorMultiplyTheBaseProbability(): void
    {
        $attempts = InventionAttempts::needed(new Runs(3), 1, 0.18, self::process(), new InventionSkills(4, 4, 4));

        $this->assertSame(12, $attempts);
    }

    #[Group('issue-1711')]
    public function testWithoutSkillsTheAttemptsAreThoseOfAnInventorWithoutSkill(): void
    {
        $this->assertSame(
            InventionAttempts::needed(new Runs(self::RUNS_TO_INVENT), self::BASE_RUNS, self::BASE_PROBABILITY, null),
            InventionAttempts::needed(new Runs(self::RUNS_TO_INVENT), self::BASE_RUNS, self::BASE_PROBABILITY, null, new InventionSkills(0, 0, 0)),
        );
    }

    #[Group('issue-1711')]
    public function testExpectedBlueprintCopiesUseTheSkillsOfTheInventor(): void
    {
        $copies = InventionAttempts::expectedBlueprintCopies(44, self::BASE_PROBABILITY, null, new InventionSkills(4, 4, 4));

        $this->assertEqualsWithDelta(44 * 0.34 * (1 + 8 / 30 + 4 / 40), $copies, self::EXACT_PROBABILITY_DELTA);
    }

    #[Group('issue-1711')]
    public function testConfidenceUsesTheSkillsOfTheInventor(): void
    {
        $withoutSkills = InventionAttempts::copiesConfidence(30, new Runs(100), self::BASE_RUNS, self::BASE_PROBABILITY, null);
        $withSkills = InventionAttempts::copiesConfidence(30, new Runs(100), self::BASE_RUNS, self::BASE_PROBABILITY, null, new InventionSkills(4, 4, 4));

        $this->assertGreaterThan($withoutSkills->chance, $withSkills->chance);
        $this->assertLessThan($withoutSkills->attemptsForEightyPercent, $withSkills->attemptsForEightyPercent);
    }

    private static function process(): Decryptor
    {
        return new Decryptor(34204, new Multiplier(1.1), 0, 8, 6);
    }

    private static function slightlyImprovingDecryptor(): Decryptor
    {
        return new Decryptor(34204, new Multiplier(1.1), 1, 2, 3);
    }

    private static function oneExtraRunDecryptor(): Decryptor
    {
        return new Decryptor(34205, new Multiplier(1.1), 1, 2, 2);
    }

    private static function attainment(): Decryptor
    {
        return new Decryptor(34202, new Multiplier(1.8), 4, -1, 4);
    }

    private static function augmentation(): Decryptor
    {
        return new Decryptor(34203, new Multiplier(0.6), 9, -2, 2);
    }

    private static function optimizedAttainment(): Decryptor
    {
        return new Decryptor(34207, new Multiplier(1.9), 2, 1, -2);
    }
}
