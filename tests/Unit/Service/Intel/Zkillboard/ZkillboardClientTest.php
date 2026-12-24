<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel\Zkillboard;

use App\Service\Intel\Zkillboard\PilotKillboardStats;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use App\Service\Intel\Zkillboard\ZkillboardUnavailableException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(ZkillboardClient::class)]
#[Group('issue-1671')]
final class ZkillboardClientTest extends TestCase
{
    private const string BASE_URL = 'https://zkillboard.test';
    private const int ACTIVE_PILOT_ID = 2_112_171_001;
    private const int UNKNOWN_PILOT_ID = 2_112_171_002;
    private const int INACTIVE_PILOT_ID = 2_112_171_003;
    private const int OTHER_PILOT_ID = 2_112_171_004;
    private const int DEFAULT_RETRY_AFTER_SECONDS = 60;
    private const int SERVER_ERROR = 500;

    public function testActivePilotStatsAreReadFromTheDocumentedFields(): void
    {
        $client = $this->clientAnswering([$this->okResponse($this->fixture('active_pilot'))]);

        $stats = $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertEquals(new PilotKillboardStats(
            shipsDestroyed: 412,
            shipsLost: 37,
            recentKills: 12,
            topShips: [
                ['shipTypeId' => 9_171_001, 'shipName' => 'Harrier Mk II', 'groupId' => 9_171, 'groupName' => 'Assault Frigate', 'kills' => 140],
                ['shipTypeId' => 9_171_002, 'shipName' => 'Sable Warden', 'groupId' => 541, 'groupName' => 'Interdictor', 'kills' => 90],
                ['shipTypeId' => 9_171_003, 'shipName' => 'Ironclad Pike', 'groupId' => 894, 'groupName' => 'Heavy Interdiction Cruiser', 'kills' => 33],
            ],
            stargateKills: 80,
            locationKills: 120,
        ), $stats);
    }

