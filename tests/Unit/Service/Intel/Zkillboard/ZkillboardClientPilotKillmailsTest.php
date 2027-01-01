<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel\Zkillboard;

use App\Service\Intel\Zkillboard\PilotKillmail;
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
#[Group('issue-2204')]
#[Group('issue-2206')]
final class ZkillboardClientPilotKillmailsTest extends TestCase
{
    private const string BASE_URL = 'https://zkillboard.test';
    private const string NOW = '2027-01-01 12:00:00';
    private const int PILOT_ID = 2_204_001;
    private const int OTHER_PILOT_ID = 2_204_002;
    private const int SOLAR_SYSTEM_ID = 30_002_206;
    private const int PILOT_SHIP_TYPE_ID = 9_204_010;
    private const int CYNO_TYPE_ID = 9_204_001;
    private const int CARGO_CYNO_TYPE_ID = 9_204_004;
    private const int LOW_SLOT_TYPE_ID = 9_204_005;
    private const int FIRST_HIGH_SLOT_FLAG = 27;
    private const int LAST_HIGH_SLOT_FLAG = 34;

    public function testKillsGiveTheShipOfThePilotAmongTheAttackersAndTheAttackerCount(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse([$this->kill('2027-01-01T11:00:00Z')])], $requests);

        $kills = $client->fetchKills(self::PILOT_ID);

        $this->assertEquals([new PilotKillmail(strtotime('2027-01-01T11:00:00Z'), 3, self::PILOT_SHIP_TYPE_ID, [], false, self::SOLAR_SYSTEM_ID)], $kills);
        $this->assertSame([[
            'url' => 'https://zkillboard.test/api/kills/characterID/2204001/',
            'userAgent' => ['User-Agent: evetools (https://github.com/srekcud/evetools)'],
        ]], $requests);
    }

    public function testKillsCarryTheSoloFlagOfZkillboardAndTheSolarSystem(): void
    {
        $solo = $this->kill('2027-01-01T11:00:00Z');
        $solo['zkb'] = ['solo' => true];
        $solo['solar_system_id'] = 30_000_142;

        $kills = $this->clientAnswering([$this->okResponse([$solo, $this->kill('2027-01-01T10:00:00Z')])])->fetchKills(self::PILOT_ID);

        $this->assertSame([true, false], array_map(static fn (PilotKillmail $kill): bool => $kill->solo, $kills));
        $this->assertSame([30_000_142, self::SOLAR_SYSTEM_ID], array_map(static fn (PilotKillmail $kill): int => $kill->solarSystemId, $kills));
    }

    public function testKillWithoutThePilotAmongItsAttackersHasAnUnknownShip(): void
    {
        $killmail = $this->kill('2027-01-01T11:00:00Z');
        $killmail['attackers'] = [['character_id' => self::OTHER_PILOT_ID, 'ship_type_id' => 1]];

        $this->assertNull($this->clientAnswering([$this->okResponse([$killmail])])->fetchKills(self::PILOT_ID)[0]->shipTypeId);
    }

    public function testPilotAttackerWithoutAShipTypeHasAnUnknownShip(): void
    {
        $killmail = $this->kill('2027-01-01T11:00:00Z');
        $killmail['attackers'] = [['character_id' => self::PILOT_ID]];

        $this->assertNull($this->clientAnswering([$this->okResponse([$killmail])])->fetchKills(self::PILOT_ID)[0]->shipTypeId);
    }

    public function testLossesGiveTheVictimShipAndOnlyTheHighSlotTypes(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse([$this->loss('2027-01-01T10:00:00Z')])], $requests);

        $losses = $client->fetchLosses(self::PILOT_ID);

        $this->assertEquals([new PilotKillmail(strtotime('2027-01-01T10:00:00Z'), 1, self::PILOT_SHIP_TYPE_ID, [self::CYNO_TYPE_ID], false, self::SOLAR_SYSTEM_ID)], $losses);
        $this->assertSame('https://zkillboard.test/api/losses/characterID/2204001/', $requests[0]['url']);
    }

    public function testHighSlotFlagsRunFromTwentySevenToThirtyFour(): void
    {
        $loss = $this->loss('2027-01-01T10:00:00Z');
        $loss['victim']['items'] = [
            ['flag' => self::FIRST_HIGH_SLOT_FLAG - 1, 'item_type_id' => 1],
            ['flag' => self::FIRST_HIGH_SLOT_FLAG, 'item_type_id' => 2],
            ['flag' => self::LAST_HIGH_SLOT_FLAG, 'item_type_id' => 3],
            ['flag' => self::LAST_HIGH_SLOT_FLAG + 1, 'item_type_id' => 4],
        ];

        $this->assertSame([2, 3], $this->clientAnswering([$this->okResponse([$loss])])->fetchLosses(self::PILOT_ID)[0]->highSlotTypeIds);
    }

    public function testLossWithoutItemsHasNoHighSlotType(): void
    {
        $loss = $this->loss('2027-01-01T10:00:00Z');
        unset($loss['victim']['items']);

        $this->assertSame([], $this->clientAnswering([$this->okResponse([$loss])])->fetchLosses(self::PILOT_ID)[0]->highSlotTypeIds);
    }

    public function testPilotWithoutKillsIsAnEmptyListNotAnError(): void
    {
        $this->assertSame([], $this->clientAnswering([$this->okResponse([])])->fetchKills(self::PILOT_ID));
    }

    public function testKillsAndLossesHaveSeparateCachesReadOnceAnHour(): void
    {
        $requests = [];
        $client = $this->clientAnswering([$this->okResponse([$this->kill('2027-01-01T11:00:00Z')]), $this->okResponse([$this->loss('2027-01-01T10:00:00Z')])], $requests);

        $kills = $client->fetchKills(self::PILOT_ID);
        $losses = $client->fetchLosses(self::PILOT_ID);

        $this->assertEquals($kills, $client->fetchKills(self::PILOT_ID));
        $this->assertEquals($losses, $client->fetchLosses(self::PILOT_ID));
        $this->assertCount(2, $requests);
    }

    public function testCacheExpiresAfterOneHourAndIsPerPilot(): void
    {
        $requests = [];
        $cache = new ArrayAdapter(clock: $clock = new MockClock(self::NOW));
        $client = $this->clientAnswering([$this->okResponse([]), $this->okResponse([]), $this->okResponse([])], $requests, $clock, $cache);

        $client->fetchKills(self::PILOT_ID);
        $client->fetchKills(self::OTHER_PILOT_ID);
        $this->assertCount(2, $requests);

        $clock->modify('+3601 seconds');
        $client->fetchKills(self::PILOT_ID);

        $this->assertCount(3, $requests);
    }

    public function testLimitPausesTheKillAndLossReadsUntilTheRetryAfter(): void
    {
        $requests = [];
        $client = $this->clientAnswering([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])], $requests);

        foreach ([static fn () => $client->fetchKills(self::PILOT_ID), static fn () => $client->fetchLosses(self::PILOT_ID), static fn () => $client->fetchStats(self::PILOT_ID)] as $read) {
            try {
                $read();
                $this->fail('Expected the zKillboard limit to be reported');
            } catch (ZkillboardUnavailableException $exception) {
                $this->assertSame(45, $exception->retryAfterSeconds);
            }
        }

        $this->assertCount(1, $requests);
    }

    public function testServerErrorIsUnavailable(): void
    {
        $this->expectException(ZkillboardUnavailableException::class);

        $this->clientAnswering([new MockResponse('', ['http_code' => 500])])->fetchLosses(self::PILOT_ID);
    }

    /**
     * @param array<mixed> $payload
     */
    #[DataProvider('malformedLossPayloads')]
    public function testMalformedLossesAreRejectedInsteadOfGuessed(array $payload): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->clientAnswering([$this->okResponse($payload)])->fetchLosses(self::PILOT_ID);
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function malformedLossPayloads(): iterable
    {
        $loss = self::lossFixture('2027-01-01T10:00:00Z');

        yield 'not a list' => [['killmail_id' => 1]];
        yield 'entry not an object' => [['text']];
        yield 'no victim' => [[[...$loss, 'victim' => null]]];
        yield 'no victim ship' => [[[...$loss, 'victim' => ['items' => []]]]];
        yield 'no time' => [[[...$loss, 'killmail_time' => null]]];
        yield 'no attackers' => [[[...$loss, 'attackers' => null]]];
        yield 'items not a list' => [[[...$loss, 'victim' => ['ship_type_id' => 1, 'items' => 'cargo']]]];
        yield 'item not an object' => [[[...$loss, 'victim' => ['ship_type_id' => 1, 'items' => ['cargo']]]]];
        yield 'item without a flag' => [[[...$loss, 'victim' => ['ship_type_id' => 1, 'items' => [['item_type_id' => 1]]]]]];
        yield 'no zkb' => [[[...$loss, 'zkb' => null]]];
        yield 'solo not a boolean' => [[[...$loss, 'zkb' => ['solo' => 1]]]];
        yield 'no solo' => [[[...$loss, 'zkb' => []]]];
        yield 'no solar system' => [[[...$loss, 'solar_system_id' => null]]];
        yield 'solar system not an integer' => [[[...$loss, 'solar_system_id' => '30000142']]];
        yield 'item without a type' => [[[...$loss, 'victim' => ['ship_type_id' => 1, 'items' => [['flag' => 27]]]]]];
    }

    public function testNonJsonAnswerIsRejected(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->clientAnswering([new MockResponse('<html>', ['http_code' => 200])])->fetchKills(self::PILOT_ID);
    }

    /**
     * @param list<MockResponse> $answers
     * @param list<array{url: string, userAgent: list<string>}> $requests
     */
    private function clientAnswering(array $answers, array &$requests = [], ?MockClock $clock = null, ?ArrayAdapter $cache = null): ZkillboardClient
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options) use (&$answers, &$requests): MockResponse {
            $requests[] = ['url' => $url, 'userAgent' => array_values(array_filter($options['headers'], static fn (string $header): bool => str_starts_with($header, 'User-Agent:')))];

            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });

        return new ZkillboardClient($httpClient, $cache ?? new ArrayAdapter(), $clock ?? new MockClock(self::NOW), self::BASE_URL);
    }

    /**
     * @return array<string, mixed>
     */
    private function kill(string $time): array
    {
        return [
            'killmail_time' => $time,
            'attackers' => [
                ['character_id' => self::OTHER_PILOT_ID, 'ship_type_id' => 1],
                ['character_id' => self::PILOT_ID, 'ship_type_id' => self::PILOT_SHIP_TYPE_ID],
                ['damage_done' => 10],
            ],
            'victim' => ['ship_type_id' => 2],
            'solar_system_id' => self::SOLAR_SYSTEM_ID,
            'zkb' => ['solo' => false],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loss(string $time): array
    {
        return self::lossFixture($time);
    }

    /**
     * @return array<string, mixed>
     */
    private static function lossFixture(string $time): array
    {
        return [
            'killmail_time' => $time,
            'attackers' => [['character_id' => self::OTHER_PILOT_ID, 'ship_type_id' => 1]],
            'victim' => [
                'character_id' => self::PILOT_ID,
                'ship_type_id' => self::PILOT_SHIP_TYPE_ID,
                'items' => [
                    ['flag' => self::FIRST_HIGH_SLOT_FLAG, 'item_type_id' => self::CYNO_TYPE_ID, 'quantity_dropped' => 1],
                    ['flag' => 5, 'item_type_id' => self::CARGO_CYNO_TYPE_ID, 'quantity_dropped' => 1],
                    ['flag' => 12, 'item_type_id' => self::LOW_SLOT_TYPE_ID, 'quantity_destroyed' => 1],
                ],
            ],
            'solar_system_id' => self::SOLAR_SYSTEM_ID,
            'zkb' => ['solo' => false],
        ];
    }

    /**
     * @param array<mixed> $payload
     */
    private function okResponse(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }
}
