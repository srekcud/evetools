<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Repository\Sde\InvTypeRepository;
use App\Service\Intel\IntelPilotHotdropReader;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(IntelPilotHotdropReader::class)]
#[Group('issue-2204')]
final class IntelPilotHotdropReaderTest extends TestCase
{
    private const string NOW = '2027-01-01 12:00:00';
    private const int PILOT_ID = 2_204_001;
    private const int PILOT_SHIP_TYPE_ID = 9_204_010;
    private const int CYNO_TYPE_ID = 9_204_001;
    private const int COVERT_CYNO_TYPE_ID = 9_204_002;
    private const array ALL_UNKNOWN = ['cyno', 'covert_cyno', 'black_ops', 'capital'];

    public function testTwoCynoLossesAndTwoCovertCynoLossesGiveBothHintsAndNothingUnknown(): void
    {
        $reader = $this->readerAnswering([
            $this->okResponse([]),
            $this->okResponse([$this->loss(self::CYNO_TYPE_ID), $this->loss(self::CYNO_TYPE_ID), $this->loss(self::COVERT_CYNO_TYPE_ID), $this->loss(self::COVERT_CYNO_TYPE_ID)]),
        ]);

        $this->assertSame(['state' => 'ready', 'retryAfterSeconds' => null, 'hints' => ['cyno', 'covert_cyno'], 'unknownHints' => []], $reader->read(self::PILOT_ID));
    }

    public function testOneCynoLossGivesNoHintButIsNotUnknown(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([]), $this->okResponse([$this->loss(self::CYNO_TYPE_ID)])]);

        $this->assertSame(['state' => 'ready', 'retryAfterSeconds' => null, 'hints' => [], 'unknownHints' => []], $reader->read(self::PILOT_ID));
    }

    public function testBlackOpsKillsGiveBlackOpsWhileTheCynoHintsStayUnknownWithoutLosses(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->kill(), $this->kill()]), $this->okResponse([])]);

        $this->assertSame(['state' => 'ready', 'retryAfterSeconds' => null, 'hints' => ['black_ops'], 'unknownHints' => ['cyno', 'covert_cyno']], $reader->read(self::PILOT_ID));
    }

    public function testNeitherKillsNorLossesGiveUnknownNotAbsent(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([]), $this->okResponse([])]);

        $this->assertSame(['state' => 'unknown', 'retryAfterSeconds' => null, 'hints' => [], 'unknownHints' => self::ALL_UNKNOWN], $reader->read(self::PILOT_ID));
    }

    public function testZkillboardLimitOnTheLossesGivesUnavailableWithTheRetryAfterAndNoHint(): void
    {
        $reader = $this->readerAnswering([$this->okResponse([$this->kill(), $this->kill()]), new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])]);

        $this->assertSame(['state' => 'unavailable', 'retryAfterSeconds' => 45, 'hints' => [], 'unknownHints' => self::ALL_UNKNOWN], $reader->read(self::PILOT_ID));
    }

    public function testMalformedAnswerGivesUnavailableWithoutRetryAfter(): void
    {
        $reader = $this->readerAnswering([new MockResponse('<html>', ['http_code' => 200])]);

        $this->assertSame(['state' => 'unavailable', 'retryAfterSeconds' => null, 'hints' => [], 'unknownHints' => self::ALL_UNKNOWN], $reader->read(self::PILOT_ID));
    }

    public function testWithoutReadingKeepsTheStateAndMarksEveryHintUnknown(): void
    {
        $this->assertSame(['state' => 'unknown', 'retryAfterSeconds' => null, 'hints' => [], 'unknownHints' => self::ALL_UNKNOWN], IntelPilotHotdropReader::withoutReading('unknown', null));
        $this->assertSame(['state' => 'unavailable', 'retryAfterSeconds' => 30, 'hints' => [], 'unknownHints' => self::ALL_UNKNOWN], IntelPilotHotdropReader::withoutReading('unavailable', 30));
    }

    /**
     * @param list<MockResponse> $answers
     */
    private function readerAnswering(array $answers): IntelPilotHotdropReader
    {
        $httpClient = new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? throw new \LogicException('No answer prepared for this request');
        });
        $clock = new MockClock(self::NOW);
        $zkillboard = new ZkillboardClient($httpClient, new ArrayAdapter(), $clock, 'https://zkillboard.test');

        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('findGroupNamesByTypeIds')->willReturn([self::CYNO_TYPE_ID => 'Cynosural Field Generator', self::COVERT_CYNO_TYPE_ID => 'Cynosural Field Generator', self::PILOT_SHIP_TYPE_ID => 'Black Ops']);
        $typeRepository->method('findNamesByTypeIds')->willReturn([self::CYNO_TYPE_ID => 'Cynosural Field Generator I', self::COVERT_CYNO_TYPE_ID => 'Covert Cynosural Field Generator I']);

        return new IntelPilotHotdropReader($zkillboard, $typeRepository, $clock);
    }

    /**
     * @return array<string, mixed>
     */
    private function kill(): array
    {
        return [
            'killmail_time' => '2027-01-01T11:00:00Z',
            'attackers' => [['character_id' => self::PILOT_ID, 'ship_type_id' => self::PILOT_SHIP_TYPE_ID]],
            'victim' => ['ship_type_id' => 1],
            'solar_system_id' => 30_000_001,
            'zkb' => ['solo' => false],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loss(int $generatorTypeId): array
    {
        return [
            'killmail_time' => '2027-01-01T10:00:00Z',
            'attackers' => [['character_id' => 1, 'ship_type_id' => 2]],
            'victim' => ['ship_type_id' => 3, 'items' => [['flag' => 27, 'item_type_id' => $generatorTypeId]]],
            'solar_system_id' => 30_000_001,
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
