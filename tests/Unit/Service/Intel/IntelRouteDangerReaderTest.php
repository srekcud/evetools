<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelRouteDangerReader;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(IntelRouteDangerReader::class)]
#[Group('issue-2203')]
final class IntelRouteDangerReaderTest extends TestCase
{
    private const string NOW = '2027-01-01 12:00:00';
    private const int CAMPED_SYSTEM_ID = 30_203_001;
    private const int QUIET_SYSTEM_ID = 30_203_002;
    private const int FIRST_CROWD_SYSTEM_ID = 30_203_100;
    private const int CROWD_SIZE = 7;
    private const int MAX_FETCHES_PER_REQUEST = 5;
    private const int GATE_ID = 50_203_001;
    private const int OTHER_GATE_ID = 50_203_002;
    private const int HIC_TYPE_ID = 9_203_001;
    private const int CRUISER_TYPE_ID = 9_203_003;

    public function testKillAtAStargateWithAHeavyInterdictionCruiserGivesInterdictorAndGateKillWithTheKillAgeAndReadTime(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->killmail('2027-01-01T11:30:00Z', self::GATE_ID, self::HIC_TYPE_ID), $this->killmail('2027-01-01T11:50:00Z', null, self::CRUISER_TYPE_ID)])]);

        $result = $reader->read([self::CAMPED_SYSTEM_ID]);

        $this->assertSame([
            'retryAfterSeconds' => null,
            'systems' => [[
                'solarSystemId' => self::CAMPED_SYSTEM_ID,
                'state' => 'ready',
                'hints' => ['interdictor', 'gate_kill'],
                'killCount' => 2,
                'lastKillAt' => '2027-01-01T11:50:00+00:00',
                'readAt' => '2027-01-01T12:00:00+00:00',
            ]],
        ], $result);
    }

    public function testQuietSystemIsReadyWithoutHintsAndDoesNotCallTheEsi(): void
    {
        $esiCalls = 0;
        $reader = $this->readerAnswering([$this->okResponse([])], esiCalls: $esiCalls);

        $result = $reader->read([self::QUIET_SYSTEM_ID]);

        $this->assertSame(['solarSystemId' => self::QUIET_SYSTEM_ID, 'state' => 'ready', 'hints' => [], 'killCount' => 0, 'lastKillAt' => null, 'readAt' => '2027-01-01T12:00:00+00:00'], $result['systems'][0]);
        $this->assertSame(0, $esiCalls);
    }

    public function testNoKillmailReadGivesUnknownNotSafe(): void
    {
        $reader = $this->readerAnswering([new MockResponse('', ['http_code' => 500])]);

        $result = $reader->read([self::CAMPED_SYSTEM_ID]);

        $this->assertSame(['solarSystemId' => self::CAMPED_SYSTEM_ID, 'state' => 'unknown', 'hints' => null, 'killCount' => null, 'lastKillAt' => null, 'readAt' => null], $result['systems'][0]);
    }

    public function testMalformedKillmailsGiveUnknown(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([['killmail_time' => '2027-01-01T11:30:00Z']])]);

        $this->assertSame('unknown', $reader->read([self::CAMPED_SYSTEM_ID])['systems'][0]['state']);
    }

    public function testFailingStargateListGivesUnknownInsteadOfAHintWithoutGateKill(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->killmail('2027-01-01T11:30:00Z', self::GATE_ID, self::HIC_TYPE_ID)])], stargateFailure: new EsiApiException('ESI down'));

        $this->assertSame('unknown', $reader->read([self::CAMPED_SYSTEM_ID])['systems'][0]['state']);
    }

    public function testSystemWithoutAStargateListGivesUnknown(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->killmail('2027-01-01T11:30:00Z', self::GATE_ID, self::HIC_TYPE_ID)])], system: ['system_id' => self::CAMPED_SYSTEM_ID]);

        $this->assertSame('unknown', $reader->read([self::CAMPED_SYSTEM_ID])['systems'][0]['state']);
    }

    public function testStargateThatIsNotAnIntegerGivesUnknown(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->killmail('2027-01-01T11:30:00Z', self::GATE_ID, self::HIC_TYPE_ID)])], system: ['stargates' => ['gate']]);

        $this->assertSame('unknown', $reader->read([self::CAMPED_SYSTEM_ID])['systems'][0]['state']);
    }

    public function testOnlyFiveZkillboardReadsPerCallThenPendingAndTheCachedOnesAreFree(): void
    {
        $requests = 0;
        $crowd = range(self::FIRST_CROWD_SYSTEM_ID, self::FIRST_CROWD_SYSTEM_ID + self::CROWD_SIZE - 1);
        $reader = $this->readerAnswering(array_fill(0, self::CROWD_SIZE, $this->okResponse([])), requests: $requests);

        $firstCall = $reader->read($crowd);

        $this->assertSame(self::MAX_FETCHES_PER_REQUEST, $requests);
        $this->assertSame(['ready', 'ready', 'ready', 'ready', 'ready', 'pending', 'pending'], array_column($firstCall['systems'], 'state'));
        $this->assertSame(['solarSystemId' => $crowd[5], 'state' => 'pending', 'hints' => null, 'killCount' => null, 'lastKillAt' => null, 'readAt' => null], $firstCall['systems'][5]);

        $secondCall = $reader->read($crowd);

        $this->assertSame(self::CROWD_SIZE, $requests);
        $this->assertSame(array_fill(0, self::CROWD_SIZE, 'ready'), array_column($secondCall['systems'], 'state'));
    }

    public function testDuplicatesAreMergedAndTheOrderOfTheRequestIsKept(): void
    {
        $requests = 0;
        $reader = $this->readerAnswering([$this->okResponse([]), $this->okResponse([])], requests: $requests);

        $result = $reader->read([self::QUIET_SYSTEM_ID, self::CAMPED_SYSTEM_ID, self::QUIET_SYSTEM_ID]);

        $this->assertSame([self::QUIET_SYSTEM_ID, self::CAMPED_SYSTEM_ID], array_column($result['systems'], 'solarSystemId'));
        $this->assertSame(2, $requests);
    }

    public function testZkillboardLimitMakesTheRemainingSystemsUnknownWithTheRetryAfter(): void
    {
        $requests = 0;
        $reader = $this->readerAnswering([$this->okResponse([]), new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])], requests: $requests);

        $result = $reader->read([self::FIRST_CROWD_SYSTEM_ID, self::FIRST_CROWD_SYSTEM_ID + 1, self::FIRST_CROWD_SYSTEM_ID + 2]);

        $this->assertSame(2, $requests);
        $this->assertSame(45, $result['retryAfterSeconds']);
        $this->assertSame(['ready', 'unknown', 'unknown'], array_column($result['systems'], 'state'));
    }

    /**
     * @param list<MockResponse> $answers
     * @param array<string, mixed>|null $system
     */
    private function readerAnswering(array $answers, int &$requests = 0, int &$esiCalls = 0, ?EsiApiException $stargateFailure = null, ?array $system = null): IntelRouteDangerReader
    {
        $httpClient = new MockHttpClient(static function () use (&$answers, &$requests): MockResponse {
            ++$requests;

            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });
        $zkillboard = new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock(self::NOW), 'https://zkillboard.test');

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(static function () use (&$esiCalls, $stargateFailure, $system): array {
            ++$esiCalls;
            if (null !== $stargateFailure) {
                throw $stargateFailure;
            }

            return $system ?? ['stargates' => [self::GATE_ID, self::OTHER_GATE_ID]];
        });

        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('findGroupNamesByTypeIds')->willReturn([self::HIC_TYPE_ID => 'Heavy Interdiction Cruiser', self::CRUISER_TYPE_ID => 'Cruiser']);

        return new IntelRouteDangerReader($zkillboard, $esiClient, $typeRepository);
    }

    /**
     * @return array<string, mixed>
     */
    private function killmail(string $time, ?int $locationId, int $shipTypeId): array
    {
        return [
            'killmail_time' => $time,
            'attackers' => [['ship_type_id' => $shipTypeId]],
            'zkb' => null === $locationId ? [] : ['locationID' => $locationId],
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
