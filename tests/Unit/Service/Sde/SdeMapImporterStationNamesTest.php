<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sde;

use App\Service\Sde\SdeMapImporter;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Result;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(SdeMapImporter::class)]
#[Group('issue-1830')]
final class SdeMapImporterStationNamesTest extends TestCase
{
    private const int SYSTEM_ID = 30_830_001;
    private const int PLANET_ID = 40_830_001;
    private const int NAMED_PLANET_ID = 40_830_002;
    private const int MOON_ID = 40_830_011;
    private const int MOON_OF_NAMED_PLANET_ID = 40_830_012;
    private const int NAMED_MOON_ID = 40_830_013;
    private const int STAR_ID = 40_830_090;
    private const int CORPORATION_ID = 1_830_001;
    private const int OPERATION_ID = 14;

    private string $sdeDirectory;

    protected function setUp(): void
    {
        $this->sdeDirectory = sys_get_temp_dir() . '/sde-1830-' . bin2hex(random_bytes(4));
        mkdir($this->sdeDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->sdeDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->sdeDirectory);
    }

    public function testAStationOrbitingAMoonIsNamedAfterTheMoonTheCorporationAndTheOperation(): void
    {
        self::assertSame(
            'Testar IV - Moon 2 - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::MOON_ID, 'celestialIndex' => 4, 'orbitIndex' => 2, 'useOperationName' => true]),
        );
    }

    public function testAStationOrbitingAPlanetIsNamedAfterThePlanet(): void
    {
        self::assertSame(
            'Testar IV - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::PLANET_ID, 'celestialIndex' => 4, 'useOperationName' => true]),
        );
    }

    public function testTheOperationIsLeftOutWhenTheStationDoesNotUseIt(): void
    {
        self::assertSame(
            'Testar IV - Moon 2 - Sample Navy',
            $this->importedNameOf(['orbitID' => self::MOON_ID, 'celestialIndex' => 4, 'orbitIndex' => 2, 'useOperationName' => false]),
        );
    }

    public function testAPlanetWithItsOwnNameNamesItsStationsAndItsMoonsStations(): void
    {
        self::assertSame(
            'Testar V (Sample Prime) - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::NAMED_PLANET_ID, 'celestialIndex' => 5, 'useOperationName' => true]),
        );
        self::assertSame(
            'Testar V (Sample Prime) - Moon 3 - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::MOON_OF_NAMED_PLANET_ID, 'celestialIndex' => 5, 'orbitIndex' => 3, 'useOperationName' => true]),
        );
    }

    public function testAMoonWithItsOwnNameNamesItsStations(): void
    {
        self::assertSame(
            'Testar IV - Moon Sample - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::NAMED_MOON_ID, 'celestialIndex' => 4, 'orbitIndex' => 7, 'useOperationName' => true]),
        );
    }

    public function testAStationOrbitingTheStarIsNamedAfterTheSystem(): void
    {
        self::assertSame(
            'Testar - Sample Navy Assembly Plant',
            $this->importedNameOf(['orbitID' => self::STAR_ID, 'useOperationName' => true]),
        );
    }

    public function testAStationOrbitingAnUnknownCelestialStopsTheImport(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->importedNameOf(['orbitID' => 40_830_999, 'celestialIndex' => 4, 'useOperationName' => true]);
    }

    private function importedNameOf(array $station): string
    {
        $this->writeSde($station);

        $systems = $this->createStub(Result::class);
        $systems->method('fetchAssociative')->willReturnOnConsecutiveCalls(
            ['solar_system_id' => self::SYSTEM_ID, 'constellation_id' => 1, 'region_id' => 2, 'solar_system_name' => 'Testar'],
            false,
        );
        $inserted = [];
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')->willReturn($systems);
        $connection->method('quoteSingleIdentifier')->willReturnArgument(0);
        $connection->method('insert')->willReturnCallback(static function (string $table, array $row) use (&$inserted): int {
            $inserted[] = $row;

            return 1;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        $importer = new SdeMapImporter($entityManager, new NullLogger());
        $importer->setTempDir($this->sdeDirectory);
        $importer->importStations();

        return $inserted[0]['station_name'];
    }

    private function writeSde(array $station): void
    {
        $this->writeJsonl('npcStations.jsonl', [['_key' => 60_830_001, 'solarSystemID' => self::SYSTEM_ID, 'ownerID' => self::CORPORATION_ID, 'operationID' => self::OPERATION_ID] + $station]);
        $this->writeJsonl('mapPlanets.jsonl', [
            ['_key' => self::PLANET_ID, 'solarSystemID' => self::SYSTEM_ID, 'celestialIndex' => 4],
            ['_key' => self::NAMED_PLANET_ID, 'solarSystemID' => self::SYSTEM_ID, 'celestialIndex' => 5, 'uniqueName' => ['en' => 'Testar V (Sample Prime)']],
        ]);
        $this->writeJsonl('mapMoons.jsonl', [
            ['_key' => self::MOON_ID, 'solarSystemID' => self::SYSTEM_ID, 'orbitID' => self::PLANET_ID, 'celestialIndex' => 4, 'orbitIndex' => 2],
            ['_key' => self::MOON_OF_NAMED_PLANET_ID, 'solarSystemID' => self::SYSTEM_ID, 'orbitID' => self::NAMED_PLANET_ID, 'celestialIndex' => 5, 'orbitIndex' => 3],
            ['_key' => self::NAMED_MOON_ID, 'solarSystemID' => self::SYSTEM_ID, 'orbitID' => self::PLANET_ID, 'celestialIndex' => 4, 'orbitIndex' => 7, 'uniqueName' => ['en' => 'Testar IV - Moon Sample']],
        ]);
        $this->writeJsonl('npcCorporations.jsonl', [['_key' => self::CORPORATION_ID, 'name' => ['en' => 'Sample Navy']]]);
        $this->writeJsonl('stationOperations.jsonl', [['_key' => self::OPERATION_ID, 'operationName' => ['en' => 'Assembly Plant']]]);
    }

    private function writeJsonl(string $file, array $rows): void
    {
        file_put_contents($this->sdeDirectory . '/' . $file, implode("\n", array_map(static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR), $rows)) . "\n");
    }
}
