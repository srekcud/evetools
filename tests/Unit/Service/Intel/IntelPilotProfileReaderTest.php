<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelPilotProfileReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(IntelPilotProfileReader::class)]
#[Group('issue-2207')]
final class IntelPilotProfileReaderTest extends TestCase
{
    private const string CHARACTER_ENDPOINT = '/characters/2112207001/';
    private const string HISTORY_ENDPOINT = '/characters/2112207001/corporationhistory/';
    private const int PILOT_ID = 2_112_207_001;
    private const string NOW = '2027-01-01 12:00:00';

    public function testAgeIsComputedInWholeDaysAtTheClockDate(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => -4.2],
            self::HISTORY_ENDPOINT => [],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(2557, $profile['ageDays']);
    }

    public function testSecurityStatusIsReturnedAsTheEsiGivesIt(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => -4.2],
            self::HISTORY_ENDPOINT => [],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(-4.2, $profile['securityStatus']);
    }

    public function testCorporationsCountTheMembershipsThatOverlapTheLastNinetyDays(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => 0.0],
            self::HISTORY_ENDPOINT => [
                ['corporation_id' => 3, 'record_id' => 30, 'start_date' => '2026-12-01T00:00:00Z'],
                ['corporation_id' => 2, 'record_id' => 20, 'start_date' => '2026-09-01T00:00:00Z'],
                ['corporation_id' => 1, 'record_id' => 10, 'start_date' => '2026-03-01T00:00:00Z'],
            ],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(2, $profile['recentCorporationCount']);
    }

    public function testOneLongStandingCorporationCountsAsOne(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => 0.0],
            self::HISTORY_ENDPOINT => [['corporation_id' => 1, 'record_id' => 10, 'start_date' => '2021-05-01T00:00:00Z']],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(1, $profile['recentCorporationCount']);
    }

    public function testEmptyCorporationHistoryIsUnknownAndKeepsTheOtherFacts(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => 1.5],
            self::HISTORY_ENDPOINT => [],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(['ageDays' => 2557, 'securityStatus' => 1.5, 'recentCorporationCount' => null], $profile);
    }

    public function testMissingSecurityStatusIsUnknownNeverZero(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z'],
            self::HISTORY_ENDPOINT => [['corporation_id' => 1, 'record_id' => 10, 'start_date' => '2021-05-01T00:00:00Z']],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(['ageDays' => 2557, 'securityStatus' => null, 'recentCorporationCount' => 1], $profile);
    }

    public function testEsiErrorOnTheCharacterMakesAgeAndSecurityStatusUnknown(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => new EsiApiException('boom', 500),
            self::HISTORY_ENDPOINT => [['corporation_id' => 1, 'record_id' => 10, 'start_date' => '2021-05-01T00:00:00Z']],
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(['ageDays' => null, 'securityStatus' => null, 'recentCorporationCount' => 1], $profile);
    }

    public function testEsiErrorOnTheHistoryMakesTheCorporationCountUnknown(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => -4.2],
            self::HISTORY_ENDPOINT => new EsiApiException('not found', 404),
        ]);

        $profile = $reader->read(self::PILOT_ID);

        $this->assertSame(['ageDays' => 2557, 'securityStatus' => -4.2, 'recentCorporationCount' => null], $profile);
    }

    public function testAnErrorBudgetOrRateLimitAnswerIsPropagated(): void
    {
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => new EsiApiException('limit', 420),
            self::HISTORY_ENDPOINT => [],
        ]);

        $this->expectException(EsiApiException::class);

        $reader->read(self::PILOT_ID);
    }

    public function testAnswersAreKeptForADayAndFailuresAreNotCached(): void
    {
        $esiCalls = 0;
        $clock = new MockClock(self::NOW);
        $reader = $this->readerAnswering([
            self::CHARACTER_ENDPOINT => ['birthday' => '2020-01-01T00:00:00Z', 'security_status' => -4.2],
            self::HISTORY_ENDPOINT => new EsiApiException('boom', 500),
        ], $esiCalls, $clock);

        $reader->read(self::PILOT_ID);
        $reader->read(self::PILOT_ID);

        $this->assertSame(3, $esiCalls);
    }

    /**
     * @param array<string, array<mixed>|\Throwable> $answers
     */
    private function readerAnswering(array $answers, int &$calls = 0, ?MockClock $clock = null): IntelPilotProfileReader
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback(static function (string $endpoint) use ($answers, &$calls): array {
            ++$calls;
            $answer = $answers[$endpoint] ?? throw new \LogicException('Unexpected ESI endpoint '.$endpoint);
            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer;
        });

        return new IntelPilotProfileReader($esiClient, new ArrayAdapter(), $clock ?? new MockClock(self::NOW));
    }
}
