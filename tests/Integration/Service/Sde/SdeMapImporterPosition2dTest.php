<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Sde;

use App\Service\Sde\SdeMapImporter;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;

#[CoversClass(SdeMapImporter::class)]
#[Group('issue-2257')]
final class SdeMapImporterPosition2dTest extends IntegrationTestCase
{
    private const int REGION_ID = 10_225_700;
    private const int CONSTELLATION_ID = 20_225_700;
    private const int FLAT_SYSTEM_ID = 30_225_701;
    private const int WORMHOLE_ID = 31_225_701;

    private string $sdeDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sdeDirectory = sys_get_temp_dir() . '/sde-2257-' . bin2hex(random_bytes(4));
        mkdir($this->sdeDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->sdeDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->sdeDirectory);
        parent::tearDown();
    }

    public function testTheSchematicTwoDimensionalPositionIsImportedBesideTheRealOneAndStaysNullWhenTheSdeHasNone(): void
    {
        $this->writeJsonl('mapRegions.jsonl', [['_key' => self::REGION_ID, 'name' => ['en' => 'Region 2257']]]);
        $this->writeJsonl('mapConstellations.jsonl', [['_key' => self::CONSTELLATION_ID, 'regionID' => self::REGION_ID, 'name' => ['en' => 'Constellation 2257']]]);
        $this->writeJsonl('mapSolarSystems.jsonl', [
            [
                '_key' => self::FLAT_SYSTEM_ID,
                'constellationID' => self::CONSTELLATION_ID,
                'regionID' => self::REGION_ID,
                'name' => ['en' => 'Flat'],
                'securityStatus' => 0.5,
                'position' => ['x' => 1.0, 'y' => 2.0, 'z' => 3.0],
                'position2D' => ['x' => 6.5e16, 'y' => -7.25e16],
            ],
            [
                '_key' => self::WORMHOLE_ID,
                'constellationID' => self::CONSTELLATION_ID,
                'regionID' => self::REGION_ID,
                'name' => ['en' => 'J225701'],
                'securityStatus' => -0.99,
                'position' => ['x' => 4.0, 'y' => 5.0, 'z' => 6.0],
            ],
        ]);

        $this->writeJsonl('mapPlanets.jsonl', []);
        $this->writeJsonl('mapMoons.jsonl', []);

        $importer = new SdeMapImporter($this->em, new NullLogger());
        $importer->setTempDir($this->sdeDirectory);
        $importer->importRegions();
        $importer->importConstellations();
        $importer->importSolarSystems();

        $rows = $this->em->getConnection()->fetchAllAssociative('SELECT solar_system_id, x, z, x2d, y2d FROM sde_map_solar_systems WHERE region_id = ' . self::REGION_ID . ' ORDER BY solar_system_id');
        self::assertEquals(
            [
                ['solar_system_id' => self::FLAT_SYSTEM_ID, 'x' => 1.0, 'z' => 3.0, 'x2d' => 6.5e16, 'y2d' => -7.25e16],
                ['solar_system_id' => self::WORMHOLE_ID, 'x' => 4.0, 'z' => 6.0, 'x2d' => null, 'y2d' => null],
            ],
            $rows,
        );
    }

    private function writeJsonl(string $file, array $rows): void
    {
        file_put_contents($this->sdeDirectory . '/' . $file, implode('', array_map(static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR) . "\n", $rows)));
    }
}
