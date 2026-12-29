<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Exception\EsiApiException;
use App\Industry\Infrastructure\Esi\EsiCostIndicesSynchronizer;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EsiCostIndicesSynchronizer::class)]
final class EsiCostIndicesSynchronizerTest extends TestCase
{
    use SimulatesPublicEsi;

    private const string COST_INDICES_PATH = '/industry/systems/';
    private const int JITA = 30000142;
    private const int PERIMETER = 30000144;
    private const int SECONDS_PER_MINUTE = 60;
    private const int COST_INDEX_SYNC_INTERVAL_SECONDS = 2 * 3600;
    private const int SYNC_INTERVALS_KEPT_IN_CACHE = 3;

    public function testOneCostIndexIsStoredPerSystemAndActivity(): void
    {
        $esiCostIndexCache = new ArrayAdapter();
        $synchronizer = $this->synchronizer([self::COST_INDICES_PATH => [$this->jsonResponse($this->twoSystemsCostIndices())]], cache: $esiCostIndexCache);

        $count = $synchronizer->sync();

        $this->assertSame(2, $count);
        $this->assertSame(0.0512, $esiCostIndexCache->getItem('esi_cost_index_30000142_manufacturing')->get());
        $this->assertSame(0.0213, $esiCostIndexCache->getItem('esi_cost_index_30000142_reaction')->get());
        $this->assertSame(0.0734, $esiCostIndexCache->getItem('esi_cost_index_30000144_manufacturing')->get());
        $this->assertSame(0.0021, $esiCostIndexCache->getItem('esi_cost_index_30000144_invention')->get());
        $this->assertFalse($esiCostIndexCache->getItem('esi_cost_index_30000144_reaction')->isHit());
    }

    public function testLogsTheFetchThenTheNumberOfCachedSystems(): void
    {
        $logger = new BufferingLogger();
        $synchronizer = $this->synchronizer([self::COST_INDICES_PATH => [$this->jsonResponse($this->twoSystemsCostIndices())]], logger: $logger);

        $synchronizer->sync();

        $this->assertSame(
            [
                ['info', 'Fetching ESI system cost indices', []],
                ['info', 'ESI system cost indices cached', ['count' => 2]],
            ],
            $logger->cleanLogs(),
        );
    }

    public function testServerErrorThrowsAndStoresNothing(): void
    {
        $esiCostIndexCache = new ArrayAdapter();
        $synchronizer = $this->synchronizer([
            self::COST_INDICES_PATH => [new MockResponse('{"error":"Internal server error"}', ['http_code' => 500])],
        ], cache: $esiCostIndexCache);

        $thrown = null;
        try {
            $synchronizer->sync();
        } catch (\RuntimeException $caught) {
            $thrown = $caught;
        }

        $this->assertNotNull($thrown);
        $this->assertFalse($esiCostIndexCache->getItem('esi_cost_index_30000142_manufacturing')->isHit());
    }

    public function testEsiApiExceptionIsRethrownAsARuntimeExceptionNamingTheEndpointAndTheStatus(): void
    {
        $esiFailure = new EsiApiException('Bad gateway', 502, self::COST_INDICES_PATH);
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException($esiFailure);
        $synchronizer = new EsiCostIndicesSynchronizer($esiClient, new ArrayAdapter(), new NullLogger());

        $thrown = null;
        try {
            $synchronizer->sync();
        } catch (\RuntimeException $caught) {
            $thrown = $caught;
        }

        $this->assertNotNull($thrown);
        $this->assertSame('ESI /industry/systems/ failed (HTTP 502): Bad gateway', $thrown->getMessage());
        $this->assertSame($esiFailure, $thrown->getPrevious());
    }

    public function testCostIndicesAreReadFromTheConfiguredEsiBaseUrl(): void
    {
        $synchronizer = $this->synchronizer(
            [self::COST_INDICES_PATH => [$this->jsonResponse($this->twoSystemsCostIndices())]],
            esiBaseUrl: self::CONFIGURED_ESI_BASE_URL,
        );

        $this->assertSame(2, $synchronizer->sync());
        $this->assertSame([self::CONFIGURED_ESI_BASE_URL . self::COST_INDICES_PATH], $this->requestedUrls);
    }

