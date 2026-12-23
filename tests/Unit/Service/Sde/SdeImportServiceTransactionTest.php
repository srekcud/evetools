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
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(SdeImportService::class)]
#[Group('issue-1555')]
final class SdeImportServiceTransactionTest extends TestCase
{
    private const LATEST_URL = 'https://developers.eveonline.com/static-data/tranquility/latest.jsonl';
    private const ARCHIVE_URL = 'https://developers.eveonline.com/static-data/eve-online-static-data-latest-jsonl.zip';
    private const BUILD = 3_555_001;
    private const RELEASE_DATE = '2026-12-01T09:30:00Z';

    private string $projectDir;
    private string $extractedDir;
    private Filesystem $filesystem;
    private SdeBuildState $state;
    private SdeInventoryImporter&Stub $inventoryImporter;
    private SdePlanetaryImporter&Stub $planetaryImporter;
    private object $logger;

    /** @var list<string> */
    private array $journal;
    private bool $extractedDirExistedWhenTheEntityManagerWasCleared;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->projectDir = sys_get_temp_dir() . '/sde-import-transaction-' . bin2hex(random_bytes(6));
        $this->extractedDir = $this->projectDir . '/var/sde';
        $this->filesystem->mkdir($this->extractedDir);
        $this->state = new SdeBuildState();
        $this->journal = [];
        $this->extractedDirExistedWhenTheEntityManagerWasCleared = false;
        $this->logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ($level === 'error') {
                    $this->errors[] = (string) $message;
                }
            }
        };
        $this->inventoryImporter = $this->createStub(SdeInventoryImporter::class);
        $this->inventoryImporter->method('importCategories')->willReturnCallback(function (): void {
            $this->journal[] = 'importCategories';
        });
        $this->inventoryImporter->method('importTypes')->willReturnCallback(function (): void {
            $this->journal[] = 'importTypes';
        });
        $this->planetaryImporter = $this->createStub(SdePlanetaryImporter::class);
        $this->planetaryImporter->method('importPlanetSchematics')->willReturnCallback(function (): void {
            $this->journal[] = 'importPlanetSchematics';
        });
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->projectDir);
    }

    public function testFullImportRunsInOneTransactionRecordingTheBuildBeforeTheCommitAndClearingTheEntityManagerAfterIt(): void
    {
        $this->writeExtractedArchive();

        $this->service(preExtracted: true)->downloadAndImport();

        self::assertSame(
            ['beginTransaction', 'importCategories', 'importTypes', 'importPlanetSchematics', 'saveBuild', 'commit', 'clear'],
            $this->journal,
        );
        self::assertSame(self::BUILD, $this->state->getImportedBuildNumber());
    }

    public function testTheTemporaryDirectoryIsCleanedOnlyAfterTheEntityManagerIsCleared(): void
    {
        $this->writeExtractedArchive();

        $this->service(preExtracted: true)->downloadAndImport();

        self::assertTrue($this->extractedDirExistedWhenTheEntityManagerWasCleared);
        self::assertDirectoryDoesNotExist($this->extractedDir);
    }

    public function testTheArchiveIsDownloadedBeforeTheTransactionIsOpened(): void
    {
        $this->service(preExtracted: false)->downloadAndImport();

        self::assertSame(
            ['downloadArchive', 'beginTransaction', 'importCategories', 'importTypes', 'importPlanetSchematics', 'saveBuild', 'commit', 'clear'],
            $this->journal,
        );
    }

    public function testFailingTypesImportRollsBackWithoutCommitRecordingClearingOrCleanup(): void
    {
        $this->writeExtractedArchive();
        $failure = new \RuntimeException('types import failed');
        $this->inventoryImporter = $this->createStub(SdeInventoryImporter::class);
        $this->inventoryImporter->method('importCategories')->willReturnCallback(function (): void {
            $this->journal[] = 'importCategories';
        });
        $this->inventoryImporter->method('importTypes')->willReturnCallback(function () use ($failure): void {
            $this->journal[] = 'importTypes';

            throw $failure;
        });

        try {
            $this->service(preExtracted: true)->downloadAndImport();
            self::fail('The import failure must reach the caller');
        } catch (\RuntimeException $raised) {
            self::assertSame($failure, $raised);
        }

        self::assertSame(['beginTransaction', 'importCategories', 'importTypes', 'rollBack'], $this->journal);
        self::assertNull($this->state->getImportedBuildNumber());
        self::assertFileExists($this->extractedDir . '/types.jsonl');
        self::assertCount(1, $this->logger->errors);
    }

    public function testPartialImportRunsInTheSameTransactionAndRecordsNoBuild(): void
    {
        $this->writeExtractedArchive();

        $this->service(preExtracted: true)->downloadAndImport(null, ['inventory']);

        self::assertSame(['beginTransaction', 'importCategories', 'importTypes', 'commit', 'clear'], $this->journal);
        self::assertNull($this->state->getImportedBuildNumber());
        self::assertFileExists($this->extractedDir . '/types.jsonl');
    }

    public function testFailingPartialImportRollsBackWithoutClearingTheEntityManager(): void
    {
        $this->writeExtractedArchive();
        $this->planetaryImporter = $this->createStub(SdePlanetaryImporter::class);
        $this->planetaryImporter->method('importPlanetSchematics')->willReturnCallback(function (): void {
            $this->journal[] = 'importPlanetSchematics';

            throw new \RuntimeException('planetary import failed');
        });

        try {
            $this->service(preExtracted: true)->downloadAndImport(null, ['inventory', 'planetary']);
            self::fail('The import failure must reach the caller');
        } catch (\RuntimeException $raised) {
            self::assertSame('planetary import failed', $raised->getMessage());
        }

        self::assertSame(['beginTransaction', 'importCategories', 'importTypes', 'importPlanetSchematics', 'rollBack'], $this->journal);
    }

    private function writeExtractedArchive(): void
    {
        file_put_contents($this->extractedDir . '/types.jsonl', 'types');
        file_put_contents($this->extractedDir . '/_sde.jsonl', $this->buildRecord());
    }

    private function buildRecord(): string
    {
        return json_encode(['_key' => 'sde', 'buildNumber' => self::BUILD, 'releaseDate' => self::RELEASE_DATE], JSON_THROW_ON_ERROR);
    }

    private function archiveResponse(): MockResponse
    {
        $archivePath = $this->projectDir . '/archive-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($archivePath, \ZipArchive::CREATE);
        $zip->addFromString('types.jsonl', 'types');
        $zip->addFromString('_sde.jsonl', $this->buildRecord());
        $zip->close();

        return new MockResponse((string) file_get_contents($archivePath));
    }

    private function service(bool $preExtracted): SdeImportService
    {
        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            return match ($url) {
                self::LATEST_URL => new MockResponse($this->buildRecord()),
                self::ARCHIVE_URL => $this->downloadedArchive(),
                default => self::fail('Unexpected HTTP request to ' . $url),
            };
        });

        $buildStateRepository = $this->createStub(SdeBuildStateRepository::class);
        $buildStateRepository->method('current')->willReturn($this->state);
        $buildStateRepository->method('save')->willReturnCallback(function (): void {
            $this->journal[] = 'saveBuild';
        });

        return new SdeImportService(
            $httpClient,
            $this->logger,
            $this->inventoryImporter,
            $this->createStub(SdeMapImporter::class),
            $this->createStub(SdeBlueprintImporter::class),
            $this->createStub(SdeDogmaImporter::class),
            $this->createStub(SdeReferenceImporter::class),
            $this->planetaryImporter,
            new SdeLatestBuildFetcher($httpClient),
            $buildStateRepository,
            $this->entityManager(),
            new MockClock('2026-12-02 15:30:00 UTC'),
            $this->projectDir,
        );
    }

    private function downloadedArchive(): MockResponse
    {
        $this->journal[] = 'downloadArchive';

        return $this->archiveResponse();
    }

    private function entityManager(): EntityManagerInterface
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('beginTransaction')->willReturnCallback(function (): void {
            $this->journal[] = 'beginTransaction';
        });
        $connection->method('commit')->willReturnCallback(function (): void {
            $this->journal[] = 'commit';
        });
        $connection->method('rollBack')->willReturnCallback(function (): void {
            $this->journal[] = 'rollBack';
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('clear')->willReturnCallback(function (): void {
            $this->journal[] = 'clear';
            $this->extractedDirExistedWhenTheEntityManagerWasCleared = is_dir($this->extractedDir);
        });

        return $entityManager;
    }
}
