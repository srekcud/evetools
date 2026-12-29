<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\IndustryProject;
use App\Entity\ProjectProductionSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectProductionSettings::class)]
#[Group('issue-1934')]
final class ProjectProductionSettingsTest extends TestCase
{
    private const float MINIMUM_OUTSIDE_SAVING_IN_ISK = 125000.0;

    public function testDefaultsMatchTheValuesOfAFreshProject(): void
    {
        $productionSettings = ProjectProductionSettings::defaults();

        self::assertSame([], $productionSettings->getWorkStations());
        self::assertFalse($productionSettings->isAcceptsOutsideFavoriteSystem());
        self::assertSame(IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING, $productionSettings->getMinimumOutsideSaving());
        self::assertFalse($productionSettings->isExcludesInvention());
        self::assertNull($productionSettings->getProducerCharacterIds());
        self::assertSame([], $productionSettings->getBlacklistGroupIds());
        self::assertSame([], $productionSettings->getBlacklistTypeIds());
        self::assertNull($productionSettings->getLineRentalRatesOverride());
    }

    public function testDefaultsReturnANewInstanceOnEveryCall(): void
    {
        self::assertNotSame(ProjectProductionSettings::defaults(), ProjectProductionSettings::defaults());
    }

    public function testBlacklistTypeIdsAreDeduplicatedKeepingTheOrderOfEntryAndAZeroIsNotRefused(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withBlacklistTypeIds([34, 34, 35, 0]);

        self::assertSame([34, 35, 0], $productionSettings->getBlacklistTypeIds());
    }

    public function testBlacklistTypeIdsAreReindexedWhenADuplicateIsNotTheLastOne(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withBlacklistTypeIds([34, 35, 34, 36]);

        self::assertSame([34, 35, 36], $productionSettings->getBlacklistTypeIds());
    }

    public function testBlacklistGroupIdsAreDeduplicatedReindexedAndAZeroIsNotRefused(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withBlacklistGroupIds([334, 18, 334, 0, 18]);

        self::assertSame([334, 18, 0], $productionSettings->getBlacklistGroupIds());
    }

    public function testChangingTheTypeBlacklistKeepsTheGroupBlacklist(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()
            ->withBlacklistGroupIds([334])
            ->withBlacklistTypeIds([34]);

        self::assertSame([[334], [34]], [$productionSettings->getBlacklistGroupIds(), $productionSettings->getBlacklistTypeIds()]);
    }

    public function testAnEmptyBlacklistClearsTheBlacklist(): void
    {
        $blacklisting = ProjectProductionSettings::defaults()->withBlacklistTypeIds([34]);
        $productionSettings = $blacklisting->withBlacklistTypeIds([]);

        self::assertSame([34], $blacklisting->getBlacklistTypeIds());
        self::assertSame([], $productionSettings->getBlacklistTypeIds());
    }

    public function testWorkStationsKeepTheStationsOfEachActivity(): void
    {
        $workStations = [
            'manufacturing' => ['structureId' => '1042000000001', 'recommendedStructureId' => '1042000000002'],
            'reaction' => ['structureId' => '1042000000003', 'recommendedStructureId' => null],
        ];

        $productionSettings = ProjectProductionSettings::defaults()->withWorkStations($workStations);

        self::assertSame($workStations, $productionSettings->getWorkStations());
    }

    public function testEmptyWorkStationsAreReadBackAsAnEmptyList(): void
    {
        $withStations = ProjectProductionSettings::defaults()
            ->withWorkStations(['manufacturing' => ['structureId' => '1042000000001', 'recommendedStructureId' => null]]);
        $productionSettings = $withStations->withWorkStations([]);

        self::assertSame(['manufacturing'], array_keys($withStations->getWorkStations()));
        self::assertSame([], $productionSettings->getWorkStations());
    }

    public function testProducerCharacterIdsKeepTheListTheyAreGiven(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withProducerCharacterIds([90000007, 90000009]);

        self::assertSame([90000007, 90000009], $productionSettings->getProducerCharacterIds());
    }

    public function testProducerCharacterIdsAcceptNullMeaningAllTheCharactersOfTheOwner(): void
    {
        $restricted = ProjectProductionSettings::defaults()->withProducerCharacterIds([90000007]);
        $productionSettings = $restricted->withProducerCharacterIds(null);

        self::assertSame([90000007], $restricted->getProducerCharacterIds());
        self::assertNull($productionSettings->getProducerCharacterIds());
    }