    public function testCostIndicesAreReadWithEsiClientGetWithoutToken(): void
    {
        $esiGetCalls = [];
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')
            ->willReturnCallback(function (string $endpoint, mixed $token = null) use (&$esiGetCalls): array {
                $esiGetCalls[] = [$endpoint, $token];

                return $this->twoSystemsCostIndices();
            });

        $count = (new EsiCostIndicesSynchronizer($esiClient, new ArrayAdapter(), new NullLogger()))->sync();

        $this->assertSame(2, $count);
        $this->assertSame([[self::COST_INDICES_PATH, null]], $esiGetCalls);
    }

    public function testCostIndexIsStillServedAfterAFailedSyncUpToThreeSyncIntervals(): void
    {
        $clock = new MockClock();
        $esiCostIndexCache = new ArrayAdapter(clock: $clock);
        $this->synchronizer([self::COST_INDICES_PATH => [$this->jsonResponse($this->twoSystemsCostIndices())]], cache: $esiCostIndexCache)->sync();

        $clock->sleep(self::COST_INDEX_SYNC_INTERVAL_SECONDS + self::SECONDS_PER_MINUTE);

        $this->assertSame(0.0512, $esiCostIndexCache->getItem('esi_cost_index_30000142_manufacturing')->get());

        $clock->sleep(self::SYNC_INTERVALS_KEPT_IN_CACHE * self::COST_INDEX_SYNC_INTERVAL_SECONDS - self::COST_INDEX_SYNC_INTERVAL_SECONDS - 2 * self::SECONDS_PER_MINUTE);

        $this->assertSame(0.0512, $esiCostIndexCache->getItem('esi_cost_index_30000142_manufacturing')->get());
        $this->assertSame(0.0734, $esiCostIndexCache->getItem('esi_cost_index_30000144_manufacturing')->get());
    }

    public function testCostIndexExpiresOneMinutePastThreeSyncIntervals(): void
    {
        $clock = new MockClock();
        $esiCostIndexCache = new ArrayAdapter(clock: $clock);
        $this->synchronizer([self::COST_INDICES_PATH => [$this->jsonResponse($this->twoSystemsCostIndices())]], cache: $esiCostIndexCache)->sync();

        $clock->sleep(self::SYNC_INTERVALS_KEPT_IN_CACHE * self::COST_INDEX_SYNC_INTERVAL_SECONDS + self::SECONDS_PER_MINUTE);

        $this->assertFalse($esiCostIndexCache->getItem('esi_cost_index_30000142_manufacturing')->isHit());
    }

    /**
     * @param array<string, list<MockResponse>> $esiResponsesByPath
     */
    private function synchronizer(
        array $esiResponsesByPath,
        string $esiBaseUrl = self::PRODUCTION_ESI_BASE_URL,
        ?ArrayAdapter $cache = null,
        LoggerInterface $logger = new NullLogger(),
    ): EsiCostIndicesSynchronizer {
        return new EsiCostIndicesSynchronizer(
            $this->esiClientAnswering($esiResponsesByPath, $esiBaseUrl),
            $cache ?? new ArrayAdapter(),
            $logger,
        );
    }

    /**
     * @return list<array{solar_system_id: int, cost_indices: list<array{activity: string, cost_index: float}>}>
     */
    private function twoSystemsCostIndices(): array
    {
        return [
            ['solar_system_id' => self::JITA, 'cost_indices' => [
                ['activity' => 'manufacturing', 'cost_index' => 0.0512],
                ['activity' => 'reaction', 'cost_index' => 0.0213],
            ]],
            ['solar_system_id' => self::PERIMETER, 'cost_indices' => [
                ['activity' => 'manufacturing', 'cost_index' => 0.0734],
                ['activity' => 'invention', 'cost_index' => 0.0021],
            ]],
        ];
    }
}
