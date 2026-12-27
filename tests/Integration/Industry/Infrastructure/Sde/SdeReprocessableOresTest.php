<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure\Sde;

use App\Industry\Application\ReprocessableOre;
use App\Industry\Application\ReprocessableOres;
use App\Industry\Infrastructure\Sde\SdeReprocessableOres;
use App\Tests\Functional\Api\Industry\SeedsCompressedOres;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1804')]
final class SdeReprocessableOresTest extends IntegrationTestCase
{
    use SeedsCompressedOres;

    private const int TRITANIUM_FIXTURE = 991_804_101;
    private const int PYERITE_FIXTURE = 991_804_102;
    private const int MEXALLON_FIXTURE = 991_804_103;
    private const int HEAVY_WATER_FIXTURE = 991_804_111;
    private const int ORE_PROCESSING_FIXTURE = 991_804_901;
    private const int COHERENT_ORE_PROCESSING_FIXTURE = 991_804_902;
    private const int ICE_PROCESSING_FIXTURE = 991_804_903;
    private const int VELDSPAR = 991_804_001;
    private const int SCORDITE = 991_804_002;
    private const int PYROXERES = 991_804_003;
    private const int BLUE_ICE = 991_804_004;
    private const int BITUMENS = 991_804_005;
    private const int RAW_VELDSPAR = 991_804_006;
    private const int BATCH_COMPRESSED_VELDSPAR = 991_804_007;
    private const int COMPRESSED_FIXTURE_GAS = 991_804_008;
    private const int COMPRESSED_FIXTURE_ORE = 991_804_009;
    private const int CONTROL_ORE = 991_804_010;
    private const array ALL_MINERALS = [self::TRITANIUM_FIXTURE, self::PYERITE_FIXTURE, self::MEXALLON_FIXTURE];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedMineral(self::TRITANIUM_FIXTURE, 'Tritanium Fixture 1804', 0.01);
        $this->seedMineral(self::PYERITE_FIXTURE, 'Pyerite Fixture 1804', 0.016);
        $this->seedMineral(self::MEXALLON_FIXTURE, 'Mexallon Fixture 1804', 0.02);
        $this->seedNonMineralOutput(self::HEAVY_WATER_FIXTURE, 'Heavy Water Fixture 1804');
        $this->seedOreProcessingSkill(self::ORE_PROCESSING_FIXTURE, 'Simple Ore Processing Fixture 1804');
        $this->seedOreProcessingSkill(self::COHERENT_ORE_PROCESSING_FIXTURE, 'Coherent Ore Processing Fixture 1804');
        $this->seedOreProcessingSkill(self::ICE_PROCESSING_FIXTURE, 'Ice Processing Fixture 1804');
    }

    public function testReturnsTheCompressedOresWhoseOutputsAreAllMineralsAndOneOfThemIsRequestedWithLotSizeFamilyAndMineralsPerLot(): void
    {
        $this->seedCompressedOre(self::VELDSPAR, 'Compressed Veldspar', 100, 0.15, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 400]);
        $this->seedCompressedOre(self::SCORDITE, 'Compressed Scordite', 250, 0.19, self::COHERENT_ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 150, self::PYERITE_FIXTURE => 90]);
        $this->seedCompressedOre(self::PYROXERES, 'Compressed Pyroxeres', 100, 0.3, self::ORE_PROCESSING_FIXTURE, [self::MEXALLON_FIXTURE => 200]);
        $this->flushAndClear();

        $ores = self::getContainer()->get(ReprocessableOres::class);

        self::assertInstanceOf(SdeReprocessableOres::class, $ores);
        $veldspar = new ReprocessableOre(self::VELDSPAR, 'Compressed Veldspar', 100, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 400]);
        $scordite = new ReprocessableOre(self::SCORDITE, 'Compressed Scordite', 250, self::COHERENT_ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 150, self::PYERITE_FIXTURE => 90]);
        self::assertEquals([$veldspar, $scordite], $this->sortedByTypeId($ores->yieldingAnyOf([self::TRITANIUM_FIXTURE, self::PYERITE_FIXTURE])));
        self::assertEquals([$scordite], $ores->yieldingAnyOf([self::PYERITE_FIXTURE]));
        self::assertSame([], $ores->yieldingAnyOf([]));
    }

    public function testIceOreWhoseOutputsAreNotAllMineralsIsExcluded(): void
    {
        $this->seedCompressedOre(self::BLUE_ICE, 'Compressed Blue Ice', 50, 0.1, self::ICE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 300, self::HEAVY_WATER_FIXTURE => 100]);
        $this->seedControlOre();
        $this->flushAndClear();

        self::assertEquals([$this->controlOre()], $this->ores()->yieldingAnyOf(self::ALL_MINERALS));
    }

    public function testMoonOreWhoseOutputsAreNotAllMineralsIsExcluded(): void
    {
        $this->seedCompressedOre(self::BITUMENS, 'Compressed Bitumens', 200, 0.12, self::ORE_PROCESSING_FIXTURE, [self::PYERITE_FIXTURE => 450, self::HEAVY_WATER_FIXTURE => 60]);
        $this->seedControlOre();
        $this->flushAndClear();

        self::assertEquals([$this->controlOre()], $this->ores()->yieldingAnyOf(self::ALL_MINERALS));
    }

    public function testUnpublishedCompressedOreIsExcluded(): void
    {
        $this->seedCompressedOre(self::COMPRESSED_FIXTURE_ORE, 'Compressed Fixture Ore', 100, 0.15, self::ORE_PROCESSING_FIXTURE, [self::MEXALLON_FIXTURE => 120], published: false);
        $this->seedControlOre();
        $this->flushAndClear();

        self::assertEquals([$this->controlOre()], $this->ores()->yieldingAnyOf(self::ALL_MINERALS));
    }

    public function testTypeOutsideTheCompressedOrePatternIsExcluded(): void
    {
        $this->seedCompressedOre(self::RAW_VELDSPAR, 'Veldspar', 100, 0.1, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 400]);
        $this->seedCompressedOre(self::BATCH_COMPRESSED_VELDSPAR, 'Batch Compressed Veldspar', 100, 0.1, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 40_000]);
        $this->seedCompressedOre(self::COMPRESSED_FIXTURE_GAS, 'Compressed Fixture Gas', 10, 0.05, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 5], categoryId: self::OTHER_ORE_FIXTURE_CATEGORY_ID);
        $this->seedControlOre();
        $this->flushAndClear();

        self::assertEquals([$this->controlOre()], $this->ores()->yieldingAnyOf(self::ALL_MINERALS));
    }

    private function seedControlOre(): void
    {
        $this->seedCompressedOre(self::CONTROL_ORE, 'Compressed Control Ore', 100, 0.15, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 400]);
    }

    private function controlOre(): ReprocessableOre
    {
        return new ReprocessableOre(self::CONTROL_ORE, 'Compressed Control Ore', 100, self::ORE_PROCESSING_FIXTURE, [self::TRITANIUM_FIXTURE => 400]);
    }

    private function ores(): ReprocessableOres
    {
        return self::getContainer()->get(ReprocessableOres::class);
    }

    private function sortedByTypeId(array $ores): array
    {
        usort($ores, static fn (ReprocessableOre $a, ReprocessableOre $b): int => $a->typeId <=> $b->typeId);

        return $ores;
    }
}
