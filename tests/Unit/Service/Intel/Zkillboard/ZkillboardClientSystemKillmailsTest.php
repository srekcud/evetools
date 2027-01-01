<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel\Zkillboard;

use App\Service\Intel\Zkillboard\SystemKillmail;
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
#[Group('issue-2203')]
final class ZkillboardClientSystemKillmailsTest extends TestCase
{
    private const string BASE_URL = 'https://zkillboard.test';
    private const int SYSTEM_ID = 30_203_001;
    private const int OTHER_SYSTEM_ID = 30_203_002;
    private const string NOW = '2027-01-01 12:00:00';
    private const int DEFAULT_RETRY_AFTER_SECONDS = 60;
    private const array KILLMAIL = [
        'killmail_time' => '2027-01-01T11:40:00Z',
        'attackers' => [['ship_type_id' => 9_203_001, 'weapon_type_id' => 9_203_002], ['damage_done' => 10]],
        'zkb' => ['locationID' => 50_203_001],
    ];

    public function testKillmailsOfTheLastHourAreReadWithTheirAttackersLocationAndTheReadTime(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse([self::KILLMAIL])], $requests);

        $result = $client->fetchSystemKillmails(self::SYSTEM_ID);

        $this->assertSame(strtotime(self::NOW.' UTC'), $result->readAt);
        $this->assertEquals([new SystemKillmail(
            strtotime('2027-01-01T11:40:00Z'),
            50_203_001,
            [['shipTypeId' => 9_203_001, 'weaponTypeId' => 9_203_002], ['shipTypeId' => null, 'weaponTypeId' => null]],
        )], $result->killmails);
        $this->assertSame([[
            'url' => 'https://zkillboard.test/api/solarSystemID/30203001/pastSeconds/3600/',
            'userAgent' => ['User-Agent: evetools (https://github.com/srekcud/evetools)'],
        ]], $requests);
    }

    public function testKillmailWithoutLocationHasANullLocation(): void
    {
        $killmail = self::KILLMAIL;
        $killmail['zkb'] = ['totalValue' => 10.0];
        $client = $this->clientAnswering([$this->okResponse([$killmail])]);

        $this->assertNull($client->fetchSystemKillmails(self::SYSTEM_ID)->killmails[0]->locationId);
    }

    public function testQuietSystemHasNoKillmailsButIsStillRead(): void
    {
        $client = $this->clientAnswering([$this->okResponse([])]);

        $this->assertSame([], $client->fetchSystemKillmails(self::SYSTEM_ID)->killmails);
    }

    public function testSecondReadIsServedFromTheCacheAndOtherSystemsAreNot(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse([self::KILLMAIL]), $this->okResponse([])], $requests);

        $this->assertFalse($client->isSystemCached(self::SYSTEM_ID));
        $first = $client->fetchSystemKillmails(self::SYSTEM_ID);
        $this->assertTrue($client->isSystemCached(self::SYSTEM_ID));
        $this->assertFalse($client->isSystemCached(self::OTHER_SYSTEM_ID));
        $second = $client->fetchSystemKillmails(self::SYSTEM_ID);

        $this->assertEquals($first, $second);
        $this->assertCount(1, $requests);
    }

    public function testCacheExpiresAfterOneHour(): void
    {
        $cache = new ArrayAdapter(clock: $clock = new MockClock(self::NOW));
        $client = $this->clientAnswering([$this->okResponse([self::KILLMAIL])], clock: $clock, cache: $cache);
        $client->fetchSystemKillmails(self::SYSTEM_ID);

        $clock->modify('+3601 seconds');

        $this->assertFalse($client->isSystemCached(self::SYSTEM_ID));
    }

    public function testLimitPausesEverySystemReadUntilTheRetryAfter(): void
    {
        $requests = [];
        $client = $this->clientAnswering([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])], $requests);

        try {
            $client->fetchSystemKillmails(self::SYSTEM_ID);
            $this->fail('Expected the zKillboard limit to be reported');
        } catch (ZkillboardUnavailableException $exception) {
            $this->assertSame(45, $exception->retryAfterSeconds);
        }
        try {
            $client->fetchSystemKillmails(self::OTHER_SYSTEM_ID);
            $this->fail('Expected the shared pause to apply to another system');
        } catch (ZkillboardUnavailableException $exception) {
            $this->assertSame(45, $exception->retryAfterSeconds);
        }

        $this->assertCount(1, $requests);
    }

    public function testAbsurdRetryAfterIsCappedToOneHour(): void
    {
        $client = $this->clientAnswering([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 99999999999']])]);

        try {
            $client->fetchSystemKillmails(self::SYSTEM_ID);
            $this->fail('Expected the zKillboard limit to be reported');
        } catch (ZkillboardUnavailableException $exception) {
            $this->assertSame(3600, $exception->retryAfterSeconds);
        }
    }

    public function testServerErrorIsUnavailableWithTheDefaultRetryAfter(): void
    {
        $client = $this->clientAnswering([new MockResponse('', ['http_code' => 500])]);

        try {
            $client->fetchSystemKillmails(self::SYSTEM_ID);
            $this->fail('Expected zKillboard to be reported unavailable');
        } catch (ZkillboardUnavailableException $exception) {
            $this->assertSame(self::DEFAULT_RETRY_AFTER_SECONDS, $exception->retryAfterSeconds);
        }
    }

    /**
     * @param array<mixed> $payload
     */
    #[DataProvider('malformedPayloads')]
    public function testMalformedPayloadIsAnExplicitError(array $payload): void
    {
        $client = $this->clientAnswering([$this->okResponse($payload)]);

        $this->expectException(\UnexpectedValueException::class);

        $client->fetchSystemKillmails(self::SYSTEM_ID);
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function malformedPayloads(): iterable
    {
        $without = static fn (string $field): array => [array_diff_key(self::KILLMAIL, [$field => true])];

        yield 'not a list' => [['killmail_time' => 'x']];
        yield 'entry is not an object' => [['oops']];
        yield 'without time' => [$without('killmail_time')];
        yield 'time is not a date' => [[[...self::KILLMAIL, 'killmail_time' => 'yesterday-ish']]];
        yield 'without attackers' => [$without('attackers')];
        yield 'without zkb' => [$without('zkb')];
        yield 'location is not an integer' => [[[...self::KILLMAIL, 'zkb' => ['locationID' => 'gate']]]];
        yield 'ship is not an integer' => [[[...self::KILLMAIL, 'attackers' => [['ship_type_id' => 'hic']]]]];
    }

    /**
     * @param list<MockResponse> $answers
     * @param list<array{url: string, userAgent: mixed}> $requests
     */
    private function clientAnswering(array $answers, array &$requests = [], ?MockClock $clock = null, ?ArrayAdapter $cache = null): ZkillboardClient
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$answers, &$requests): MockResponse {
            $requests[] = ['url' => $url, 'userAgent' => $options['normalized_headers']['user-agent'] ?? null];

            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });

        return new ZkillboardClient($httpClient, $cache ?? new ArrayAdapter(), $clock ?? new MockClock(self::NOW), self::BASE_URL);
    }

    /**
     * @param array<mixed> $payload
     */
    private function okResponse(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }
}
