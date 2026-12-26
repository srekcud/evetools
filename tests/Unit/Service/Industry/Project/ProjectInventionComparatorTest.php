<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\IndustryUserSettings;
use App\Entity\User;
use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Runs;
use App\Repository\IndustryUserSettingsRepository;
use App\Industry\Application\InventionSkillLevels;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\Project\ProjectInventionComparator;
use App\Service\Industry\Project\ProjectInventorSkills;
use App\Service\Industry\ProfitMarginService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ProjectInventionComparatorTest extends TestCase
{
    private const int HAMMERHEAD_II = 2_185;
    private const int ISHTAR = 12_005;
    private const int VEXOR = 626;
    private const int RIFTER = 587;
    private const int HECATE = 35_683;

    private ProfitMarginService&MockObject $profitMargin;
    private IndustryUserSettingsRepository&MockObject $settings;
    private User $owner;
    private InventorSkills&MockObject $inventorSkills;

    protected function setUp(): void
    {
        $this->profitMargin = $this->createMock(ProfitMarginService::class);
        $this->settings = $this->createMock(IndustryUserSettingsRepository::class);
        $this->owner = new User();
        $this->inventorSkills = $this->createMock(InventorSkills::class);
    }

    public function testProductThatIsNotInventedIsSkippedAndNeverAnalyzed(): void
    {
        $project = $this->projectOf([[self::VEXOR, 'Vexor', 3, 10, 20]]);
        $this->profitMargin->expects(self::never())->method('analyzeInvention');

        self::assertSame([], $this->comparator([])->compare($project, null));
    }

    public function testInventedProductIsAnalyzedAtTheRunsMeAndTeOfTheProjectForItsOwnerAndTheChosenInventor(): void
    {
        $project = $this->projectOf([[self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $inventor = new Character();
        $this->settings->method('findOneBy')->with(['user' => $this->owner])->willReturn(null);
        $received = [];
        $this->profitMargin->expects(self::once())->method('analyzeInvention')->willReturnCallback(
            function (...$arguments) use (&$received): array {
                $received = $arguments;

                return $this->analysisOf(self::HAMMERHEAD_II, []);
            },
        );

        $this->comparator([self::HAMMERHEAD_II])->compare($project, $inventor);

        self::assertSame(
            [self::HAMMERHEAD_II, 50, 2, 4, EveConstants::JITA_SOLAR_SYSTEM_ID, EveConstants::JITA_SOLAR_SYSTEM_ID, $this->owner, $inventor, null, []],
            $received,
        );
    }

    #[Group('issue-1490')]
    public function testRelicChosenOnTheProductIsTheRelicOfTheAnalysis(): void
    {
        $project = $this->projectOf([[self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $project->getItems()->first()->setInventionSourceTypeId(990_009);
        $this->settings->method('findOneBy')->willReturn(null);
        $relicTypeId = 'not analyzed';
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            function (...$arguments) use (&$relicTypeId): array {
                $relicTypeId = $arguments[8];

                return $this->analysisOf(self::HAMMERHEAD_II, []);
            },
        );

        $this->comparator([self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame(990_009, $relicTypeId);
    }

    #[Group('issue-1752')]
    public function testRelicProductWithoutAChosenRelicIsUnknownAndNeverAnalyzedWithTheDefaultRelic(): void
    {
        $project = $this->projectOf([[self::HECATE, 'Hecate', 10, 2, 4], [self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $this->settings->method('findOneBy')->willReturn(null);
        $analyzed = [];
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            function (int $typeId) use (&$analyzed): array {
                $analyzed[] = $typeId;

                return $this->analysisOf($typeId, []);
            },
        );

        $entries = $this->comparator([self::HECATE, self::HAMMERHEAD_II], [self::HECATE => [990_001, 990_002]])->compare($project, null);

        self::assertSame([self::HAMMERHEAD_II], $analyzed);
        self::assertSame(
            [self::HECATE, 10, 'relic_not_chosen', null, [], 'none'],
            [$entries[0]['typeId'], $entries[0]['runs'], $entries[0]['invention']['unknownReason'], $entries[0]['invention']['baseProbability'], $entries[0]['invention']['options'], $entries[0]['planningFallback']],
        );
        self::assertSame(self::HAMMERHEAD_II, $entries[1]['typeId']);
    }

    #[Group('issue-1752')]
    public function testRelicProductWithAChosenRelicIsAnalyzedWithIt(): void
    {
        $project = $this->projectOf([[self::HECATE, 'Hecate', 10, 2, 4]]);
        $project->getItems()->first()->setInventionSourceTypeId(990_002);
        $this->settings->method('findOneBy')->willReturn(null);
        $relicTypeId = 'not analyzed';
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            function (...$arguments) use (&$relicTypeId): array {
                $relicTypeId = $arguments[8];

                return $this->analysisOf(self::HECATE, []);
            },
        );

        $entries = $this->comparator([self::HECATE], [self::HECATE => [990_001, 990_002]])->compare($project, null);

        self::assertSame([990_002, null], [$relicTypeId, $entries[0]['invention']['unknownReason']]);
    }

    #[Group('issue-1576')]
    public function testEntryReportsTheEfficienciesIgnoredOfTheFirstLineAndTheOnesKept(): void
    {
        $project = $this->projectOf([
            [self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4],
            [self::ISHTAR, 'Ishtar', 2, 3, 6],
        ]);
        $project->getItems()->first()->setIgnoredMeLevel(5)->setIgnoredTeLevel(10);
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            fn (int $typeId): array => $this->analysisOf($typeId, []),
        );

        $entries = $this->comparator([self::HAMMERHEAD_II, self::ISHTAR])->compare($project, null);

        self::assertSame(['me' => 5, 'te' => 10, 'keptMe' => 2, 'keptTe' => 4], $entries[0]['ignoredEfficiency']);
        self::assertArrayHasKey('ignoredEfficiency', $entries[1]);
        self::assertNull($entries[1]['ignoredEfficiency']);
    }

    #[Group('issue-1576')]
    public function testEfficienciesIgnoredAreReadOnTheFirstLineOfTheProductOnly(): void
    {
        $project = $this->projectOf([
            [self::HAMMERHEAD_II, 'Hammerhead II', 3, 2, 4],
            [self::ISHTAR, 'Ishtar', 2, 4, 8],
            [self::HAMMERHEAD_II, 'Hammerhead II', 7, 2, 4],
        ]);
        $project->getItems()->last()->setIgnoredMeLevel(5)->setIgnoredTeLevel(10);
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            fn (int $typeId): array => $this->analysisOf($typeId, []),
        );

        $entries = $this->comparator([self::ISHTAR, self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame([self::HAMMERHEAD_II, self::ISHTAR], array_column($entries, 'typeId'));
        self::assertArrayHasKey('ignoredEfficiency', $entries[0]);
        self::assertNull($entries[0]['ignoredEfficiency']);
    }

    #[Group('issue-1576')]
    public function testProductOfARelicNotChosenReportsNoEfficiencyIgnored(): void
    {
        $project = $this->projectOf([[self::HECATE, 'Hecate', 10, 2, 4]]);
        $this->settings->method('findOneBy')->willReturn(null);

        $entries = $this->comparator([self::HECATE], [self::HECATE => [990_001, 990_002]])->compare($project, null);

        self::assertArrayHasKey('ignoredEfficiency', $entries[0]);
        self::assertNull($entries[0]['ignoredEfficiency']);
    }

    public function testFavoriteSystemsOfTheOwnerAndNoInventorAreForwardedToTheAnalysis(): void
    {
        $project = $this->projectOf([[self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $this->settings->method('findOneBy')->willReturn(
            (new IndustryUserSettings())->setFavoriteManufacturingSystemId(30_002_187)->setFavoriteReactionSystemId(30_000_144),
        );
        $received = [];
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            function (...$arguments) use (&$received): array {
                $received = $arguments;

                return $this->analysisOf(self::HAMMERHEAD_II, []);
            },
        );

        $this->comparator([self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame([30_002_187, 30_000_144, null], [$received[4], $received[5], $received[7]]);
    }

    public function testEntryCarriesTheProjectProductAndKeepsTheOptionsOfTheAnalysis(): void
    {
        $project = $this->projectOf([[self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturn($this->analysisOf(self::HAMMERHEAD_II, [
            $this->optionOf(null, 'No decryptor', 0.34, 10, 8.5, 5, 1_245_000.0, 0.0, 1_100_000.0, 0.0),
            $this->optionOf(34_201, 'Accelerant Decryptor', 0.51, 11, 5.0, 5, 980_000.0, 900_000.0, 1_050_000.0, -50_000.0),
        ]));

        $entries = $this->comparator([self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame(
            [
                [
                    'typeId' => self::HAMMERHEAD_II,
                    'typeName' => 'Hammerhead II',
                    'runs' => 50,
                    'me' => 2,
                    'te' => 4,
                    'selectedDecryptorTypeId' => null,
                    'planningFallback' => 'no_inventor',
                    'ignoredEfficiency' => null,
                    'invention' => [
                        'baseProbability' => 0.34,
                        'unknownReason' => null,
                        'datacores' => ['Datacore - Electronic Engineering', 'Datacore - Graviton Physics'],
                        'datacoresCostPerAttempt' => 74_000.0,
                        'inventor' => null,
                        'options' => [
                            $this->publicOptionOf(null, 'No decryptor', 0.34, 10, 8.5, 5, 1_245_000.0, 0.0, 1_100_000.0, 0.0),
                            $this->publicOptionOf(34_201, 'Accelerant Decryptor', 0.51, 11, 5.0, 5, 980_000.0, 900_000.0, 1_050_000.0, -50_000.0),
                        ],
                    ],
                ],
            ],
            $entries,
        );
    }

    public function testUnknownProbabilityAndCostsStayNullWithTheirReason(): void
    {
        $project = $this->projectOf([[self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4]]);
        $this->settings->method('findOneBy')->willReturn(null);
        $unknownOption = $this->optionOf(null, 'No decryptor', null, 10, null, 5, null, null, null, null);
        $analysis = $this->analysisOf(self::HAMMERHEAD_II, [$unknownOption]);
        $analysis['unknownReason'] = 'missing_inventor_skills';
        $this->profitMargin->method('analyzeInvention')->willReturn($analysis);

        $entry = $this->comparator([self::HAMMERHEAD_II])->compare($project, new Character())[0]['invention'];

        self::assertSame(
            ['missing_inventor_skills', null, null, null, null],
            [$entry['unknownReason'], $entry['options'][0]['probability'], $entry['options'][0]['expectedAttempts'], $entry['options'][0]['costPerUnit'], $entry['options'][0]['inventionCost']],
        );
    }

    public function testOnlyInventedProductsAreComparedInTheOrderOfTheProject(): void
    {
        $project = $this->projectOf([
            [self::ISHTAR, 'Ishtar', 2, 4, 8],
            [self::RIFTER, 'Rifter', 5, 10, 20],
            [self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4],
        ]);
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            fn (int $typeId): array => $this->analysisOf($typeId, []),
        );

        $entries = $this->comparator([self::ISHTAR, self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame([self::ISHTAR, self::HAMMERHEAD_II], array_column($entries, 'typeId'));
    }

    #[Group('issue-1706')]
    public function testLinesOfTheSameProductMakeOneEntryAnalyzedAtTheirTotalRunsAndKeepTheOrderOfTheFirstLine(): void
    {
        $project = $this->projectOf([
            [self::HAMMERHEAD_II, 'Hammerhead II', 3, 2, 4],
            [self::ISHTAR, 'Ishtar', 2, 4, 8],
            [self::HAMMERHEAD_II, 'Hammerhead II', 7, 2, 4],
        ]);
        $project->getItems()->first()->setInventionDecryptorTypeId(34_202);
        $project->getItems()->last()->setInventionDecryptorTypeId(34_202);
        $this->settings->method('findOneBy')->willReturn(null);
        $runsAnalyzed = [];
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            function (int $typeId, int $runs) use (&$runsAnalyzed): array {
                $runsAnalyzed[$typeId][] = $runs;

                return $this->analysisOf($typeId, []);
            },
        );

        $entries = $this->comparator([self::ISHTAR, self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame([self::HAMMERHEAD_II, self::ISHTAR], array_column($entries, 'typeId'));
        self::assertSame([10, 2], array_column($entries, 'runs'));
        self::assertSame([34_202, null], array_column($entries, 'selectedDecryptorTypeId'));
        self::assertSame([self::HAMMERHEAD_II => [10], self::ISHTAR => [2]], $runsAnalyzed);
    }

    #[Group('issue-1205')]
    public function testEntryReportsTheInventionDecryptorChosenOnTheProductAndNullForTheOthers(): void
    {
        $project = $this->projectOf([
            [self::ISHTAR, 'Ishtar', 2, 4, 8],
            [self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4],
        ]);
        $project->getItems()->last()->setInventionDecryptorTypeId(34_202);
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            fn (int $typeId): array => $this->analysisOf($typeId, []),
        );

        $entries = $this->comparator([self::ISHTAR, self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame([null, 34_202], array_column($entries, 'selectedDecryptorTypeId'));
    }

    #[Group('issue-1711')]
    public function testEntryReportsWhetherThePlanIgnoresTheSkillsOfTheInventorOfTheProject(): void
    {
        $project = $this->projectOf([
            [self::ISHTAR, 'Ishtar', 2, 4, 8],
            [self::HAMMERHEAD_II, 'Hammerhead II', 50, 2, 4],
        ]);
        $project->setInventionInventor(new Character());
        $this->settings->method('findOneBy')->willReturn(null);
        $this->profitMargin->method('analyzeInvention')->willReturnCallback(
            fn (int $typeId): array => $this->analysisOf($typeId, []),
        );
        $this->inventorSkills->method('levelsFor')->willReturnCallback(
            static fn (int $typeId): InventionSkillLevels => self::ISHTAR === $typeId ? new InventionSkillLevels(4, 4, 4) : new InventionSkillLevels(4, null, 4),
        );

        $entries = $this->comparator([self::ISHTAR, self::HAMMERHEAD_II])->compare($project, null);

        self::assertSame(['none', 'unknown_skills'], array_column($entries, 'planningFallback'));
    }

    /**
     * @param list<int>                $inventedTypeIds
     * @param array<int, list<int>>      $relicTypeIdsByProductTypeId
     */
    private function comparator(array $inventedTypeIds, array $relicTypeIdsByProductTypeId = []): ProjectInventionComparator
    {
        $inventions = $this->createMock(InventionCatalog::class);
        $inventions->method('inventionOf')->willReturnCallback(
            static fn (int $typeId): ?InventionRecipe => \in_array($typeId, $inventedTypeIds, true)
                ? new InventionRecipe(1_000 + $typeId, 2_000 + $typeId, 0.34, new Runs(10), [])
                : null,
        );

        $inventions->method('relicsOf')->willReturnCallback(
            static fn (int $typeId): array => array_map(
                static fn (int $relicTypeId): InventionRecipe => new InventionRecipe($relicTypeId, null, 0.34, new Runs(10), []),
                $relicTypeIdsByProductTypeId[$typeId] ?? [],
            ),
        );

        $decryptors = $this->createStub(Decryptors::class);
        $decryptors->method('all')->willReturn([]);

        return new ProjectInventionComparator($this->profitMargin, $inventions, $this->settings, $decryptors, new ProjectInventorSkills($this->inventorSkills));
    }

    /**
     * @param list<array{0: int, 1: string, 2: int, 3: int, 4: int}> $products typeId, name, runs, me, te
     */
    private function projectOf(array $products): IndustryProject
    {
        $project = (new IndustryProject())->setOwner($this->owner);
        foreach ($products as [$typeId, $name, $runs, $meLevel, $teLevel]) {
            $project->addItem(
                (new IndustryProjectProduct())->setTypeId($typeId)->setTypeName($name)->setRuns($runs)->setMeLevel($meLevel)->setTeLevel($teLevel),
            );
        }

        return $project;
    }

    /**
     * @param list<array<string, mixed>> $options
     *
     * @return array<string, mixed>
     */
    private function analysisOf(int $typeId, array $options): array
    {
        return [
            'baseProbability' => 0.34,
            'unknownReason' => null,
            'datacores' => ['Datacore - Electronic Engineering', 'Datacore - Graviton Physics'],
            'datacoresCostPerAttempt' => 74_000.0,
            'inventor' => null,
            'selectedDecryptorTypeId' => null,
            'selectedDecryptorName' => 'No decryptor',
            'options' => $options,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function optionOf(?int $decryptorTypeId, string $name, ?float $probability, int $runs, ?float $attempts, int $jobs, ?float $inventionCost, ?float $decryptorCost, ?float $costPerUnit, ?float $delta): array
    {
        return $this->publicOptionOf($decryptorTypeId, $name, $probability, $runs, $attempts, $jobs, $inventionCost, $decryptorCost, $costPerUnit, $delta);
    }

    /**
     * @return array<string, mixed>
     */
    private function publicOptionOf(?int $decryptorTypeId, string $name, ?float $probability, int $runs, ?float $attempts, int $jobs, ?float $inventionCost, ?float $decryptorCost, ?float $costPerUnit, ?float $delta): array
    {
        return [
            'decryptorTypeId' => $decryptorTypeId,
            'decryptorName' => $name,
            'me' => 2,
            'te' => 4,
            'runs' => $runs,
            'probability' => $probability,
            'inventionCost' => $inventionCost,
            'totalProductionCost' => $costPerUnit,
            'expectedAttempts' => $attempts,
            'manufacturingJobs' => $jobs,
            'decryptorCost' => $decryptorCost,
            'costPerUnit' => $costPerUnit,
            'costPerUnitDelta' => $delta,
        ];
    }
}
