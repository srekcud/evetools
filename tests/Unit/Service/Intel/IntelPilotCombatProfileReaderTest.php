<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Intel\IntelPilotCombatProfileReader;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(IntelPilotCombatProfileReader::class)]
#[Group('issue-2206')]
final class IntelPilotCombatProfileReaderTest extends TestCase
{
    private const string NOW = '2027-01-01 12:00:00';
    private const int PILOT_ID = 2_206_001;
    private const int SHIP_TYPE_ID = 9_206_001;
    private const int SYSTEM_ID = 30_002_206;
    private const int MINIMUM_KILLS = 5;

    public function testFiveKillsGiveTheProfileWithTheNamesOfTheSystemsAndShips(): void
    {
        $reader = $this->readerAnswering([$this->okResponse($this->kills(self::MINIMUM_KILLS))]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame('ready', $profile['state']);
        $this->assertNull($profile['retryAfterSeconds']);
        $this->assertSame(5, $profile['killCount']);
        $this->assertSame(100, $profile['soloPercentage']);
        $this->assertSame(1.0, $profile['averageGangSize']);
        $this->assertSame(5, $profile['hourlyKills'][11]);
        $this->assertSame([['solarSystemId' => self::SYSTEM_ID, 'solarSystemName' => 'Kisogo', 'kills' => 5]], $profile['systems']);
        $this->assertSame([['shipTypeId' => self::SHIP_TYPE_ID, 'shipName' => 'Loki', 'kills' => 5]], $profile['ships']);
    }

    public function testFewerThanFiveKillsAreUnknownAndNeverFigures(): void
    {
        $profile = $this->readerAnswering([$this->okResponse($this->kills(self::MINIMUM_KILLS - 1))])->read(self::PILOT_ID);

        $this->assertSame(IntelPilotCombatProfileReader::withoutReading('unknown', null), $profile);
    }

    public function testNoKillAtAllIsUnknown(): void
    {
        $this->assertSame('unknown', $this->readerAnswering([$this->okResponse([])])->read(self::PILOT_ID)['state']);
    }

    public function testAnUnnamedSystemOrShipKeepsItsIdWithAnUnknownName(): void
    {
        $reader = $this->readerAnswering([$this->okResponse($this->kills(self::MINIMUM_KILLS))], [], []);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame([['solarSystemId' => self::SYSTEM_ID, 'solarSystemName' => null, 'kills' => 5]], $profile['systems']);
        $this->assertSame([['shipTypeId' => self::SHIP_TYPE_ID, 'shipName' => null, 'kills' => 5]], $profile['ships']);
    }

    public function testZkillboardLimitGivesUnavailableWithTheRetryAfterAndNoFigure(): void
    {
        $reader = $this->readerAnswering([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])]);

        $this->assertSame(IntelPilotCombatProfileReader::withoutReading('unavailable', 45), $reader->read(self::PILOT_ID));
    }

    public function testMalformedAnswerGivesUnavailableWithoutRetryAfter(): void
    {
        $this->assertSame(IntelPilotCombatProfileReader::withoutReading('unavailable', null), $this->readerAnswering([new MockResponse('<html>', ['http_code' => 200])])->read(self::PILOT_ID));
    }

    public function testWithoutReadingKeepsTheStateAndEmptiesEveryFigure(): void
    {
        $this->assertSame([
            'state' => 'unavailable',
            'retryAfterSeconds' => 30,
            'killCount' => null,
            'soloPercentage' => null,
            'averageGangSize' => null,
            'hourlyKills' => [],
            'systems' => [],
            'ships' => [],
        ], IntelPilotCombatProfileReader::withoutReading('unavailable', 30));
    }

    public function testTheKillsAreReadOnceWhenTheHotdropReaderAlreadyFetchedThem(): void
    {
        $requests = 0;
        $httpClient = new MockHttpClient(function () use (&$requests): MockResponse {
            ++$requests;

            return $this->okResponse($this->kills(self::MINIMUM_KILLS));
        });
        $zkillboard = new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock(self::NOW), 'https://zkillboard.test');
        $reader = new IntelPilotCombatProfileReader($zkillboard, $this->typeRepository(), $this->solarSystemRepository());

        $zkillboard->fetchKills(self::PILOT_ID);
        $reader->read(self::PILOT_ID);

        $this->assertSame(1, $requests);
    }

    /**
     * @param list<MockResponse> $answers
     * @param array<int, string>|null $shipNames
     * @param array<int, array<string, mixed>>|null $systems
     */
    private function readerAnswering(array $answers, ?array $shipNames = null, ?array $systems = null): IntelPilotCombatProfileReader
    {
        $httpClient = new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });
        $zkillboard = new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock(self::NOW), 'https://zkillboard.test');

        return new IntelPilotCombatProfileReader($zkillboard, $this->typeRepository($shipNames), $this->solarSystemRepository($systems));
    }

    /**
     * @param array<int, string>|null $shipNames
     */
    private function typeRepository(?array $shipNames = null): InvTypeRepository
    {
        $repository = $this->createStub(InvTypeRepository::class);
        $repository->method('findNamesByTypeIds')->willReturn($shipNames ?? [self::SHIP_TYPE_ID => 'Loki']);

        return $repository;
    }

    /**
     * @param array<int, array<string, mixed>>|null $systems
     */
    private function solarSystemRepository(?array $systems = null): MapSolarSystemRepository
    {
        $repository = $this->createStub(MapSolarSystemRepository::class);
        $repository->method('findWithRegionBySolarSystemIds')->willReturn($systems ?? [self::SYSTEM_ID => ['solarSystemId' => self::SYSTEM_ID, 'solarSystemName' => 'Kisogo', 'security' => -0.4, 'regionId' => 1, 'regionName' => 'Genesis', 'x' => 0.0, 'z' => 0.0]]);

        return $repository;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function kills(int $count): array
    {
        return array_map(fn (int $index): array => [
            'killmail_time' => '2027-01-01T11:'.str_pad((string) $index, 2, '0', STR_PAD_LEFT).':00Z',
            'attackers' => [['character_id' => self::PILOT_ID, 'ship_type_id' => self::SHIP_TYPE_ID]],
            'victim' => ['ship_type_id' => 1],
            'solar_system_id' => self::SYSTEM_ID,
            'zkb' => ['solo' => true],
        ], range(1, $count));
    }

    /**
     * @param list<array<string, mixed>> $payload
     */
    private function okResponse(array $payload): MockResponse
    {
        return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }
}
