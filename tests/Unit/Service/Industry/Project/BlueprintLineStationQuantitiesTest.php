<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Enum\StructureAccessStatus;
use App\Exception\TypeMissingFromSdeException;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Service\Industry\Project\Haul\HaulLegs;
use App\Service\Industry\Project\Haul\HaulLegsBuilder;
use App\Service\Industry\Project\Haul\HaulPlace;
use App\Service\Industry\Project\Haul\HaulReadings;
use App\Service\Industry\Project\ProjectContainerContent;
use App\Service\Industry\Project\ProjectContainerReading;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationQuantityCalculator;
use App\Service\Industry\Project\TypeStationQuantities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StationQuantityCalculator::class)]
#[Group('issue-1721')]
final class BlueprintLineStationQuantitiesTest extends TestCase
{
    use BuildsChainBomLines;
    use BuildsStationQuantityCalculator;

    private const int STATION_A = 100;
    private const int STATION_B = 200;
    private const int STATION_C = 300;
    private const string STRUCTURE_A = '01970000-0000-7000-8000-000000a01721';
    private const string STRUCTURE_B = '01970000-0000-7000-8000-000000b01721';
    private const string STRUCTURE_C = '01970000-0000-7000-8000-000000c01721';
    private const int TRITANIUM = 34;
    private const int PRODUCT_P = 1_721_001;
    private const int SOURCE_S = 1_721_002;
    private const int PRODUCT_X = 1_721_003;
    private const int BLUEPRINT_P = 1_721_011;
    private const int BLUEPRINT_S = 1_721_012;
    private const int BLUEPRINT_X = 1_721_013;
    private const int DATACORE_D1 = 1_721_021;
    private const int DATACORE_D2 = 1_721_022;
    private const int DECRYPTOR_K = 1_721_031;
    private const int RELIC_R = 1_721_041;
    private const int CHARACTER_ID = 2_117_210_001;

    private int $nextEsiJobId = 1_721_500;
    private IndustryProjectBomLine $manufacturingP;
    private IndustryProjectBomLine $inventionP;
    private IndustryProjectBomLine $firstCopyS;
    private IndustryProjectBomLine $secondCopyS;

    protected function setUp(): void
    {
        $this->manufacturingP = $this->jobLine(self::PRODUCT_P, 'Ishtar', 'final', null, 20)
            ->setPlannedStructureId(self::STRUCTURE_B);
        $this->inventionP = $this->jobLine(self::PRODUCT_P, 'Ishtar', 'blueprint', null, 16, 'invention', 0, 0)
            ->setPlannedStructureId(self::STRUCTURE_A);
        $this->firstCopyS = $this->jobLine(self::SOURCE_S, 'Vexor', 'blueprint', self::PRODUCT_P, 8, 'copy', 0, 0)
            ->setPlannedStructureId(self::STRUCTURE_C);
        $this->secondCopyS = $this->jobLine(self::SOURCE_S, 'Vexor', 'blueprint', self::PRODUCT_P, 8, 'copy', 0, 0)
            ->setPlannedStructureId(self::STRUCTURE_C);
    }

