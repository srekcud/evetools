<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\User;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Runs;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\ProfitMarginService;
use App\Service\Industry\Project\PastedEfficiencyInventionDecryptor;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1576')]
final class PastedEfficiencyInventionDecryptorTest extends TestCase
{
    private const int HAIL_L = 12_779;
    private const int PROTOTYPE_AMMUNITION_L = 990_003;
    private const int HECATE = 35_683;
    private const int RIFTER = 587;
    private const int TWIN_OF_OPTIMIZED_ATTAINMENT = 34_299;
    private const int HAIL_L_BASE_RUNS = 10;
    private const int PROTOTYPE_AMMUNITION_L_BASE_RUNS = 2;

    private ProfitMarginService&MockObject $profitMargin;
    private User $owner;

    protected function setUp(): void
    {
        $this->profitMargin = $this->createMock(ProfitMarginService::class);
        $this->owner = new User();
    }

    #[Group('issue-2182')]
    public function testTheInventionsOfTheDistinctProductsArePreloadedOnceForAllTheirCopies(): void
    {
        $inventions = $this->createMock(InventionCatalog::class);
        $inventions->expects(self::once())->method('preload')->with(self::identicalTo([self::RIFTER, self::HECATE]));

        $this->resolver($inventions)->resolve($this->owner, [
            $this->itemOf(self::RIFTER, 'Rifter', 10, 20, 1),
            $this->itemOf(self::RIFTER, 'Rifter', 10, 20, 2),
            $this->itemOf(self::HECATE, 'Hecate', 2, 4, 1),
        ], false);
    }

    public function testEfficienciesOfTheBlueprintCopyInventedWithoutDecryptorChangeNothing(): void
    {
        $this->profitMargin->expects(self::never())->method('analyzeInvention');
        $items = [$this->itemOf(self::HAIL_L, 'Hail L', 2, 4, 200)];

        $resolved = $this->resolver()->resolve($this->owner, $items, false);

        $this->assertItems($items, $resolved);
    }