    public function testAnEmptyListOfProducerCharacterIdsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withProducerCharacterIds([]);
    }

    public function testDuplicateProducerCharacterIdsAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withProducerCharacterIds([90000007, 90000007]);
    }

    public function testAProducerCharacterIdOfZeroIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withProducerCharacterIds([0]);
    }

    public function testANegativeProducerCharacterIdIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withProducerCharacterIds([90000007, -1]);
    }

    public function testLineRentalRatesOverrideAcceptDecimalRates(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withLineRentalRatesOverride(['manufacturing' => 1.5, 'reaction' => 2]);

        self::assertSame(['manufacturing' => 1.5, 'reaction' => 2], $productionSettings->getLineRentalRatesOverride());
    }

    public function testLineRentalRatesOverrideAcceptZeroAndNull(): void
    {
        $free = ProjectProductionSettings::defaults()->withLineRentalRatesOverride(['manufacturing' => 0]);
        $inherited = $free->withLineRentalRatesOverride(null);

        self::assertSame(['manufacturing' => 0], $free->getLineRentalRatesOverride());
        self::assertNull($inherited->getLineRentalRatesOverride());
    }

    public function testANegativeLineRentalRateIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withLineRentalRatesOverride(['manufacturing' => -1]);
    }

    public function testALineRentalRateThatIsNotANumberIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withLineRentalRatesOverride(['manufacturing' => NAN]);
    }

    public function testALineRentalRateThatIsInfiniteIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withLineRentalRatesOverride(['reaction' => INF]);
    }

    public function testMinimumOutsideSavingKeepsTheValueItIsGiven(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK);

        self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $productionSettings->getMinimumOutsideSaving());
    }

    public function testMinimumOutsideSavingOfZeroIsAccepted(): void
    {
        $productionSettings = ProjectProductionSettings::defaults()->withMinimumOutsideSaving(0.0);

        self::assertSame(0.0, $productionSettings->getMinimumOutsideSaving());
    }

    public function testNegativeMinimumOutsideSavingIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withMinimumOutsideSaving(-0.01);
    }

    public function testMinimumOutsideSavingThatIsNotANumberIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withMinimumOutsideSaving(NAN);
    }

    public function testInfiniteMinimumOutsideSavingIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProjectProductionSettings::defaults()->withMinimumOutsideSaving(INF);
    }

    public function testTheOutsideFavoriteSystemAcceptanceAndTheInventionExclusionAreSwitchedIndependently(): void
    {
        $accepting = ProjectProductionSettings::defaults()->withAcceptsOutsideFavoriteSystem(true);
        $excluding = $accepting->withExcludesInvention(true);

        self::assertSame([true, false], [$accepting->isAcceptsOutsideFavoriteSystem(), $accepting->isExcludesInvention()]);
        self::assertSame([true, true], [$excluding->isAcceptsOutsideFavoriteSystem(), $excluding->isExcludesInvention()]);
    }

    public function testEveryChangeKeepsTheOtherSettings(): void
    {
        $workStations = ['manufacturing' => ['structureId' => '1042000000001', 'recommendedStructureId' => null]];

        $productionSettings = ProjectProductionSettings::defaults()
            ->withWorkStations($workStations)
            ->withAcceptsOutsideFavoriteSystem(true)
            ->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK)
            ->withExcludesInvention(true)
            ->withProducerCharacterIds([90000007])
            ->withBlacklistGroupIds([334])
            ->withBlacklistTypeIds([34])
            ->withLineRentalRatesOverride(['manufacturing' => 1.5]);

        self::assertSame($workStations, $productionSettings->getWorkStations());
        self::assertTrue($productionSettings->isAcceptsOutsideFavoriteSystem());
        self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $productionSettings->getMinimumOutsideSaving());
        self::assertTrue($productionSettings->isExcludesInvention());
        self::assertSame([90000007], $productionSettings->getProducerCharacterIds());
        self::assertSame([334], $productionSettings->getBlacklistGroupIds());
        self::assertSame([34], $productionSettings->getBlacklistTypeIds());
        self::assertSame(['manufacturing' => 1.5], $productionSettings->getLineRentalRatesOverride());
    }

    public function testEveryChangeReturnsANewInstanceAndLeavesTheOriginalUntouched(): void
    {
        $original = ProjectProductionSettings::defaults()->withBlacklistTypeIds([34])->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK);

        $changed = $original
            ->withBlacklistTypeIds([35])
            ->withMinimumOutsideSaving(1.0)
            ->withExcludesInvention(true);

        self::assertNotSame($original, $changed);
        self::assertSame([34], $original->getBlacklistTypeIds());
        self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $original->getMinimumOutsideSaving());
        self::assertFalse($original->isExcludesInvention());
        self::assertSame([[35], 1.0, true], [$changed->getBlacklistTypeIds(), $changed->getMinimumOutsideSaving(), $changed->isExcludesInvention()]);
    }

    public function testEachChangeAppliedDirectlyToTheOriginalLeavesItUntouched(): void
    {
        $original = ProjectProductionSettings::defaults();

        $original->withAcceptsOutsideFavoriteSystem(true);
        $original->withMinimumOutsideSaving(1.0);
        $original->withBlacklistGroupIds([18]);
        $original->withBlacklistTypeIds([34]);
        $original->withExcludesInvention(true);

        self::assertFalse($original->isAcceptsOutsideFavoriteSystem());
        self::assertSame(IndustryProject::DEFAULT_MINIMUM_OUTSIDE_SAVING, $original->getMinimumOutsideSaving());
        self::assertSame([], $original->getBlacklistGroupIds());
        self::assertSame([], $original->getBlacklistTypeIds());
        self::assertFalse($original->isExcludesInvention());
    }

    public function testARefusedChangeLeavesTheOriginalUntouched(): void
    {
        $original = ProjectProductionSettings::defaults()->withMinimumOutsideSaving(self::MINIMUM_OUTSIDE_SAVING_IN_ISK);

        try {
            $original->withMinimumOutsideSaving(-1.0);
            self::fail('A negative minimum outside saving must be refused');
        } catch (\InvalidArgumentException) {
            self::assertSame(self::MINIMUM_OUTSIDE_SAVING_IN_ISK, $original->getMinimumOutsideSaving());
        }
    }
}
