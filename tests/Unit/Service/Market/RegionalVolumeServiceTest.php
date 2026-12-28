<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Constant\EveConstants;
use App\Service\ESI\EsiClient;
use App\Service\Market\AverageDailyVolume;
use App\Service\Market\RegionalVolumeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(RegionalVolumeService::class)]
final class RegionalVolumeServiceTest extends TestCase
{
    private const int THE_FORGE = EveConstants::THE_FORGE_REGION_ID;
    private const int HEIMATAR = 10000030;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int ONE_DAY = 86400;
    private const int TWO_DAYS = 172800;

    private MockClock $clock;
    private ArrayAdapter $cache;
    private array $requestedBatches = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->cache = new ArrayAdapter(clock: $this->clock);
        $this->requestedBatches = [];
    }

    public function testCachedDailyVolumesOfTheForgeAreReadFromTheJitaKeysAsFloatsAndOmitUncachedTypes(): void
    {
        $this->seed('jita_volume_34', 155);
        $this->seed('jita_volume_36', 0.0);

        $volumes = $this->volumesOverHistories([])->getCachedDailyVolumes([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $this->assertSame([self::TRITANIUM => 155.0, self::MEXALLON => 0.0], $volumes);
    }

    public function testCachedDailyVolumesOfARegionAreReadFromTheRegionKeysAndTheForgeKeepsTheJitaKeys(): void
    {
        $this->seed('jita_volume_34', 155.5);
        $this->seed('volume_10000030_34', 80.25);
        $service = $this->volumesOverHistories([]);

        $this->assertSame([self::TRITANIUM => 80.25], $service->getCachedDailyVolumesForRegion(self::HEIMATAR, [self::TRITANIUM, self::PYERITE]));
        $this->assertSame([self::TRITANIUM => 155.5], $service->getCachedDailyVolumesForRegion(self::THE_FORGE, [self::TRITANIUM, self::PYERITE]));
    }

    public function testAverageDailyVolumesServeTheCachedTypesAndFetchOnlyTheOthersFromTheForgeHistory(): void
    {
        $this->seed('jita_volume_34', 155.5);
        $service = $this->volumesOverHistories([
            self::PYERITE => $this->history([300, 0]),
            self::MEXALLON => [],
        ]);

        $volumes = $service->getAverageDailyVolumes([self::TRITANIUM, self::PYERITE, self::MEXALLON]);

        $this->assertSame([self::TRITANIUM => 155.5, self::PYERITE => 150.0, self::MEXALLON => 0.0], $volumes);
        $this->assertSame([[
            self::PYERITE => '/markets/10000002/history/?type_id=35',
            self::MEXALLON => '/markets/10000002/history/?type_id=36',
        ]], $this->requestedBatches);
    }

    public function testFetchedAverageDailyVolumesAreKeptForOneDayUnderTheJitaKey(): void
    {
        $service = $this->volumesOverHistories([self::PYERITE => $this->history([90, 110])]);

        $service->getAverageDailyVolumes([self::PYERITE]);

        $this->clock->sleep(self::ONE_DAY - 1);
        $this->assertSame(100.0, $this->cache->getItem('jita_volume_35')->get());
        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem('jita_volume_35')->isHit());
    }

    public function testATypeWhoseHistoryFailedIsLeftOutAndNotCached(): void
    {
        $service = $this->volumesOverHistories([self::PYERITE => null, self::MEXALLON => $this->history([40])]);

        $volumes = $service->getAverageDailyVolumes([self::PYERITE, self::MEXALLON]);

        $this->assertSame([self::MEXALLON => 40.0], $volumes);
        $this->assertFalse($this->cache->getItem('jita_volume_35')->isHit());
    }

    public function testUncachedHistoriesAreRequestedTenTypesAtATime(): void
    {
        $typeIds = range(1000, 1010);
        $service = $this->volumesOverHistories(array_fill_keys($typeIds, $this->history([10])));

        $volumes = $service->getAverageDailyVolumes($typeIds);

        $this->assertSame(array_fill_keys($typeIds, 10.0), $volumes);
        $this->assertSame([10, 1], array_map('count', $this->requestedBatches));
    }

    public function testSyncStoresTheAverageUnderTheRegionKeyForTwoDaysAndReportsTheCounts(): void
    {
        $service = $this->volumesOverHistories([
            self::TRITANIUM => $this->history([100, 101, 101]),
            self::PYERITE => [],
        ]);

        $result = $service->syncRegionalDailyVolumes(self::HEIMATAR, [self::TRITANIUM, self::PYERITE]);

        $this->assertSame(['synced' => 2, 'failed' => 0, 'aborted' => false], $result);
        $this->assertSame([[
            self::TRITANIUM => '/markets/10000030/history/?type_id=34',
            self::PYERITE => '/markets/10000030/history/?type_id=35',
        ]], $this->requestedBatches);
        $this->assertSame(100.67, $this->cache->getItem('volume_10000030_34')->get());
        $this->assertSame(0.0, $this->cache->getItem('volume_10000030_35')->get());
        $this->assertFalse($this->cache->getItem('jita_volume_34')->isHit());
        $this->clock->sleep(self::TWO_DAYS - 1);
        $this->assertTrue($this->cache->getItem('volume_10000030_34')->isHit());
        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem('volume_10000030_34')->isHit());
    }

    public function testSyncOfTheForgeStoresTheAverageUnderTheJitaKeyForTwoDays(): void
    {
        $service = $this->volumesOverHistories([self::MEXALLON => $this->history([60, 80])]);

        $service->syncRegionalDailyVolumes(self::THE_FORGE, [self::MEXALLON]);

        $this->assertFalse($this->cache->getItem('volume_10000002_36')->isHit());
        $this->clock->sleep(self::TWO_DAYS - 1);
        $this->assertSame(70.0, $this->cache->getItem('jita_volume_36')->get());
        $this->clock->sleep(2);
        $this->assertFalse($this->cache->getItem('jita_volume_36')->isHit());
    }

    public function testSyncRequestsTwentyTypesPerBatchAndCountsTheTypesWhoseHistoryFailed(): void
    {
        $typeIds = range(1000, 1024);
        $histories = array_fill_keys($typeIds, $this->history([10]));
        $histories[1003] = null;
        $service = $this->volumesOverHistories($histories);

        $result = $service->syncRegionalDailyVolumes(self::HEIMATAR, $typeIds);

        $this->assertSame(['synced' => 24, 'failed' => 1, 'aborted' => false], $result);
        $this->assertSame([20, 5], array_map('count', $this->requestedBatches));
        $this->assertFalse($this->cache->getItem('volume_10000030_1003')->isHit());
    }

    public function testSyncGivesUpAfterThreeConsecutiveBatchesWithoutAnyAnswer(): void
    {
        $typeIds = range(1000, 1079);
        $service = $this->volumesOverHistories(array_fill_keys($typeIds, null));

        $result = $service->syncRegionalDailyVolumes(self::HEIMATAR, $typeIds);

        $this->assertSame(['synced' => 0, 'failed' => 60, 'aborted' => true], $result);
        $this->assertCount(3, $this->requestedBatches);
    }

    public function testNonConsecutiveFailedBatchesDoNotAbort(): void
    {
        $typeIds = range(1000, 1079);
        $histories = array_fill_keys(range(1040, 1059), $this->history([10]));
        $service = $this->volumesOverHistories($histories);

        $result = $service->syncRegionalDailyVolumes(self::HEIMATAR, $typeIds);

        $this->assertSame(['synced' => 20, 'failed' => 60, 'aborted' => false], $result);
        $this->assertSame([20, 20, 20, 20], array_map('count', $this->requestedBatches));
    }

    public function testAbandoningTheSyncAfterThreeConsecutiveFailedBatchesLogsAWarningWithTheCounts(): void
    {
        $logger = $this->recordingLogger();
        $typeIds = range(1000, 1079);
        $service = $this->volumesOverHistories([self::TRITANIUM => $this->history([10])], $logger);

        $service->syncRegionalDailyVolumes(self::HEIMATAR, $typeIds);

        $this->assertSame([[
            'level' => 'warning',
            'message' => 'Regional volume sync abandoned, ESI keeps failing',
            'context' => ['regionId' => self::HEIMATAR, 'synced' => 0, 'failed' => 60],
        ]], $logger->records);
    }

    public function testASyncWithoutThreeConsecutiveFailedBatchesLogsNoWarning(): void
    {
        $logger = $this->recordingLogger();
        $histories = array_fill_keys(range(1040, 1059), $this->history([10]));
        $service = $this->volumesOverHistories($histories, $logger);

        $service->syncRegionalDailyVolumes(self::HEIMATAR, range(1000, 1079));

        $this->assertSame([], $logger->records);
    }

    private function volumesOverHistories(array $historiesByTypeId, ?LoggerInterface $logger = null): RegionalVolumeService
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getBatch')->willReturnCallback(function (array $endpoints) use ($historiesByTypeId): array {
            $this->requestedBatches[] = $endpoints;

            return array_map(
                static fn (string $endpoint): ?array => $historiesByTypeId[(int) substr($endpoint, strrpos($endpoint, '=') + 1)] ?? null,
                $endpoints,
            );
        });

        return new RegionalVolumeService($esiClient, $this->cache, new AverageDailyVolume(), $logger ?? new NullLogger());
    }

    private function recordingLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ($level !== 'info') {
                    $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
                }
            }
        };
    }

    private function history(array $volumes): array
    {
        return array_map(
            static fn (int $volume): array => ['date' => '2026-01-01', 'order_count' => 1, 'volume' => $volume, 'lowest' => 1.0, 'highest' => 2.0, 'average' => 1.5],
            $volumes,
        );
    }

    private function seed(string $key, int|float $volume): void
    {
        $item = $this->cache->getItem($key);
        $item->set($volume);
        $this->cache->save($item);
    }
}
