<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sde;

use App\Entity\SdeBuildState;
use App\Repository\SdeBuildStateRepository;
use App\Service\Sde\SdeBlueprintImporter;
use App\Service\Sde\SdeDogmaImporter;
use App\Service\Sde\SdeImportService;
use App\Service\Sde\SdeInventoryImporter;
use App\Service\Sde\SdeLatestBuildFetcher;
use App\Service\Sde\SdeMapImporter;
use App\Service\Sde\SdePlanetaryImporter;
use App\Service\Sde\SdeReferenceImporter;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(SdeImportService::class)]
#[Group('issue-1728')]
final class SdeImportServiceAnalyzeTest extends TestCase
{
    private const LATEST_URL = 'https://developers.eveonline.com/static-data/tranquility/latest.jsonl';
    private const BUILD = 3_728_001;
    private const RELEASE_DATE = '2026-12-20T09:30:00Z';
    private const TABLE_LISTING_SQL_FRAGMENT = 'pg_tables';

    private string $projectDir;
    private Filesystem $filesystem;

    /** @var list<string> */
    private array $journal;

    /** @var list<string> */
    private array $sdeTables;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->projectDir = sys_get_temp_dir() . '/sde-import-analyze-' . bin2hex(random_bytes(6));
        $this->filesystem->mkdir($this->projectDir . '/var/sde');
        file_put_contents($this->projectDir . '/var/sde/types.jsonl', 'types');
        file_put_contents($this->projectDir . '/var/sde/_sde.jsonl', json_encode(['_key' => 'sde', 'buildNumber' => self::BUILD, 'releaseDate' => self::RELEASE_DATE], JSON_THROW_ON_ERROR));
        $this->journal = [];
        $this->sdeTables = ['sde_dgm_type_attributes', 'sde_inv_types'];
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->projectDir);
    }

    public function testAFullImportAnalyzesEverySdeTableInOneStatementAfterTheCommit(): void
    {
        $this->service()->downloadAndImport();

        self::assertSame(['commit', 'ANALYZE "sde_dgm_type_attributes", "sde_inv_types"'], $this->journal);
    }

    public function testAPartialImportAnalyzesTheSdeTablesToo(): void
    {
        $this->service()->downloadAndImport(null, ['inventory']);

        self::assertSame(['commit', 'ANALYZE "sde_dgm_type_attributes", "sde_inv_types"'], $this->journal);
    }

    public function testAFailingImportRollsBackWithoutAnalyzing(): void
    {
        $inventoryImporter = $this->createStub(SdeInventoryImporter::class);
        $inventoryImporter->method('importCategories')->willThrowException(new \RuntimeException('categories import failed'));

        try {
            $this->service($inventoryImporter)->downloadAndImport();
            self::fail('The import failure must reach the caller');
        } catch (\RuntimeException $raised) {
            self::assertSame('categories import failed', $raised->getMessage());
        }

        self::assertSame(['rollBack'], $this->journal);
    }

    public function testNoStatementIsSentWhenTheDatabaseHoldsNoSdeTable(): void
    {
        $this->sdeTables = [];

        $this->service()->downloadAndImport();

        self::assertSame(['commit'], $this->journal);
    }

    private function service(?SdeInventoryImporter $inventoryImporter = null): SdeImportService
    {
        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            return $url === self::LATEST_URL
                ? new MockResponse((string) file_get_contents($this->projectDir . '/var/sde/_sde.jsonl'))
                : self::fail('Unexpected HTTP request to ' . $url);
        });

        $buildStateRepository = $this->createStub(SdeBuildStateRepository::class);
        $buildStateRepository->method('current')->willReturn(new SdeBuildState());

        return new SdeImportService(
            $httpClient,
            new NullLogger(),
            $inventoryImporter ?? $this->createStub(SdeInventoryImporter::class),
            $this->createStub(SdeMapImporter::class),
            $this->createStub(SdeBlueprintImporter::class),
            $this->createStub(SdeDogmaImporter::class),
            $this->createStub(SdeReferenceImporter::class),
            $this->createStub(SdePlanetaryImporter::class),
            new SdeLatestBuildFetcher($httpClient),
            $buildStateRepository,
            $this->entityManager(),
            new MockClock('2026-12-26 09:00:00 UTC'),
            $this->projectDir,
        );
    }

    private function entityManager(): EntityManagerInterface
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('commit')->willReturnCallback(function (): void {
            $this->journal[] = 'commit';
        });
        $connection->method('rollBack')->willReturnCallback(function (): void {
            $this->journal[] = 'rollBack';
        });
        $connection->method('fetchFirstColumn')->willReturnCallback(function (string $sql): array {
            self::assertStringContainsString(self::TABLE_LISTING_SQL_FRAGMENT, $sql);

            return $this->sdeTables;
        });
        $connection->method('quoteSingleIdentifier')->willReturnCallback(static fn (string $identifier): string => '"' . $identifier . '"');
        $connection->method('executeStatement')->willReturnCallback(function (string $sql): int {
            $this->journal[] = $sql;

            return 0;
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return $entityManager;
    }
}
