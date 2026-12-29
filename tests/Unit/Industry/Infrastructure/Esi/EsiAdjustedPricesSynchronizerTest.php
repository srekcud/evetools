<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Exception\EsiApiException;
use App\Industry\Infrastructure\Esi\EsiAdjustedPricesSynchronizer;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EsiAdjustedPricesSynchronizer::class)]
final class EsiAdjustedPricesSynchronizerTest extends TestCase
{
    use SimulatesPublicEsi;

    private const string ADJUSTED_PRICES_PATH = '/markets/prices/';
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int MEXALLON = 36;
    private const int SECONDS_PER_MINUTE = 60;
    private const int ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS = 24 * 3600;
    private const int SYNC_INTERVALS_KEPT_IN_CACHE = 3;

    public function testEachAdjustedPriceIsStoredByTypeIdAndEntriesWithoutAdjustedPriceAreSkipped(): void
    {
        $esiCostIndexCache = new ArrayAdapter();
        $synchronizer = $this->synchronizer([self::ADJUSTED_PRICES_PATH => [$this->jsonResponse($this->threeAdjustedPrices())]], cache: $esiCostIndexCache);

        $count = $synchronizer->sync();

        $this->assertSame(2, $count);
        $this->assertSame(5.12, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->get());
        $this->assertSame(11.75, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::PYERITE)->get());
        $this->assertFalse($esiCostIndexCache->getItem('esi_adjusted_price_' . self::MEXALLON)->isHit());
    }

    public function testLogsTheFetchThenTheNumberOfCachedAdjustedPrices(): void
    {
        $logger = new BufferingLogger();
        $synchronizer = $this->synchronizer([self::ADJUSTED_PRICES_PATH => [$this->jsonResponse($this->threeAdjustedPrices())]], logger: $logger);

        $synchronizer->sync();

        $this->assertSame(
            [
                ['info', 'Fetching ESI adjusted prices', []],
                ['info', 'ESI adjusted prices cached', ['count' => 2]],
            ],
            $logger->cleanLogs(),
        );
    }

    public function testServerErrorThrowsAndStoresNothing(): void
    {
        $esiCostIndexCache = new ArrayAdapter();
        $synchronizer = $this->synchronizer([
            self::ADJUSTED_PRICES_PATH => [new MockResponse('{"error":"Internal server error"}', ['http_code' => 500])],
        ], cache: $esiCostIndexCache);

        $thrown = null;
        try {
            $synchronizer->sync();
        } catch (\RuntimeException $caught) {
            $thrown = $caught;
        }

        $this->assertNotNull($thrown);
        $this->assertFalse($esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->isHit());
    }

    public function testEsiApiExceptionIsRethrownAsARuntimeExceptionNamingTheEndpointAndTheStatus(): void
    {
        $esiFailure = new EsiApiException('Service unavailable', 503, self::ADJUSTED_PRICES_PATH);
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willThrowException($esiFailure);
        $synchronizer = new EsiAdjustedPricesSynchronizer($esiClient, new ArrayAdapter(), new NullLogger());

        $thrown = null;
        try {
            $synchronizer->sync();
        } catch (\RuntimeException $caught) {
            $thrown = $caught;
        }

        $this->assertNotNull($thrown);
        $this->assertSame('ESI /markets/prices/ failed (HTTP 503): Service unavailable', $thrown->getMessage());
        $this->assertSame($esiFailure, $thrown->getPrevious());
    }

    public function testAdjustedPricesAreReadFromTheConfiguredEsiBaseUrl(): void
    {
        $synchronizer = $this->synchronizer(
            [self::ADJUSTED_PRICES_PATH => [$this->jsonResponse($this->threeAdjustedPrices())]],
            esiBaseUrl: self::CONFIGURED_ESI_BASE_URL,
        );

        $this->assertSame(2, $synchronizer->sync());
        $this->assertSame([self::CONFIGURED_ESI_BASE_URL . self::ADJUSTED_PRICES_PATH], $this->requestedUrls);
    }

    public function testRateLimitedRequestIsRetriedOnceAndStored(): void
    {
        $esiCostIndexCache = new ArrayAdapter();
        $synchronizer = $this->synchronizer([
            self::ADJUSTED_PRICES_PATH => [
                new MockResponse('{"error":"Too many requests"}', ['http_code' => 429, 'response_headers' => ['Retry-After' => '0']]),
                $this->jsonResponse($this->threeAdjustedPrices()),
            ],
        ], cache: $esiCostIndexCache);

        $count = $synchronizer->sync();

        $this->assertSame(2, $count);
        $this->assertSame(5.12, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->get());
        $this->assertCount(2, $this->requestedUrls);
    }

    public function testAdjustedPricesAreReadWithEsiClientGetWithoutToken(): void
    {
        $esiGetCalls = [];
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')
            ->willReturnCallback(function (string $endpoint, mixed $token = null) use (&$esiGetCalls): array {
                $esiGetCalls[] = [$endpoint, $token];

                return $this->threeAdjustedPrices();
            });

        $count = (new EsiAdjustedPricesSynchronizer($esiClient, new ArrayAdapter(), new NullLogger()))->sync();

        $this->assertSame(2, $count);
        $this->assertSame([[self::ADJUSTED_PRICES_PATH, null]], $esiGetCalls);
    }

    public function testAdjustedPriceIsStillServedAfterAFailedSyncUpToThreeSyncIntervals(): void
    {
        $clock = new MockClock();
        $esiCostIndexCache = new ArrayAdapter(clock: $clock);
        $this->synchronizer([self::ADJUSTED_PRICES_PATH => [$this->jsonResponse($this->threeAdjustedPrices())]], cache: $esiCostIndexCache)->sync();

        $clock->sleep(self::ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS + self::SECONDS_PER_MINUTE);

        $this->assertSame(5.12, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->get());

        $clock->sleep(self::SYNC_INTERVALS_KEPT_IN_CACHE * self::ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS - self::ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS - 2 * self::SECONDS_PER_MINUTE);

        $this->assertSame(5.12, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->get());
        $this->assertSame(11.75, $esiCostIndexCache->getItem('esi_adjusted_price_' . self::PYERITE)->get());
    }

    public function testAdjustedPriceExpiresOneMinutePastThreeSyncIntervals(): void
    {
        $clock = new MockClock();
        $esiCostIndexCache = new ArrayAdapter(clock: $clock);
        $this->synchronizer([self::ADJUSTED_PRICES_PATH => [$this->jsonResponse($this->threeAdjustedPrices())]], cache: $esiCostIndexCache)->sync();

        $clock->sleep(self::SYNC_INTERVALS_KEPT_IN_CACHE * self::ADJUSTED_PRICE_SYNC_INTERVAL_SECONDS + self::SECONDS_PER_MINUTE);

        $this->assertFalse($esiCostIndexCache->getItem('esi_adjusted_price_' . self::TRITANIUM)->isHit());
        $this->assertFalse($esiCostIndexCache->getItem('esi_adjusted_price_' . self::PYERITE)->isHit());
    }

    /**
     * @param array<string, list<MockResponse>> $esiResponsesByPath
     */
    private function synchronizer(
        array $esiResponsesByPath,
        string $esiBaseUrl = self::PRODUCTION_ESI_BASE_URL,
        ?ArrayAdapter $cache = null,
        LoggerInterface $logger = new NullLogger(),
    ): EsiAdjustedPricesSynchronizer {
        return new EsiAdjustedPricesSynchronizer(
            $this->esiClientAnswering($esiResponsesByPath, $esiBaseUrl),
            $cache ?? new ArrayAdapter(),
            $logger,
        );
    }

    /**
     * @return list<array{type_id: int, adjusted_price?: float, average_price?: float}>
     */
    private function threeAdjustedPrices(): array
    {
        return [
            ['type_id' => self::TRITANIUM, 'adjusted_price' => 5.12, 'average_price' => 4.98],
            ['type_id' => self::MEXALLON, 'average_price' => 60.4],
            ['type_id' => self::PYERITE, 'adjusted_price' => 11.75],
        ];
    }
}
