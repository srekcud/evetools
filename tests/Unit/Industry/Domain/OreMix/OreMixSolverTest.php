<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain\OreMix;

use App\Industry\Domain\OreMix\MineralNeed;
use App\Industry\Domain\OreMix\OreLot;
use App\Industry\Domain\OreMix\OreMix;
use App\Industry\Domain\OreMix\OreMixSolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OreMixSolver::class)]
#[Group('issue-1804')]
final class OreMixSolverTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int ISOGEN = 37;
    private const int MEGACYTE = 40;
    private const int FIRST_ORE = 62516;
    private const int SECOND_ORE = 62520;
    private const float ISK_TOLERANCE = 0.001;

    public function testTwoOresCoverTwoMineralsWithLotsRoundedUpAndSurplusReported(): void
    {
        $this->assertMix(
            lots: [self::FIRST_ORE => 7, self::SECOND_ORE => 3],
            direct: [],
            surplus: [self::TRITANIUM => 60, self::PYERITE => 10],
            totalCost: 4940.0,
            mix: $this->solveTritaniumAndPyerite(pyeriteQuantity: 200),
        );
    }

    public function testASharedOreAloneCoversBothMineralsWithoutSurplus(): void
    {
        $this->assertMix(
            lots: [self::FIRST_ORE => 10],
            direct: [],
            surplus: [],
            totalCost: 5000.0,
            mix: $this->solveTritaniumAndPyerite(pyeriteQuantity: 300),
        );
    }

    public function testAnOreCheaperThanTheDirectPurchaseReplacesIt(): void
    {
        $mix = (new OreMixSolver())->solve(
            [new OreLot(self::FIRST_ORE, 100, [self::PYERITE => 250.0], 1000.0)],
            [new MineralNeed(self::PYERITE, 900, 7.0)],
        );

        $this->assertMix([self::FIRST_ORE => 4], [], [self::PYERITE => 100], 4000.0, $mix);
    }

    public function testAnOreDearerThanTheDirectPurchaseIsNotBought(): void
    {
        $mix = (new OreMixSolver())->solve(
            [new OreLot(self::FIRST_ORE, 100, [self::MEXALLON => 10.0], 450.0)],
            [new MineralNeed(self::MEXALLON, 450, 40.0)],
        );

        $this->assertMix([], [self::MEXALLON => 450], [], 18000.0, $mix);
    }

    public function testAMineralWithoutDirectPurchaseIsCoveredByTheOnlyOreThatGivesIt(): void
    {
        $mix = (new OreMixSolver())->solve(
            [
                new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 400.0], 10.0),
                new OreLot(self::SECOND_ORE, 100, [self::ISOGEN => 50.0], 9000.0),
            ],
            [new MineralNeed(self::ISOGEN, 130, null)],
        );

        $this->assertMix([self::SECOND_ORE => 3], [], [self::ISOGEN => 20], 27000.0, $mix);
    }

    public function testThereIsNoMixOnceAMineralHasNeitherDirectPurchaseNorOre(): void
    {
        $tritaniumOre = new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 400.0], 1200.0);
        $isogenOre = new OreLot(self::SECOND_ORE, 100, [self::ISOGEN => 50.0], 9000.0);
        $needs = [
            new MineralNeed(self::TRITANIUM, 800, 5.0),
            new MineralNeed(self::ISOGEN, 100, null),
        ];

        self::assertNotNull((new OreMixSolver())->solve([$tritaniumOre, $isogenOre], $needs));
        self::assertNull((new OreMixSolver())->solve([$tritaniumOre], $needs));
    }

    public function testARareMineralIsBoughtDirectlyWhileAnOreCoversTheOther(): void
    {
        $mix = (new OreMixSolver())->solve(
            [
                new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 400.0], 1200.0),
                new OreLot(self::SECOND_ORE, 100, [self::MEGACYTE => 2.0], 9000.0),
            ],
            [
                new MineralNeed(self::TRITANIUM, 2000, 5.0),
                new MineralNeed(self::MEGACYTE, 15, 3000.0),
            ],
        );

        $this->assertMix([self::FIRST_ORE => 5], [self::MEGACYTE => 15], [], 51000.0, $mix);
    }

    public function testAUnitLostWhenEachOreOutputIsRoundedDownIsBoughtDirectly(): void
    {
        $mix = (new OreMixSolver())->solve(
            $this->oresLosingOneTritaniumToRounding(),
            [
                new MineralNeed(self::TRITANIUM, 100, 5.0),
                new MineralNeed(self::PYERITE, 10, 20.0),
            ],
        );

        $this->assertMix(
            [self::FIRST_ORE => 1, self::SECOND_ORE => 5],
            [self::TRITANIUM => 1],
            [],
            333.5,
            $mix,
        );
    }

    public function testEveryMineralStaysCoveredAfterRoundingWithoutDirectPurchase(): void
    {
        $ores = $this->oresLosingOneTritaniumToRounding();
        $needs = [
            new MineralNeed(self::TRITANIUM, 100, null),
            new MineralNeed(self::PYERITE, 10, null),
        ];

        $mix = (new OreMixSolver())->solve($ores, $needs);

        self::assertNotNull($mix);
        self::assertSame([], $mix->directQuantityByTypeId);
        foreach ($needs as $need) {
            self::assertGreaterThanOrEqual($need->quantity, $this->mineralOutput($mix, $ores, $need->typeId));
        }
    }

    public function testAMineralNeededInZeroQuantityTriggersNoPurchase(): void
    {
        $mix = (new OreMixSolver())->solve(
            [
                new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 250.0], 500.0),
                new OreLot(self::SECOND_ORE, 100, [self::PYERITE => 300.0], 100.0),
            ],
            [
                new MineralNeed(self::TRITANIUM, 1000, 3.0),
                new MineralNeed(self::PYERITE, 0, 9.0),
            ],
        );

        $this->assertMix([self::FIRST_ORE => 4], [], [], 2000.0, $mix);
    }

    private function solveTritaniumAndPyerite(int $pyeriteQuantity): ?OreMix
    {
        return (new OreMixSolver())->solve(
            [
                new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 100.0, self::PYERITE => 30.0], 500.0),
                new OreLot(self::SECOND_ORE, 100, [self::TRITANIUM => 120.0], 480.0),
            ],
            [
                new MineralNeed(self::TRITANIUM, 1000, 5.0),
                new MineralNeed(self::PYERITE, $pyeriteQuantity, 12.0),
            ],
        );
    }

    private function oresLosingOneTritaniumToRounding(): array
    {
        return [
            new OreLot(self::FIRST_ORE, 100, [self::TRITANIUM => 10.5, self::PYERITE => 10.0], 60.0),
            new OreLot(self::SECOND_ORE, 100, [self::TRITANIUM => 17.9], 53.7),
        ];
    }

    private function mineralOutput(OreMix $mix, array $ores, int $mineralTypeId): int
    {
        $output = 0;
        foreach ($ores as $ore) {
            if (isset($mix->lotsByOreTypeId[$ore->oreTypeId], $ore->mineralsPerLot[$mineralTypeId])) {
                $output += (int) floor($mix->lotsByOreTypeId[$ore->oreTypeId] * $ore->mineralsPerLot[$mineralTypeId]);
            }
        }

        return $output;
    }

    private function assertMix(array $lots, array $direct, array $surplus, float $totalCost, ?OreMix $mix): void
    {
        self::assertNotNull($mix);
        self::assertEquals($lots, $mix->lotsByOreTypeId);
        self::assertEquals($direct, $mix->directQuantityByTypeId);
        self::assertEquals($surplus, $mix->surplusByTypeId);
        self::assertEqualsWithDelta($totalCost, $mix->totalCost, self::ISK_TOLERANCE);
    }
}