    public function testEfficienciesOfAttainmentChooseItWithoutAnalysisAndKeepTheEfficienciesTyped(): void
    {
        $this->profitMargin->expects(self::never())->method('analyzeInvention');

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 1, 8, 200)], false);

        $this->assertItems([$this->itemOf(self::HAIL_L, 'Hail L', 1, 8, 200) + ['inventionDecryptorTypeId' => InMemoryDecryptors::ATTAINMENT]], $resolved);
    }

    public function testEfficienciesOfAugmentationChooseIt(): void
    {
        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 0, 6, 35)], false);

        $this->assertItems([$this->itemOf(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 0, 6, 35) + ['inventionDecryptorTypeId' => InMemoryDecryptors::AUGMENTATION]], $resolved);
    }

    public function testTwoDecryptorsGivingTheEfficienciesTypedLeaveTheCheapestInventionForTheRunsOfTheItem(): void
    {
        $received = [];
        $this->profitMargin->expects(self::once())->method('analyzeInvention')->willReturnCallback(
            function (int $typeId, int $runs) use (&$received): array {
                $received = [$typeId, $runs];

                return $this->analysisOf([
                    $this->optionOf(null, 1_500_000.0),
                    $this->optionOf(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, 900_000.0),
                    $this->optionOf(self::TWIN_OF_OPTIMIZED_ATTAINMENT, 700_000.0),
                ]);
            },
        );

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 3, 2, 200)], false);

        $this->assertSame([self::HAIL_L, 200], $received);
        $this->assertSame(self::TWIN_OF_OPTIMIZED_ATTAINMENT, $resolved[0]['inventionDecryptorTypeId']);
        $this->assertSame([3, 2], [$resolved[0]['meLevel'], $resolved[0]['teLevel']]);
    }

    public function testDecryptorWithTheLowestInventionCostWinsEvenWithTheHigherTypeId(): void
    {
        $this->profitMargin->method('analyzeInvention')->willReturn($this->analysisOf([
            $this->optionOf(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, 700_000.0),
            $this->optionOf(self::TWIN_OF_OPTIMIZED_ATTAINMENT, 900_000.0),
        ]));

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 3, 2, 200)], false);

        $this->assertSame(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, $resolved[0]['inventionDecryptorTypeId']);
    }

    public function testTwoDecryptorsAtTheSameInventionCostLeaveTheSmallestTypeId(): void
    {
        $this->profitMargin->method('analyzeInvention')->willReturn($this->analysisOf([
            $this->optionOf(self::TWIN_OF_OPTIMIZED_ATTAINMENT, 800_000.0),
            $this->optionOf(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, 800_000.0),
        ]));

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 3, 2, 200)], false);

        $this->assertSame(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, $resolved[0]['inventionDecryptorTypeId']);
    }

    public function testUnknownInventionCostComesAfterAKnownCostWhateverTheTypeId(): void
    {
        $this->profitMargin->method('analyzeInvention')->willReturn($this->analysisOf([
            $this->optionOf(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, null),
            $this->optionOf(self::TWIN_OF_OPTIMIZED_ATTAINMENT, 950_000.0),
        ]));

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 3, 2, 200)], false);

        $this->assertSame(self::TWIN_OF_OPTIMIZED_ATTAINMENT, $resolved[0]['inventionDecryptorTypeId']);
    }

    public function testNoKnownInventionCostLeavesTheSmallestTypeIdWithoutError(): void
    {
        $this->profitMargin->method('analyzeInvention')->willReturn($this->analysisOf([
            $this->optionOf(self::TWIN_OF_OPTIMIZED_ATTAINMENT, null),
            $this->optionOf(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, null),
        ]));

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 3, 2, 200)], false);

        $this->assertSame(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, $resolved[0]['inventionDecryptorTypeId']);
    }

    public function testEfficienciesTypedThatNoDecryptorGivesAlignTheItemOnTheBlueprintInventedWithoutDecryptorAndKeepTheGap(): void
    {
        $this->profitMargin->expects(self::never())->method('analyzeInvention');

        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 5, 10, 200)], false);

        $this->assertItems([$this->itemOf(self::HAIL_L, 'Hail L', 2, 4, 200) + ['ignoredMeLevel' => 5, 'ignoredTeLevel' => 10]], $resolved);
        $this->assertArrayNotHasKey('inventionDecryptorTypeId', $resolved[0]);
    }

    public function testMaterialEfficiencyGivenByADecryptorWithAnotherTimeEfficiencyIsAGap(): void
    {
        $resolved = $this->resolver()->resolve($this->owner, [$this->itemOf(self::HAIL_L, 'Hail L', 1, 2, 200)], false);

        $this->assertSame([2, 4, 1, 2], [$resolved[0]['meLevel'], $resolved[0]['teLevel'], $resolved[0]['ignoredMeLevel'], $resolved[0]['ignoredTeLevel']]);
        $this->assertArrayNotHasKey('inventionDecryptorTypeId', $resolved[0]);
    }

    public function testProductWithoutInventionIsUnchanged(): void
    {
        $items = [$this->itemOf(self::RIFTER, 'Rifter', 10, 20, 3)];

        $resolved = $this->resolver()->resolve($this->owner, $items, false);

        $this->assertItems($items, $resolved);
    }

    public function testProductOfARelicNotChosenIsUnchanged(): void
    {
        $inventions = $this->createStub(InventionCatalog::class);
        $inventions->method('inventionOf')->willReturn(null);
        $items = [$this->itemOf(self::HECATE, 'Hecate', 5, 10, 10)];

        $resolved = $this->resolver($inventions)->resolve($this->owner, $items, false);

        $this->assertItems($items, $resolved);
    }

    public function testProjectExcludingTheInventionKeepsTheEfficienciesTypedWhateverTheyAre(): void
    {
        $items = [
            $this->itemOf(self::HAIL_L, 'Hail L', 5, 10, 200),
            $this->itemOf(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 1, 8, 35),
        ];

        $resolved = $this->resolver()->resolve($this->owner, $items, true);

        $this->assertItems($items, $resolved);
    }

    public function testItemWithADecryptorAlreadyGivenIsUnchanged(): void
    {
        $items = [$this->itemOf(self::HAIL_L, 'Hail L', 5, 10, 200) + ['inventionDecryptorTypeId' => InMemoryDecryptors::ATTAINMENT]];

        $resolved = $this->resolver()->resolve($this->owner, $items, false);

        $this->assertItems($items, $resolved);
    }

    public function testItemWithARelicChosenIsResolvedWithTheInventionOfThatRelic(): void
    {
        $relicTypeId = 990_009;
        $inventions = new InMemoryInventionCatalog([], [self::HECATE => [new InventionRecipe($relicTypeId, null, 0.34, new Runs(1), [])]]);
        $items = [$this->itemOf(self::HECATE, 'Hecate', 0, 6, 10) + ['inventionSourceTypeId' => $relicTypeId]];

        $resolved = $this->resolver($inventions)->resolve($this->owner, $items, false);

        $this->assertItems([$items[0] + ['inventionDecryptorTypeId' => InMemoryDecryptors::AUGMENTATION]], $resolved);
    }

    public function testItemsAreResolvedOneByOneAndKeepTheirOrder(): void
    {
        $resolved = $this->resolver()->resolve($this->owner, [
            $this->itemOf(self::RIFTER, 'Rifter', 10, 20, 3),
            $this->itemOf(self::HAIL_L, 'Hail L', 1, 8, 200),
            $this->itemOf(self::PROTOTYPE_AMMUNITION_L, 'Prototype Ammunition L', 5, 10, 35),
        ], false);

        $this->assertSame([self::RIFTER, self::HAIL_L, self::PROTOTYPE_AMMUNITION_L], array_column($resolved, 'typeId'));
        $this->assertSame([null, InMemoryDecryptors::ATTAINMENT, null], array_map(static fn (array $item): ?int => $item['inventionDecryptorTypeId'] ?? null, $resolved));
        $this->assertSame([null, null, 5], array_map(static fn (array $item): ?int => $item['ignoredMeLevel'] ?? null, $resolved));
    }

    public function testTwoLinesOfTheSameProductGettingTwoDecryptorsAllFollowTheDecryptorOfTheFirstLine(): void
    {
        $resolved = $this->resolver()->resolve($this->owner, [
            $this->itemOf(self::HAIL_L, 'Hail L', 1, 8, 200),
            $this->itemOf(self::HAIL_L, 'Hail L', 0, 6, 50),
        ], false);

        $this->assertSame([InMemoryDecryptors::ATTAINMENT, InMemoryDecryptors::ATTAINMENT], array_column($resolved, 'inventionDecryptorTypeId'));
        $this->assertSame([[1, 8], [1, 8]], array_map(static fn (array $item): array => [$item['meLevel'], $item['teLevel']], $resolved));
    }

    private function resolver(?InventionCatalog $inventions = null): PastedEfficiencyInventionDecryptor
    {
        $settings = $this->createStub(IndustryUserSettingsRepository::class);
        $settings->method('findOneBy')->willReturn(null);

        return new PastedEfficiencyInventionDecryptor(
            new InMemoryDecryptors([
                new Decryptor(InMemoryDecryptors::ATTAINMENT, new Multiplier(1.8), 4, -1, 4),
                new Decryptor(InMemoryDecryptors::AUGMENTATION, new Multiplier(0.6), 9, -2, 2),
                new Decryptor(InMemoryDecryptors::OPTIMIZED_ATTAINMENT, new Multiplier(1.9), 2, 1, -2),
                new Decryptor(self::TWIN_OF_OPTIMIZED_ATTAINMENT, new Multiplier(1.3), 5, 1, -2),
            ]),
            $inventions ?? new InMemoryInventionCatalog([
                self::HAIL_L => new InventionRecipe(1_000 + self::HAIL_L, 2_000 + self::HAIL_L, 0.34, new Runs(self::HAIL_L_BASE_RUNS), []),
                self::PROTOTYPE_AMMUNITION_L => new InventionRecipe(1_000 + self::PROTOTYPE_AMMUNITION_L, 2_000 + self::PROTOTYPE_AMMUNITION_L, 0.5, new Runs(self::PROTOTYPE_AMMUNITION_L_BASE_RUNS), []),
            ]),
            $this->profitMargin,
            $settings,
        );
    }

    private function itemOf(int $typeId, string $typeName, int $meLevel, int $teLevel, int $runs): array
    {
        return ['typeId' => $typeId, 'typeName' => $typeName, 'meLevel' => $meLevel, 'teLevel' => $teLevel, 'runs' => $runs];
    }

    private function optionOf(?int $decryptorTypeId, ?float $inventionCost): array
    {
        return ['decryptorTypeId' => $decryptorTypeId, 'inventionCost' => $inventionCost];
    }

    private function analysisOf(array $options): array
    {
        return ['baseProbability' => 0.34, 'unknownReason' => null, 'options' => $options];
    }

    private function assertItems(array $expected, array $actual): void
    {
        $sorted = static function (array $items): array {
            foreach ($items as &$item) {
                ksort($item);
            }

            return $items;
        };

        $this->assertSame($sorted($expected), $sorted($actual));
    }
}
