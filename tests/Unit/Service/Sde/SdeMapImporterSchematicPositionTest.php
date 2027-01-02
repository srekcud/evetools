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
#[Group('issue-2257')]
final class SdeMapImporterSchematicPositionTest extends TestCase
{
    private const int SYSTEM_ID = 30_225_701;
    private const int CONSTELLATION_ID = 20_225_701;
    private const int REGION_ID = 10_225_701;

    private string $sdeDirectory;

    protected function setUp(): void
    {
        $this->sdeDirectory = sys_get_temp_dir() . '/sde-2257-' . bin2hex(random_bytes(4));
        mkdir($this->sdeDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->sdeDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->sdeDirectory);
    }

    public function testTheSchematicPositionKeyedByAxisIsStoredAsX2dAndY2dBesideTheSystemId(): void
    {
        $inserted = [];

        $this->importSystem($this->system(['position2D' => ['x' => 6.5e16, 'y' => -7.25e16]]), $inserted);

        self::assertSame(self::SYSTEM_ID, $inserted[0]['solar_system_id']);
        self::assertSame(6.5e16, $inserted[0]['x2d']);
        self::assertSame(-7.25e16, $inserted[0]['y2d']);
    }

    public function testTheSchematicPositionGivenAsAListIsStoredAsX2dThenY2d(): void
    {
        $inserted = [];

        $this->importSystem($this->system(['position2D' => [3.5, 4.5]]), $inserted);

        self::assertSame(3.5, $inserted[0]['x2d']);
        self::assertSame(4.5, $inserted[0]['y2d']);
    }

    public function testTheAxisKeysWinOverTheListIndexesWhenTheSdeGivesBoth(): void
    {
        $inserted = [];

        $this->importSystem($this->system(['position2D' => ['x' => 1.5, 'y' => 2.5, '0' => 9.5, '1' => 8.5]]), $inserted);

        self::assertSame(1.5, $inserted[0]['x2d']);
        self::assertSame(2.5, $inserted[0]['y2d']);
    }

    public function testASystemWithoutSchematicPositionKeepsBothAxesNullAndItsRealPosition(): void
    {
        $inserted = [];

        $this->importSystem($this->system(['position' => ['x' => 1.5, 'y' => 2.5, 'z' => 3.5]]), $inserted);

        self::assertNull($inserted[0]['x2d']);
        self::assertNull($inserted[0]['y2d']);
        self::assertSame(1.5, $inserted[0]['x']);
        self::assertSame(3.5, $inserted[0]['z']);
    }

    private function system(array $extra): array
    {
        return ['_key' => self::SYSTEM_ID, 'constellationID' => self::CONSTELLATION_ID, 'name' => ['en' => 'Testar'], 'securityStatus' => 0.5, ...$extra];
    }

    private function importSystem(array $system, array &$inserted): void
    {
        file_put_contents($this->sdeDirectory . '/mapSolarSystems.jsonl', json_encode($system, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION) . "\n");
        file_put_contents($this->sdeDirectory . '/mapPlanets.jsonl', '');
        file_put_contents($this->sdeDirectory . '/mapMoons.jsonl', '');

        $constellations = $this->createStub(Result::class);
        $constellations->method('fetchAssociative')->willReturnOnConsecutiveCalls(
            ['constellation_id' => self::CONSTELLATION_ID, 'region_id' => self::REGION_ID],
            false,
        );
        $nothing = $this->createStub(Result::class);
        $nothing->method('fetchAssociative')->willReturn(false);
        $connection = $this->createStub(Connection::class);
        $connection->method('executeQuery')->willReturnOnConsecutiveCalls($constellations, $nothing, $nothing);
        $connection->method('quoteSingleIdentifier')->willReturnArgument(0);
        $connection->method('insert')->willReturnCallback(static function (string $table, array $row) use (&$inserted): int {
            $inserted[] = $row;

            return 1;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        $importer = new SdeMapImporter($entityManager, new NullLogger());
        $importer->setTempDir($this->sdeDirectory);
        $importer->importSolarSystems();
    }
}
