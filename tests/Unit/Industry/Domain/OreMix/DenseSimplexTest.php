<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\OreMix;

use App\Industry\Domain\OreMix\DenseSimplex;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(DenseSimplex::class)]
#[Group('issue-1804')]
final class DenseSimplexTest extends TestCase
{
    private const float TOLERANCE = 1e-6;

    public function testTheShadowPriceOfEveryConstraintIsReturnedInConstraintOrder(): void
    {
        $this->assertMultipliers(
            [0.0, 1.5, 1.0],
            [3.0, 5.0],
            [[1.0, 0.0], [0.0, 2.0], [3.0, 2.0]],
            [4.0, 12.0, 18.0],
        );
    }

    public function testADegenerateProblemConvergesToItsOptimumWithoutCycling(): void
    {
        $this->assertMultipliers(
            [0.0, 1.5, 0.05],
            [0.75, -150.0, 0.02, -6.0],
            [[0.25, -60.0, -0.04, 9.0], [0.5, -90.0, -0.02, 3.0], [0.0, 0.0, 1.0, 0.0]],
            [0.0, 0.0, 1.0],
        );
    }

    public function testAConstraintWithAZeroLimitCarriesTheWholeValueOfItsVariable(): void
    {
        $this->assertMultipliers([7.0], [7.0], [[1.0]], [0.0]);
    }

    public function testAVariableThatLosesValueLeavesEveryConstraintFree(): void
    {
        $this->assertMultipliers([0.0], [-3.0], [[1.0]], [5.0]);
    }

    public function testOfTwoIdenticalConstraintsTheFirstOneCarriesTheWholePrice(): void
    {
        $this->assertMultipliers([1.0, 0.0], [1.0], [[1.0], [1.0]], [1.0, 1.0]);
    }

    public function testOnlyTheTightestOfTwoConstraintsOnAVariableHasAPrice(): void
    {
        $this->assertMultipliers([1.0, 0.0], [1.0], [[1.0], [1.0]], [2.0, 5.0]);
    }

    public function testATieBetweenConstraintsAlreadyAtTheirLimitIsBrokenByTheLowestBasicVariable(): void
    {
        $this->assertMultipliers([2.0, 0.0], [2.0], [[1.0], [3.0]], [0.0, 0.0]);
        $this->assertMultipliers([0.0, 3.0], [4.0, 3.0], [[-1.0, 1.0], [2.0, 1.0]], [0.0, 0.0]);
        $this->assertMultipliers([0.0, 1.0], [1.0, 3.0], [[-1.0, 0.0], [2.0, 3.0]], [0.0, 1.0]);
    }

    public function testRatiosApartByTheToleranceAreTied(): void
    {
        $this->assertMultipliers([1.0, 0.0], [1.0], [[1.0], [0.5]], [1e-9, 0.0]);
        $this->assertMultipliers([0.0, 3.0], [1.0, 3.0], [[0.0, 2.0], [1.0, 1.0]], [0.0, 1e-9]);
    }

    public function testACoefficientAtTheToleranceCannotCarryThePivot(): void
    {
        self::assertNull((new DenseSimplex())->maximize([1.0], [[1e-9]], [1.0]));
    }

    public function testAValueAtTheToleranceIsNotWorthPursuing(): void
    {
        $this->assertMultipliers([0.0], [1e-9], [[0.0]], [1.0]);
    }

    public function testAnObjectiveWorthNothingLeavesEveryConstraintFree(): void
    {
        $this->assertMultipliers([0.0], [0.0], [[1.0]], [5.0]);
    }

    public function testAValueNegligibleNextToTheLargestOneIsIgnored(): void
    {
        $multipliers = (new DenseSimplex())->maximize([1e10, 1.0], [[1.0, 0.0]], [1.0]);

        self::assertNotNull($multipliers);
        self::assertEqualsWithDelta([1e10], $multipliers, self::TOLERANCE);
    }

    public function testTheObjectiveValueColumnNeverEntersTheBasis(): void
    {
        $multipliers = (new DenseSimplex())->maximize(
            [1.0, 1.0, 2.9e-9],
            [[1e9, 0.0, 0.0], [0.0, 2e9, 0.0], [1e11, 2e11, 200.0]],
            [1.0, 1.0, 1.0],
        );

        self::assertNotNull($multipliers);
        self::assertEqualsWithDelta([0.0, 0.0, 1.45e-11], $multipliers, 1e-15);
    }

    public function testAnUnboundedProblemHasNoSolution(): void
    {
        self::assertNull((new DenseSimplex())->maximize([1.0], [[-1.0]], [1.0]));
    }

    public function testAVariableNoConstraintLimitsHasNoSolution(): void
    {
        self::assertNull((new DenseSimplex())->maximize([4.0, 2.0], [[1.0, 0.0]], [8.0]));
    }

    public function testANegativeLimitIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Constraint 1 has a negative limit.');

        (new DenseSimplex())->maximize([1.0], [[1.0], [1.0]], [2.0, -0.5]);
    }

    private function assertMultipliers(array $expected, array $objective, array $constraints, array $limits): void
    {
        $multipliers = (new DenseSimplex())->maximize($objective, $constraints, $limits);

        self::assertNotNull($multipliers);
        self::assertEqualsWithDelta($expected, $multipliers, self::TOLERANCE);
    }
}