    public function testRequestIsAGetOnTheKillsStatisticsUrlWithTheApplicationUserAgent(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse($this->fixture('active_pilot'))], $requests);

        $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertSame('evetools (https://github.com/srekcud/evetools)', ZkillboardClient::USER_AGENT);
        $this->assertSame([[
            'method' => 'GET',
            'url' => 'https://zkillboard.test/api/stats/characterID/2112171001/kills/',
            'userAgent' => ['User-Agent: evetools (https://github.com/srekcud/evetools)'],
        ]], $requests);
    }

    public function testPilotWithoutRecentActivityHasZeroRecentKillsAndNoStargateKills(): void
    {
        $client = $this->clientAnswering([$this->okResponse($this->fixture('inactive_pilot'))]);

        $stats = $client->fetchStats(self::INACTIVE_PILOT_ID);

        $this->assertEquals(new PilotKillboardStats(
            shipsDestroyed: 3,
            shipsLost: 19,
            recentKills: 0,
            topShips: [['shipTypeId' => 9_171_004, 'shipName' => 'Mallard Scout', 'groupId' => 9_172, 'groupName' => 'Frigate', 'kills' => 3]],
            stargateKills: 0,
            locationKills: 3,
        ), $stats);
    }

    public function testActivePvpWithoutTheKillsEntryMeansZeroRecentKills(): void
    {
        $payload = $this->fixture('active_pilot');
        unset($payload['activepvp']['kills']);
        $client = $this->clientAnswering([$this->okResponse($payload)]);

        $stats = $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertSame(0, $stats?->recentKills);
        $this->assertSame(412, $stats->shipsDestroyed);
    }

    public function testPilotAbsentFromZkillboardIsUnknown(): void
    {
        $client = $this->clientAnswering([$this->okResponse($this->fixture('unknown_pilot'))]);

        $this->assertNull($client->fetchStats(self::UNKNOWN_PILOT_ID));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function singleCounterFields(): iterable
    {
        yield 'only shipsDestroyed' => ['shipsLost'];
        yield 'only shipsLost' => ['shipsDestroyed'];
    }

    #[DataProvider('singleCounterFields')]
    public function testOneCounterMissingMakesThePilotUnknown(string $missingField): void
    {
        $payload = $this->fixture('active_pilot');
        unset($payload[$missingField]);
        $client = $this->clientAnswering([$this->okResponse($payload)]);

        $this->assertNull($client->fetchStats(self::ACTIVE_PILOT_ID));
    }

    public function testTwoZeroCountersMakeThePilotUnknownAndNeverAZeroScore(): void
    {
        $payload = $this->fixture('active_pilot');
        $payload['shipsDestroyed'] = 0;
        $payload['shipsLost'] = 0;
        $client = $this->clientAnswering([$this->okResponse($payload)]);

        $this->assertNull($client->fetchStats(self::ACTIVE_PILOT_ID));
    }

    /**
     * @return iterable<string, array{list<int|string>, bool, mixed}>
     */
    public static function malformedFields(): iterable
    {
        $integerPaths = [
            'shipsDestroyed' => ['shipsDestroyed'],
            'shipsLost' => ['shipsLost'],
            'activepvp.kills.count' => ['activepvp', 'kills', 'count'],
            'ship kills' => ['topLists', 0, 'values', 0, 'kills'],
            'ship shipTypeID' => ['topLists', 0, 'values', 0, 'shipTypeID'],
            'ship groupID' => ['topLists', 0, 'values', 0, 'groupID'],
            'location kills' => ['topLists', 2, 'values', 0, 'kills'],
        ];
        $stringPaths = [
            'ship shipName' => ['topLists', 0, 'values', 0, 'shipName'],
            'ship groupName' => ['topLists', 0, 'values', 0, 'groupName'],
            'location locationName' => ['topLists', 2, 'values', 0, 'locationName'],
        ];
        foreach ($integerPaths as $name => $path) {
            yield "$name as string" => [$path, false, '7'];
            yield "$name as float" => [$path, false, 7.5];
            yield "$name as null" => [$path, false, null];
        }
        foreach ($stringPaths as $name => $path) {
            yield "$name as integer" => [$path, false, 7];
            yield "$name as null" => [$path, false, null];
            yield "$name absent" => [$path, true, null];
        }
        foreach (['activepvp.kills.count' => ['activepvp', 'kills', 'count'], 'ship kills' => ['topLists', 0, 'values', 0, 'kills'], 'ship shipTypeID' => ['topLists', 0, 'values', 0, 'shipTypeID'], 'ship groupID' => ['topLists', 0, 'values', 0, 'groupID'], 'location kills' => ['topLists', 2, 'values', 0, 'kills']] as $name => $path) {
            yield "$name absent" => [$path, true, null];
        }
        yield 'topLists as string' => [['topLists'], false, 'none'];
        yield 'topLists entry values as string' => [['topLists', 0, 'values'], false, 'none'];
        yield 'topLists entry values absent' => [['topLists', 0, 'values'], true, null];
        yield 'activepvp as string' => [['activepvp'], false, 'none'];
        yield 'activepvp.kills as integer' => [['activepvp', 'kills'], false, 12];
    }

    /**
     * @param list<int|string> $path
     */
    #[DataProvider('malformedFields')]
    public function testMalformedFieldRaisesAnExplicitErrorInsteadOfADefault(array $path, bool $removeField, mixed $wrongValue): void
    {
        $client = $this->clientAnswering([$this->okResponse(self::withField($this->fixture('active_pilot'), $path, $removeField, $wrongValue))]);

        $this->expectException(\UnexpectedValueException::class);

        $client->fetchStats(self::ACTIVE_PILOT_ID);
    }

    public function testRateLimitBlocksEveryPilotWithoutAnyHttpCallUntilTheDeadlineThenResumes(): void
    {
        $requests = [];
        $clock = new MockClock('2026-12-24 12:00:00');
        $client = $this->clientAnswering([
            new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 120']]),
            $this->okResponse($this->fixture('active_pilot')),
        ], $requests, $clock);

        $this->assertUnavailableFor(120, static fn () => $client->fetchStats(self::ACTIVE_PILOT_ID));
        $this->assertCount(1, $requests);

        $clock->sleep(30);
        $this->assertUnavailableFor(90, static fn () => $client->fetchStats(self::OTHER_PILOT_ID));
        $this->assertCount(1, $requests);

        $clock->sleep(90);
        $stats = $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertCount(2, $requests);
        $this->assertSame(412, $stats?->shipsDestroyed);
    }

    /**
     * @return iterable<string, array{int, list<string>, int}>
     */
    public static function limitAnswers(): iterable
    {
        yield '429 without Retry-After' => [429, [], self::DEFAULT_RETRY_AFTER_SECONDS];
        yield '503 with Retry-After' => [503, ['Retry-After: 15'], 15];
    }

    /**
     * @param list<string> $headers
     */
    #[DataProvider('limitAnswers')]
    public function testLimitAnswerCarriesTheRetryAfterOrTheSixtySecondsDefault(int $statusCode, array $headers, int $expectedRetryAfterSeconds): void
    {
        $client = $this->clientAnswering([new MockResponse('', ['http_code' => $statusCode, 'response_headers' => $headers])]);

        $this->assertUnavailableFor($expectedRetryAfterSeconds, static fn () => $client->fetchStats(self::ACTIVE_PILOT_ID));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failingAnswers(): iterable
    {
        yield 'server error' => [new MockResponse('', ['http_code' => self::SERVER_ERROR])];
        yield 'network error' => [new MockResponse('', ['error' => 'connection reset'])];
    }

    #[DataProvider('failingAnswers')]
    public function testOtherFailuresAreUnavailableAndNeverCached(MockResponse $failure): void
    {
        $requests = [];
        $client = $this->clientAnswering([$failure, $this->okResponse($this->fixture('active_pilot'))], $requests);

        try {
            $client->fetchStats(self::ACTIVE_PILOT_ID);
            $this->fail('The failure must surface as ZkillboardUnavailableException');
        } catch (ZkillboardUnavailableException) {
            $this->assertCount(1, $requests);
        }

        $stats = $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertCount(2, $requests);
        $this->assertSame(412, $stats?->shipsDestroyed);
    }

    public function testReadyStateIsServedFromTheCacheWithoutAnotherHttpCall(): void
    {
        $requests = [];
        $cache = new ArrayAdapter();
        $client = $this->clientAnswering([$this->okResponse($this->fixture('active_pilot'))], $requests, cache: $cache);

        $first = $client->fetchStats(self::ACTIVE_PILOT_ID);
        $second = $client->fetchStats(self::ACTIVE_PILOT_ID);

        $this->assertCount(1, $requests);
        $this->assertEquals($first, $second);
        $this->assertSame(412, $second?->shipsDestroyed);
        $this->assertTrue($cache->getItem('intel_zkill_2112171001')->isHit());
    }

    public function testUnknownStateIsCachedToo(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse($this->fixture('unknown_pilot'))], $requests);

        $this->assertNull($client->fetchStats(self::UNKNOWN_PILOT_ID));
        $this->assertNull($client->fetchStats(self::UNKNOWN_PILOT_ID));

        $this->assertCount(1, $requests);
    }

    /**
     * @param list<MockResponse> $answers
     * @param list<array{method: string, url: string, userAgent: ?list<string>}> $requests
     */
    private function clientAnswering(array $answers, array &$requests = [], ?MockClock $clock = null, ?ArrayAdapter $cache = null): ZkillboardClient
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$answers, &$requests): MockResponse {
            $requests[] = ['method' => $method, 'url' => $url, 'userAgent' => $options['normalized_headers']['user-agent'] ?? null];

            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });

        return new ZkillboardClient($httpClient, $cache ?? new ArrayAdapter(), $clock ?? new MockClock('2026-12-24 12:00:00'), self::BASE_URL);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function okResponse(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../../../../Fixtures/Zkillboard/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<int|string, mixed> $payload
     * @param list<int|string> $path
     *
     * @return array<int|string, mixed>
     */
    private static function withField(array $payload, array $path, bool $remove, mixed $value): array
    {
        $key = array_shift($path);
        if ([] === $path) {
            if ($remove) {
                unset($payload[$key]);
            } else {
                $payload[$key] = $value;
            }

            return $payload;
        }
        $payload[$key] = self::withField($payload[$key], $path, $remove, $value);

        return $payload;
    }

    private function assertUnavailableFor(int $expectedRetryAfterSeconds, \Closure $call): void
    {
        try {
            $call();
            $this->fail('zKillboard must be reported unavailable');
        } catch (ZkillboardUnavailableException $exception) {
            $this->assertSame($expectedRetryAfterSeconds, $exception->retryAfterSeconds);
        }
    }
}