    public function testInventionAtStationABringsItsDatacoresDecryptorAndCopiedBlueprintsToAAndTheInventedCopiesToTheManufacturingStation(): void
    {
        $entries = $this->computeT2();

        self::assertSame([[self::STATION_A, 128, 0, 0, 0, 0, 128, 0, null]], $this->rowsOf($entries, self::DATACORE_D1));
        self::assertSame([[self::STATION_A, 128, 0, 0, 0, 0, 128, 0, null]], $this->rowsOf($entries, self::DATACORE_D2));
        self::assertSame([[self::STATION_A, 16, 0, 0, 0, 0, 16, 0, null]], $this->rowsOf($entries, self::DECRYPTOR_K));
        self::assertSame(
            [
                [self::STATION_A, 2, 0, 0, 0, 0, 2, 0, null],
                [self::STATION_C, 1, 0, 0, 0, 0, 1, 0, null],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_S),
        );
        self::assertSame([[self::STATION_B, 4, 0, 0, 0, 0, 4, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_P));
        self::assertSame(['Vexor Blueprint', []], [$this->entryOf($entries, self::BLUEPRINT_S)->typeName, $this->entryOf($entries, self::BLUEPRINT_S)->lineIds]);
    }

    public function testCopiesAtTheInventionStationAddTheOriginalBlueprintToTheCopiedBlueprints(): void
    {
        $this->firstCopyS->setPlannedStructureId(self::STRUCTURE_A);
        $this->secondCopyS->setPlannedStructureId(self::STRUCTURE_A);

        $entries = $this->computeT2();

        self::assertSame([[self::STATION_A, 3, 0, 0, 0, 0, 3, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_S));
    }

    public function testDatacoresInTheContainerOfTheInventionStationAreOnSiteAndTheRestIsToBring(): void
    {
        $entries = $this->computeT2($this->containers([self::STATION_A => [new ProjectContainerContent(self::DATACORE_D1, 'Datacore - Mechanical Engineering', 100)]]));

        self::assertSame([[self::STATION_A, 128, 0, 0, 100, 0, 28, 0, null]], $this->rowsOf($entries, self::DATACORE_D1));
    }

    public function testStartedAttemptsConsumeDatacoresDecryptorAndCopiedBlueprints(): void
    {
        $this->withMatch($this->inventionP, CachedIndustryJob::STATUS_ACTIVE, 8);

        $entries = $this->computeT2();

        self::assertSame([[self::STATION_A, 128, 64, 0, 0, 0, 64, 0, null]], $this->rowsOf($entries, self::DATACORE_D1));
        self::assertSame([[self::STATION_A, 16, 8, 0, 0, 0, 8, 0, null]], $this->rowsOf($entries, self::DECRYPTOR_K));
        self::assertSame(
            [
                [self::STATION_A, 2, 1, 0, 0, 0, 1, 0, null],
                [self::STATION_C, 1, 0, 0, 0, 0, 1, 0, null],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_S),
        );
        self::assertSame([], $this->rowsOf($entries, self::PRODUCT_P));
    }

    public function testActiveCopyNeverConsumesTheOriginalBlueprintAndIsNotInProduction(): void
    {
        $this->withMatch($this->firstCopyS, CachedIndustryJob::STATUS_ACTIVE, 8);

        $entries = $this->computeT2();

        self::assertSame(
            [
                [self::STATION_A, 2, 0, 0, 0, 0, 2, 0, null],
                [self::STATION_C, 1, 0, 0, 0, 0, 1, 0, null],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_S),
        );
        self::assertSame([], $this->rowsOf($entries, self::SOURCE_S));
    }

    public function testInventionWithoutPlannedStructureBringsItsDemandToTheUnresolvedStation(): void
    {
        $this->inventionP->setPlannedStructureId(null);

        $entries = $this->computeT2();

        self::assertSame([[null, 128, 0, 0, null, null, null, 0, 'station_unresolved']], $this->rowsOf($entries, self::DATACORE_D1));
        self::assertSame([[null, 16, 0, 0, null, null, null, 0, 'station_unresolved']], $this->rowsOf($entries, self::DECRYPTOR_K));
        self::assertSame(
            [
                [self::STATION_C, 1, 0, 0, 0, 0, 1, 0, null],
                [null, 2, 0, 0, null, null, null, 0, 'station_unresolved'],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_S),
        );
        self::assertSame([[self::STATION_B, 4, 0, 0, 0, 0, 4, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_P));
    }

    public function testInventionAndManufacturingAtTheSameStationKeepTheInventedCopiesThere(): void
    {
        $this->manufacturingP->setPlannedStructureId(self::STRUCTURE_A);

        $entries = $this->computeT2();

        self::assertSame([[self::STATION_A, 4, 0, 0, 0, 0, 4, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_P));
    }

    public function testInventedCopiesInTheContainerOfTheInventionStationAreOutAndHauledToTheManufacturingStation(): void
    {
        $this->withMatch($this->inventionP, CachedIndustryJob::STATUS_DELIVERED, 16);

        $entries = $this->computeT2($this->containers([self::STATION_A => [new ProjectContainerContent(self::BLUEPRINT_P, 'Ishtar Blueprint', 4)]]));

        self::assertSame(
            [
                [self::STATION_A, 0, 0, 0, 0, 4, 0, 0, null],
                [self::STATION_B, 4, 0, 0, 0, 0, 4, 0, null],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_P),
        );
        self::assertSame([['100>200', [[self::BLUEPRINT_P, 4, 'ready', 'project']]]], $this->legsSummaryOf($this->haulLegsOf($entries)));
    }

    public function testInventionFromARelicConsumesTheRelicAndNeedsNoCopiedBlueprint(): void
    {
        $lines = [
            $this->materialLine(self::TRITANIUM, 'Tritanium', 2_000, 0),
            $this->materialLine(self::DATACORE_D1, 'Datacore - Mechanical Engineering', 48, 0),
            $this->materialLine(self::DATACORE_D2, 'Datacore - Gallentean Starship Engineering', 80, 0),
            $this->materialLine(self::DECRYPTOR_K, 'Accelerant Decryptor', 16, 0),
            $this->materialLine(self::RELIC_R, 'Intact Hull Section', 16, 0),
            $this->manufacturingP,
            $this->inventionP,
        ];

        $entries = $this->compute($lines, [self::lineId($this->manufacturingP) => [self::TRITANIUM => 2_000]], inventionSources: [self::PRODUCT_P => self::RELIC_R]);

        self::assertSame([[self::STATION_A, 16, 0, 0, 0, 0, 16, 0, null]], $this->rowsOf($entries, self::RELIC_R));
        self::assertNotContains(self::BLUEPRINT_S, $this->typeIdsOf($entries));
    }

    public function testDeclaredT2BlueprintCopiesReduceTheInventedCopiesToBring(): void
    {
        $entries = $this->computeT2(declaredRuns: [self::PRODUCT_P => 10]);

        self::assertSame([[self::STATION_B, 2, 0, 0, 0, 0, 2, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_P));
    }

    public function testCopiesOfAManufacturedProductWithoutInventionBringTheOriginalToTheCopyStationAndTheCopiesToTheManufacturingStation(): void
    {
        $manufacturingX = $this->jobLine(self::PRODUCT_X, 'Hobgoblin I', 'final', null, 28)
            ->setPlannedStructureId(self::STRUCTURE_B);
        $lines = [
            $this->materialLine(self::TRITANIUM, 'Tritanium', 700, 0),
            $manufacturingX,
            $this->jobLine(self::PRODUCT_X, 'Hobgoblin I', 'blueprint', null, 10, 'copy', 0, 0)->setPlannedStructureId(self::STRUCTURE_C),
            $this->jobLine(self::PRODUCT_X, 'Hobgoblin I', 'blueprint', null, 9, 'copy', 0, 0)->setPlannedStructureId(self::STRUCTURE_C),
            $this->jobLine(self::PRODUCT_X, 'Hobgoblin I', 'blueprint', null, 9, 'copy', 0, 0)->setPlannedStructureId(self::STRUCTURE_C),
        ];

        $entries = $this->compute($lines, [self::lineId($manufacturingX) => [self::TRITANIUM => 700]]);

        self::assertSame(
            [
                [self::STATION_B, 3, 0, 0, 0, 0, 3, 0, null],
                [self::STATION_C, 1, 0, 0, 0, 0, 1, 0, null],
            ],
            $this->rowsOf($entries, self::BLUEPRINT_X),
        );
    }

    public function testExcludedInventionLeavesNoBlueprintLineAndNoBlueprintDemand(): void
    {
        $lines = [$this->materialLine(self::TRITANIUM, 'Tritanium', 2_000, 0), $this->manufacturingP];

        $entries = $this->compute($lines, [self::lineId($this->manufacturingP) => [self::TRITANIUM => 2_000]]);

        self::assertSame([self::PRODUCT_P, self::TRITANIUM], $this->typeIdsOf($entries));
        self::assertSame([[self::STATION_B, 2_000, 0, 0, 0, 0, 2_000, 0, null]], $this->rowsOf($entries, self::TRITANIUM));
    }

    public function testStartedInventionWithoutRecipeInTheSdeMakesEveryEntryConsumptionUnknown(): void
    {
        $this->withMatch($this->inventionP, CachedIndustryJob::STATUS_ACTIVE, 8);

        $entries = $this->computeT2(calculator: $this->calculatorWithoutInventionRecipe());

        self::assertSame(
            [
                self::DECRYPTOR_K => [null, 'consumption_unknown'],
                self::DATACORE_D2 => [null, 'consumption_unknown'],
                self::DATACORE_D1 => [null, 'consumption_unknown'],
                self::PRODUCT_P => [null, 'consumption_unknown'],
                self::TRITANIUM => [null, 'consumption_unknown'],
                self::SOURCE_S => [null, 'consumption_unknown'],
            ],
            $this->unavailabilityOf($entries),
        );
    }

    public function testUnstartedInventionWithoutRecipeInTheSdeBringsNoDemand(): void
    {
        $entries = $this->computeT2(calculator: $this->calculatorWithoutInventionRecipe());

        self::assertSame([], $this->rowsOf($entries, self::DATACORE_D1));
        self::assertSame([], $this->rowsOf($entries, self::DECRYPTOR_K));
        self::assertSame([[self::STATION_B, 2_000, 0, 0, 0, 0, 2_000, 0, null]], $this->rowsOf($entries, self::TRITANIUM));
    }

    public function testInventedCopiesGoToTheManufacturingLineOfTheProductWithTheMostRuns(): void
    {
        $this->manufacturingP->setRuns(12)->setRequiredQuantity(12);
        $smallerManufacturingP = $this->jobLine(self::PRODUCT_P, 'Ishtar', 'final', null, 8)
            ->setPlannedStructureId(self::STRUCTURE_A);
        $lines = [...$this->t2Lines(), $smallerManufacturingP];
        $needs = [
            self::lineId($this->manufacturingP) => [self::TRITANIUM => 1_200],
            self::lineId($smallerManufacturingP) => [self::TRITANIUM => 800],
        ];

        $entries = $this->compute($lines, $needs, decryptors: [self::PRODUCT_P => self::DECRYPTOR_K]);

        self::assertSame([[self::STATION_B, 4, 0, 0, 0, 0, 4, 0, null]], $this->rowsOf($entries, self::BLUEPRINT_P));
    }

    public function testBlueprintTypeMissingFromTheSdeIsAnExplicitError(): void
    {
        $calculator = $this->stationQuantityCalculator(
            inventionsByT2Product: [self::PRODUCT_P => $this->inventionFromS()],
            decryptors: [$this->decryptorK()],
            blueprintTypeIdByProductTypeId: [self::PRODUCT_P => self::BLUEPRINT_P, self::SOURCE_S => self::BLUEPRINT_S],
            typeNameByTypeId: [self::BLUEPRINT_S => 'Vexor Blueprint'],
        );

        $this->expectException(TypeMissingFromSdeException::class);

        $this->computeT2(calculator: $calculator);
    }

    private function computeT2(?array $readings = null, array $declaredRuns = [], ?StationQuantityCalculator $calculator = null): array
    {
        return $this->compute(
            $this->t2Lines(),
            [self::lineId($this->manufacturingP) => [self::TRITANIUM => 2_000]],
            $readings,
            [self::PRODUCT_P => self::DECRYPTOR_K],
            [],
            $declaredRuns,
            $calculator,
        );
    }

    private function t2Lines(): array
    {
        return [
            $this->materialLine(self::TRITANIUM, 'Tritanium', 2_000, 0),
            $this->materialLine(self::DATACORE_D1, 'Datacore - Mechanical Engineering', 128, 0),
            $this->materialLine(self::DATACORE_D2, 'Datacore - Gallentean Starship Engineering', 128, 0),
            $this->materialLine(self::DECRYPTOR_K, 'Accelerant Decryptor', 16, 0),
            $this->manufacturingP,
            $this->inventionP,
            $this->firstCopyS,
            $this->secondCopyS,
        ];
    }

    private function compute(
        array $bomLines,
        array $needs,
        ?array $readings = null,
        array $decryptors = [self::PRODUCT_P => self::DECRYPTOR_K],
        array $inventionSources = [],
        array $declaredRuns = [],
        ?StationQuantityCalculator $calculator = null,
    ): array {
        return ($calculator ?? $this->calculator())->compute(
            $bomLines,
            $needs,
            $readings ?? $this->containers(),
            [self::STRUCTURE_A => self::STATION_A, self::STRUCTURE_B => self::STATION_B, self::STRUCTURE_C => self::STATION_C],
            [self::STATION_A => 'Structure A', self::STATION_B => 'Structure B', self::STATION_C => 'Structure C'],
            [],
            decryptorTypeIdByProductTypeId: $decryptors,
            inventionSourceTypeIdByProductTypeId: $inventionSources,
            declaredRunsByProductTypeId: $declaredRuns,
        );
    }

    private function calculator(): StationQuantityCalculator
    {
        return $this->stationQuantityCalculator(
            inventionsByT2Product: [self::PRODUCT_P => $this->inventionFromS()],
            relicsByT2Product: [self::PRODUCT_P => [$this->inventionFromRelic()]],
            decryptors: [$this->decryptorK()],
            blueprintTypeIdByProductTypeId: $this->blueprints(),
            typeNameByTypeId: $this->blueprintNames(),
        );
    }

    private function calculatorWithoutInventionRecipe(): StationQuantityCalculator
    {
        return $this->stationQuantityCalculator(
            decryptors: [$this->decryptorK()],
            blueprintTypeIdByProductTypeId: $this->blueprints(),
            typeNameByTypeId: $this->blueprintNames(),
        );
    }

    private function blueprints(): array
    {
        return [self::PRODUCT_P => self::BLUEPRINT_P, self::SOURCE_S => self::BLUEPRINT_S, self::PRODUCT_X => self::BLUEPRINT_X];
    }

    private function blueprintNames(): array
    {
        return [self::BLUEPRINT_P => 'Ishtar Blueprint', self::BLUEPRINT_S => 'Vexor Blueprint', self::BLUEPRINT_X => 'Hobgoblin I Blueprint'];
    }

    private function inventionFromS(): InventionRecipe
    {
        return new InventionRecipe(
            self::BLUEPRINT_S,
            self::SOURCE_S,
            0.3,
            new Runs(4),
            [new RecipeMaterial(self::DATACORE_D1, new Quantity(8)), new RecipeMaterial(self::DATACORE_D2, new Quantity(8))],
        );
    }

    private function inventionFromRelic(): InventionRecipe
    {
        return new InventionRecipe(
            self::RELIC_R,
            null,
            0.26,
            new Runs(3),
            [new RecipeMaterial(self::DATACORE_D1, new Quantity(3)), new RecipeMaterial(self::DATACORE_D2, new Quantity(5)), new RecipeMaterial(self::RELIC_R, new Quantity(1))],
        );
    }

    private function decryptorK(): Decryptor
    {
        return new Decryptor(self::DECRYPTOR_K, new Multiplier(1.2), 1, 2, 10);
    }

    private function containers(array $contentsByLocationId = []): array
    {
        return array_map(
            static fn (int $locationId): ProjectContainerReading => ProjectContainerReading::known('c-'.$locationId, 'Ishtar '.$locationId, $locationId, $contentsByLocationId[$locationId] ?? [], null),
            [self::STATION_A, self::STATION_B, self::STATION_C],
        );
    }

    private function withMatch(IndustryProjectBomLine $line, string $status, int $runs): void
    {
        $line->addJobMatch(
            (new IndustryProjectJobMatch())
                ->setEsiJobId(++$this->nextEsiJobId)
                ->setStatus($status)
                ->setRuns($runs),
        );
    }

    private function haulLegsOf(array $entries): HaulLegs
    {
        $places = [
            self::STATION_A => new HaulPlace(self::STATION_A, 'Structure A', 30_000_001, 'Alpha'),
            self::STATION_B => new HaulPlace(self::STATION_B, 'Structure B', 30_000_002, 'Beta'),
            self::STATION_C => new HaulPlace(self::STATION_C, 'Structure C', 30_000_003, 'Gamma'),
        ];
        $access = [];
        foreach (array_keys($places) as $locationId) {
            $access[self::CHARACTER_ID][$locationId] = StructureAccessStatus::Granted;
        }

        return (new HaulLegsBuilder())->build(new HaulReadings(
            $entries,
            [],
            [],
            [],
            null,
            null,
            [],
            $places,
            $access,
            [self::CHARACTER_ID],
            [self::BLUEPRINT_P => 0.01, self::BLUEPRINT_S => 0.01, self::TRITANIUM => 0.01],
            [self::STATION_A, self::STATION_B, self::STATION_C],
        ));
    }

    private function legsSummaryOf(HaulLegs $legs): array
    {
        return array_map(
            static fn ($leg): array => [$leg->key, array_map(static fn ($line): array => [$line->typeId, $line->quantity, $line->state->value, $line->source->value], $leg->lines)],
            $legs->legs,
        );
    }

    private function typeIdsOf(array $entries): array
    {
        return array_map(static fn (TypeStationQuantities $entry): int => $entry->typeId, $entries);
    }

    private function unavailabilityOf(array $entries): array
    {
        $unavailability = [];
        foreach ($entries as $entry) {
            $unavailability[$entry->typeId] = [$entry->stations, $entry->unknownReason];
        }

        return $unavailability;
    }

    private function entryOf(array $entries, int $typeId): TypeStationQuantities
    {
        foreach ($entries as $entry) {
            if ($entry->typeId === $typeId) {
                return $entry;
            }
        }

        self::fail(\sprintf('No entry for type %d.', $typeId));
    }

    private function rowsOf(array $entries, int $typeId): array
    {
        $entry = $this->entryOf($entries, $typeId);
        self::assertNotNull($entry->stations);

        return array_map(
            static fn (StationQuantity $station): array => [
                $station->locationId,
                $station->needed,
                $station->consumed,
                $station->inProduction,
                $station->onSite,
                $station->out,
                $station->toBring,
                $station->inTransit,
                $station->unknownReason,
            ],
            $entry->stations,
        );
    }
}
