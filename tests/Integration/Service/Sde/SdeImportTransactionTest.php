<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Sde;

use App\Service\Sde\SdeImportService;
use App\Service\Sde\SdeLatestBuildFetcher;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(SdeImportService::class)]
#[Group('issue-1555')]
final class SdeImportTransactionTest extends IntegrationTestCase
{
    private const LATEST_URL = 'https://developers.eveonline.com/static-data/tranquility/latest.jsonl';
    private const BUILD = 3_555_001;
    private const UNTOUCHED_REGION_ID = 10_555_001;
    private const STORED_PLAN_KEY = 'plan_computed_on_the_previous_sde';

    private string $projectDir;
    private string $sdeDirectory;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        parent::setUp();
        $this->filesystem = new Filesystem();
        $this->projectDir = sys_get_temp_dir() . '/sde-1555-' . bin2hex(random_bytes(4));
        $this->sdeDirectory = $this->projectDir . '/var/sde';
        $this->filesystem->mkdir($this->sdeDirectory);
        $this->insertPreviousInventory();
        $this->insertUntouchedRegion();
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->projectDir);
        parent::tearDown();
    }

    public function testInventoryImportReplacesThePreviousRowsAndLeavesTheOtherSectionsUntouched(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines());

        $this->importInventory();

        self::assertEquals(
            [
                ['category_id' => 1_555_101, 'category_name' => 'New Category Gamma', 'published' => true, 'icon_id' => 21],
                ['category_id' => 1_555_102, 'category_name' => 'New Category Delta', 'published' => false, 'icon_id' => null],
            ],
            $this->rows('SELECT category_id, category_name, published, icon_id FROM sde_inv_categories ORDER BY category_id'),
        );
        self::assertEquals(
            [
                ['type_id' => 3_555_101, 'type_name' => 'New Type Gamma', 'group_id' => 2_555_101, 'market_group_id' => 4_555_101, 'mass' => 310.75, 'volume' => 7.5, 'base_price' => '42000.00', 'published' => true],
                ['type_id' => 3_555_102, 'type_name' => 'New Type Delta', 'group_id' => 2_555_102, 'market_group_id' => null, 'mass' => 12.0, 'volume' => 0.01, 'base_price' => '777.77', 'published' => false],
            ],
            $this->rows('SELECT type_id, type_name, group_id, market_group_id, mass, volume, base_price, published FROM sde_inv_types ORDER BY type_id'),
        );
        self::assertEquals(
            [['type_id' => 3_555_101, 'material_type_id' => 3_555_102, 'quantity' => 40]],
            $this->rows('SELECT type_id, material_type_id, quantity FROM sde_inv_type_materials ORDER BY type_id, material_type_id'),
        );
        self::assertEquals($this->untouchedRegionRows(), $this->rows('SELECT region_id, region_name FROM sde_map_regions WHERE region_id = ' . self::UNTOUCHED_REGION_ID));
    }

    public function testATypesFileThatCannotBeReadAfterValidCategoriesAndGroupsKeepsThePreviousSde(): void
    {
        $this->writeInventoryFiles(typesLines: [
            ['_key' => 3_555_101, 'groupID' => 2_555_101, 'marketGroupID' => 4_555_101, 'name' => ['en' => 'New Type Gamma'], 'mass' => 310.75, 'volume' => 7.5, 'basePrice' => 42000, 'published' => true],
            ['_key' => 3_555_102, 'groupID' => 2_555_102, 'marketGroupID' => [4_555_101], 'name' => ['en' => 'New Type Delta']],
        ]);

        $failure = $this->importInventoryExpectingFailure();

        self::assertInstanceOf(\TypeError::class, $failure);
        $this->assertPreviousInventoryIsIntact();
        self::assertEquals($this->untouchedRegionRows(), $this->rows('SELECT region_id, region_name FROM sde_map_regions WHERE region_id = ' . self::UNTOUCHED_REGION_ID));
    }

    public function testAMissingTypeMaterialsFileAfterTheTypesWereImportedKeepsThePreviousSde(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines(), withTypeMaterials: false);

        $failure = $this->importInventoryExpectingFailure();

        self::assertInstanceOf(\RuntimeException::class, $failure);
        self::assertSame('SDE file not found: typeMaterials.jsonl', $failure->getMessage());
        $this->assertPreviousInventoryIsIntact();
        self::assertEquals($this->untouchedRegionRows(), $this->rows('SELECT region_id, region_name FROM sde_map_regions WHERE region_id = ' . self::UNTOUCHED_REGION_ID));
    }

    public function testTheReplicationRoleIsTheDefaultOneAfterASuccessfulImport(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines());

        $this->importInventory();

        self::assertSame('origin', $this->em->getConnection()->fetchOne('SHOW session_replication_role'));
    }

    public function testTheReplicationRoleIsTheDefaultOneAfterAFailedImport(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines(), withTypeMaterials: false);

        $this->importInventoryExpectingFailure();

        self::assertSame('origin', $this->em->getConnection()->fetchOne('SHOW session_replication_role'));
    }

    #[Group('issue-2187')]
    public function testASuccessfulImportEmptiesTheStoredPlans(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines());
        $pool = $this->poolHoldingAStoredPlan();

        $this->importInventory();

        self::assertFalse($pool->hasItem(self::STORED_PLAN_KEY));
    }

    #[Group('issue-2187')]
    public function testAnImportFailingHalfwayStillEmptiesTheStoredPlans(): void
    {
        $this->writeInventoryFiles(typesLines: $this->validTypesLines(), withTypeMaterials: false);
        $pool = $this->poolHoldingAStoredPlan();

        $this->importInventoryExpectingFailure();

        self::assertFalse($pool->hasItem(self::STORED_PLAN_KEY));
    }

    private function poolHoldingAStoredPlan(): CacheItemPoolInterface
    {
        $pool = self::getContainer()->get('stored_plan.cache');
        $pool->save($pool->getItem(self::STORED_PLAN_KEY)->set('plan'));
        self::assertTrue($pool->hasItem(self::STORED_PLAN_KEY));

        return $pool;
    }

    private function assertPreviousInventoryIsIntact(): void
    {
        self::assertEquals(
            [
                ['category_id' => 1_555_001, 'category_name' => 'Old Category Alpha', 'published' => true, 'icon_id' => 11],
                ['category_id' => 1_555_002, 'category_name' => 'Old Category Beta', 'published' => false, 'icon_id' => null],
            ],
            $this->rows('SELECT category_id, category_name, published, icon_id FROM sde_inv_categories WHERE category_id BETWEEN 1555000 AND 1555099 ORDER BY category_id'),
        );
        self::assertEquals(
            [
                ['group_id' => 2_555_001, 'group_name' => 'Old Group Alpha', 'category_id' => 1_555_001],
                ['group_id' => 2_555_002, 'group_name' => 'Old Group Beta', 'category_id' => 1_555_002],
            ],
            $this->rows('SELECT group_id, group_name, category_id FROM sde_inv_groups WHERE group_id BETWEEN 2555000 AND 2555099 ORDER BY group_id'),
        );
        self::assertEquals(
            [
                ['type_id' => 3_555_001, 'type_name' => 'Old Type Alpha', 'group_id' => 2_555_001, 'market_group_id' => 4_555_001, 'mass' => 1250.5, 'volume' => 3.2, 'base_price' => '15000.00', 'published' => true],
                ['type_id' => 3_555_002, 'type_name' => 'Old Type Beta', 'group_id' => 2_555_002, 'market_group_id' => null, 'mass' => 80.25, 'volume' => 0.5, 'base_price' => '920.50', 'published' => false],
            ],
            $this->rows('SELECT type_id, type_name, group_id, market_group_id, mass, volume, base_price, published FROM sde_inv_types WHERE type_id BETWEEN 3555000 AND 3555099 ORDER BY type_id'),
        );
        self::assertSame(
            [],
            $this->rows('SELECT category_id FROM sde_inv_categories WHERE category_id BETWEEN 1555100 AND 1555199'),
        );
    }

    private function importInventory(): void
    {
        $this->service()->downloadAndImport(null, ['inventory']);
        $this->em->clear();
    }

    private function importInventoryExpectingFailure(): \Throwable
    {
        try {
            $this->service()->downloadAndImport(null, ['inventory']);
        } catch (\Throwable $failure) {
            $this->em->clear();

            return $failure;
        }

        self::fail('The import failure must reach the caller');
    }

    private function service(): SdeImportService
    {
        $container = self::getContainer();
        $httpClient = new MockHttpClient(function (string $method, string $url): MockResponse {
            return match ($url) {
                self::LATEST_URL => new MockResponse($this->buildRecord()),
                default => self::fail('Unexpected HTTP request to ' . $url),
            };
        });

        $overrides = [
            'httpClient' => $httpClient,
            'logger' => new NullLogger(),
            'latestBuildFetcher' => new SdeLatestBuildFetcher($httpClient),
            'entityManager' => $this->em,
            'clock' => new MockClock('2026-12-02 15:30:00 UTC'),
            'projectDir' => $this->projectDir,
        ];
        $arguments = [];
        foreach ((new \ReflectionMethod(SdeImportService::class, '__construct'))->getParameters() as $parameter) {
            $type = (string) $parameter->getType();
            $arguments[] = $overrides[$parameter->getName()]
                ?? $container->get(CacheItemPoolInterface::class === ltrim($type, '?') ? 'stored_plan.cache' : ltrim($type, '?'));
        }

        return new SdeImportService(...$arguments);
    }

    private function buildRecord(): string
    {
        return json_encode(['_key' => 'sde', 'buildNumber' => self::BUILD, 'releaseDate' => '2026-12-01T09:30:00Z'], JSON_THROW_ON_ERROR);
    }

    /** @return list<array<string, mixed>> */
    private function validTypesLines(): array
    {
        return [
            ['_key' => 3_555_101, 'groupID' => 2_555_101, 'marketGroupID' => 4_555_101, 'name' => ['en' => 'New Type Gamma'], 'mass' => 310.75, 'volume' => 7.5, 'basePrice' => 42000, 'published' => true],
            ['_key' => 3_555_102, 'groupID' => 2_555_102, 'name' => ['en' => 'New Type Delta'], 'mass' => 12.0, 'volume' => 0.01, 'basePrice' => 777.77, 'published' => false],
        ];
    }

    /** @param list<array<string, mixed>> $typesLines */
    private function writeInventoryFiles(array $typesLines, bool $withTypeMaterials = true): void
    {
        file_put_contents($this->sdeDirectory . '/_sde.jsonl', $this->buildRecord());
        $this->writeJsonl('categories.jsonl', [
            ['_key' => 1_555_101, 'name' => ['en' => 'New Category Gamma'], 'published' => true, 'iconID' => 21],
            ['_key' => 1_555_102, 'name' => ['en' => 'New Category Delta'], 'published' => false],
        ]);
        $this->writeJsonl('groups.jsonl', [
            ['_key' => 2_555_101, 'categoryID' => 1_555_101, 'name' => ['en' => 'New Group Gamma'], 'published' => true],
            ['_key' => 2_555_102, 'categoryID' => 1_555_102, 'name' => ['en' => 'New Group Delta'], 'published' => false],
        ]);
        $this->writeJsonl('marketGroups.jsonl', [
            ['_key' => 4_555_101, 'name' => ['en' => 'New Market Gamma'], 'hasTypes' => true],
            ['_key' => 4_555_102, 'name' => ['en' => 'New Market Delta'], 'hasTypes' => false, 'parentGroupID' => 4_555_101],
        ]);
        $this->writeJsonl('types.jsonl', $typesLines);
        if ($withTypeMaterials) {
            $this->writeJsonl('typeMaterials.jsonl', [
                ['_key' => 3_555_101, 'materials' => [['materialTypeID' => 3_555_102, 'quantity' => 40]]],
            ]);
        }
    }

    /** @param list<array<string, mixed>> $rows */
    private function writeJsonl(string $file, array $rows): void
    {
        file_put_contents($this->sdeDirectory . '/' . $file, implode("\n", array_map(static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR), $rows)) . "\n");
    }

    private function insertPreviousInventory(): void
    {
        $connection = $this->em->getConnection();
        $connection->insert('sde_inv_categories', ['category_id' => 1_555_001, 'category_name' => 'Old Category Alpha', 'published' => true, 'icon_id' => 11], ['published' => ParameterType::BOOLEAN]);
        $connection->insert('sde_inv_categories', ['category_id' => 1_555_002, 'category_name' => 'Old Category Beta', 'published' => false, 'icon_id' => null], ['published' => ParameterType::BOOLEAN]);
        foreach ([[2_555_001, 'Old Group Alpha', 1_555_001], [2_555_002, 'Old Group Beta', 1_555_002]] as [$groupId, $groupName, $categoryId]) {
            $connection->insert('sde_inv_groups', [
                'group_id' => $groupId,
                'group_name' => $groupName,
                'category_id' => $categoryId,
                'published' => true,
                'use_base_price' => false,
                'anchored' => false,
                'anchorable' => false,
                'fittable_non_singleton' => false,
            ], [
                'published' => ParameterType::BOOLEAN,
                'use_base_price' => ParameterType::BOOLEAN,
                'anchored' => ParameterType::BOOLEAN,
                'anchorable' => ParameterType::BOOLEAN,
                'fittable_non_singleton' => ParameterType::BOOLEAN,
            ]);
        }
        $connection->insert('sde_inv_market_groups', ['market_group_id' => 4_555_001, 'market_group_name' => 'Old Market Alpha', 'has_types' => true, 'parent_group_id' => null], ['has_types' => ParameterType::BOOLEAN]);
        $connection->insert('sde_inv_types', ['type_id' => 3_555_001, 'type_name' => 'Old Type Alpha', 'group_id' => 2_555_001, 'market_group_id' => 4_555_001, 'mass' => 1250.5, 'volume' => 3.2, 'base_price' => '15000.00', 'published' => true], ['published' => ParameterType::BOOLEAN]);
        $connection->insert('sde_inv_types', ['type_id' => 3_555_002, 'type_name' => 'Old Type Beta', 'group_id' => 2_555_002, 'market_group_id' => null, 'mass' => 80.25, 'volume' => 0.5, 'base_price' => '920.50', 'published' => false], ['published' => ParameterType::BOOLEAN]);
    }

    private function insertUntouchedRegion(): void
    {
        $this->em->getConnection()->insert('sde_map_regions', ['region_id' => self::UNTOUCHED_REGION_ID, 'region_name' => 'Untouched Region']);
    }

    /** @return list<array{region_id: int, region_name: string}> */
    private function untouchedRegionRows(): array
    {
        return [['region_id' => self::UNTOUCHED_REGION_ID, 'region_name' => 'Untouched Region']];
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        return $this->em->getConnection()->fetchAllAssociative($sql);
    }
}
