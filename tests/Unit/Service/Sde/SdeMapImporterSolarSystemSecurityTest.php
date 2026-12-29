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
#[Group('issue-1966')]
final class SdeMapImporterSolarSystemSecurityTest extends TestCase
{
    private const int SYSTEM_ID = 30_966_001;
    private const int CONSTELLATION_ID = 20_966_001;
    private const int REGION_ID = 10_966_001;

    private string $sdeDirectory;

    protected function setUp(): void
    {
        $this->sdeDirectory = sys_get_temp_dir() . '/sde-1966-' . bin2hex(random_bytes(4));
        mkdir($this->sdeDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->sdeDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->sdeDirectory);
    }

    public function testASystemWithoutAnySecurityFieldStopsTheImportInsteadOfBeingStoredAsNullsec(): void
    {
        $inserted = [];

        try {
            $this->importSystem(['_key' => self::SYSTEM_ID, 'constellationID' => self::CONSTELLATION_ID, 'name' => ['en' => 'Testar']], $inserted);
            self::fail('The import must stop on a system without a security status');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString((string) self::SYSTEM_ID, $exception->getMessage());
        }

        self::assertSame([], $inserted);
    }

    public function testANullsecSystemWithAnExplicitZeroSecurityStatusIsStoredAsZero(): void
    {
        $inserted = [];

        $this->importSystem(['_key' => self::SYSTEM_ID, 'constellationID' => self::CONSTELLATION_ID, 'name' => ['en' => 'Testar'], 'securityStatus' => 0.0], $inserted);

        self::assertCount(1, $inserted);
        self::assertSame(0.0, $inserted[0]['security']);
        self::assertSame(0.0, $inserted[0]['true_security_status']);
    }

    public function testASystemKeepsItsSecurityStatusAsTheSolarSystemSecurity(): void
    {
        $inserted = [];

        $this->importSystem(['_key' => self::SYSTEM_ID, 'constellationID' => self::CONSTELLATION_ID, 'name' => ['en' => 'Testar'], 'securityStatus' => 0.45], $inserted);

        self::assertSame(0.45, $inserted[0]['security']);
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
