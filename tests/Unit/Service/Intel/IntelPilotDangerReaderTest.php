<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Service\ESI\EsiClient;
use App\Service\Intel\IntelPilotDangerReader;
use App\Service\Intel\IntelPilotResolver;
use App\Service\Intel\IntelPilotStandingReader;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(IntelPilotDangerReader::class)]
#[Group('issue-1671')]
final class IntelPilotDangerReaderTest extends TestCase
{
    private const string AFFILIATION_ENDPOINT = '/characters/affiliation/';
    private const string CORPORATION_CONTACTS = '/corporations/98171001/contacts/';
    private const string ALLIANCE_CONTACTS = '/alliances/99171001/contacts/';
    private const int MAX_FETCHES_PER_REQUEST = 5;

    private const int ACTIVE_PILOT_ID = 2_112_171_001;
    private const int UNKNOWN_PILOT_ID = 2_112_171_002;
    private const int INACTIVE_PILOT_ID = 2_112_171_003;
    private const int FIRST_CROWD_PILOT_ID = 2_112_171_201;
    private const int CROWD_SIZE = 7;

    private const array RED_STANDING = ['state' => 'red', 'value' => -5.0, 'source' => 'character', 'reason' => null];
    private const array NEUTRAL_STANDING = ['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null];

    public function testReadyPilotsCarryScoreLevelCountersAndStandingInRequestOrder(): void
    {
        $reader = $this->readerAnswering([$this->okResponse('active_pilot'), $this->okResponse('inactive_pilot')]);

        $result = $reader->read($this->user(), [self::ACTIVE_PILOT_ID, self::INACTIVE_PILOT_ID]);

        $this->assertSame([
            'retryAfterSeconds' => null,
            'pilots' => [
                ['characterId' => self::ACTIVE_PILOT_ID, 'state' => 'ready', 'score' => 92, 'level' => 'high', 'shipsDestroyed' => 412, 'shipsLost' => 37, 'standing' => self::RED_STANDING],
                ['characterId' => self::INACTIVE_PILOT_ID, 'state' => 'ready', 'score' => 12, 'level' => 'low', 'shipsDestroyed' => 3, 'shipsLost' => 19, 'standing' => self::NEUTRAL_STANDING],
            ],
        ], $result);
    }

    public function testPilotAbsentFromZkillboardIsUnknownWithoutScoreLevelNorCounters(): void
    {
        $reader = $this->readerAnswering([$this->okResponse('unknown_pilot')]);

        $result = $reader->read($this->user(), [self::UNKNOWN_PILOT_ID]);

        $this->assertSame([
            'retryAfterSeconds' => null,
            'pilots' => [
                ['characterId' => self::UNKNOWN_PILOT_ID, 'state' => 'unknown', 'score' => null, 'level' => null, 'shipsDestroyed' => null, 'shipsLost' => null, 'standing' => self::NEUTRAL_STANDING],
            ],
        ], $result);
    }

    public function testDuplicatesAreMergedAndTheOrderOfTheRequestIsKept(): void
    {
        $requests = 0;
        $reader = $this->readerAnswering([$this->okResponse('inactive_pilot'), $this->okResponse('active_pilot')], $requests);

        $result = $reader->read($this->user(), [self::INACTIVE_PILOT_ID, self::ACTIVE_PILOT_ID, self::INACTIVE_PILOT_ID]);

        $this->assertSame([self::INACTIVE_PILOT_ID, self::ACTIVE_PILOT_ID], array_column($result['pilots'], 'characterId'));
        $this->assertSame(2, $requests);
    }

    public function testOnlyFiveZkillboardReadsPerCallThenPendingAndTheCachedOnesAreFree(): void
    {
        $requests = 0;
        $crowd = range(self::FIRST_CROWD_PILOT_ID, self::FIRST_CROWD_PILOT_ID + self::CROWD_SIZE - 1);
        $reader = $this->readerAnswering(array_fill(0, self::CROWD_SIZE, $this->okResponse('active_pilot')), $requests);

        $firstCall = $reader->read($this->user(), $crowd);

        $this->assertSame(self::MAX_FETCHES_PER_REQUEST, $requests);
        $this->assertSame(['ready', 'ready', 'ready', 'ready', 'ready', 'pending', 'pending'], array_column($firstCall['pilots'], 'state'));
        $this->assertSame($crowd, array_column($firstCall['pilots'], 'characterId'));
        $this->assertNull($firstCall['retryAfterSeconds']);
        $this->assertSame(['characterId' => $crowd[5], 'state' => 'pending', 'score' => null, 'level' => null, 'shipsDestroyed' => null, 'shipsLost' => null, 'standing' => self::NEUTRAL_STANDING], $firstCall['pilots'][5]);

        $secondCall = $reader->read($this->user(), $crowd);

        $this->assertSame(self::CROWD_SIZE, $requests);
        $this->assertSame(array_fill(0, self::CROWD_SIZE, 'ready'), array_column($secondCall['pilots'], 'state'));
    }

    public function testZkillboardLimitMakesTheRemainingPilotsUnavailableWithTheRetryAfter(): void
    {
        $requests = 0;
        $crowd = [self::FIRST_CROWD_PILOT_ID, self::FIRST_CROWD_PILOT_ID + 1, self::FIRST_CROWD_PILOT_ID + 2];
        $reader = $this->readerAnswering([
            $this->okResponse('active_pilot'),
            new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']]),
        ], $requests);

        $result = $reader->read($this->user(), $crowd);

        $this->assertSame(2, $requests);
        $this->assertSame(45, $result['retryAfterSeconds']);
        $this->assertSame(['ready', 'unavailable', 'unavailable'], array_column($result['pilots'], 'state'));
        $this->assertSame(['characterId' => $crowd[2], 'state' => 'unavailable', 'score' => null, 'level' => null, 'shipsDestroyed' => null, 'shipsLost' => null, 'standing' => self::NEUTRAL_STANDING], $result['pilots'][2]);
    }

    public function testMalformedAnswerMakesOnlyThatPilotUnavailableAndTheOthersContinue(): void
    {
        $malformed = json_decode((string) file_get_contents(__DIR__.'/../../../Fixtures/Zkillboard/active_pilot.json'), true, flags: JSON_THROW_ON_ERROR);
        $malformed['shipsDestroyed'] = '412';
        $crowd = [self::FIRST_CROWD_PILOT_ID, self::FIRST_CROWD_PILOT_ID + 1, self::FIRST_CROWD_PILOT_ID + 2];
        $reader = $this->readerAnswering([
            $this->okResponse('active_pilot'),
            new MockResponse(json_encode($malformed, JSON_THROW_ON_ERROR), ['http_code' => 200]),
            $this->okResponse('inactive_pilot'),
        ]);

        $result = $reader->read($this->user(), $crowd);

        $this->assertNull($result['retryAfterSeconds']);
        $this->assertSame(['ready', 'unavailable', 'ready'], array_column($result['pilots'], 'state'));
        $this->assertSame([92, null, 12], array_column($result['pilots'], 'score'));
    }

    public function testPilotWithoutAffiliationIsUnknownAndNeverSentToZkillboard(): void
    {
        $requests = 0;
        $reader = $this->readerAnswering([$this->okResponse('active_pilot')], $requests, unresolvedPilotIds: [self::UNKNOWN_PILOT_ID]);

        $result = $reader->read($this->user(), [self::UNKNOWN_PILOT_ID, self::ACTIVE_PILOT_ID]);

        $this->assertSame(1, $requests);
        $this->assertSame(['unknown', 'ready'], array_column($result['pilots'], 'state'));
        $this->assertSame([null, 92], array_column($result['pilots'], 'score'));
    }

    private function okResponse(string $fixture): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../../../Fixtures/Zkillboard/'.$fixture.'.json'), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }

    /**
     * @param list<MockResponse> $zkillboardAnswers
     * @param list<int> $unresolvedPilotIds
     */
    private function readerAnswering(array $zkillboardAnswers, int &$requests = 0, array $unresolvedPilotIds = []): IntelPilotDangerReader
    {
        $httpClient = new MockHttpClient(static function () use (&$zkillboardAnswers, &$requests): MockResponse {
            ++$requests;

            return array_shift($zkillboardAnswers) ?? throw new \LogicException('No zKillboard answer prepared');
        });
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('post')->willReturnCallback(
            static function (string $endpoint, array $body) use ($unresolvedPilotIds): array {
                if (self::AFFILIATION_ENDPOINT !== $endpoint) {
                    throw new \LogicException('Unexpected ESI endpoint '.$endpoint);
                }

                return array_values(array_map(
                    static fn (int $characterId): array => ['character_id' => $characterId, 'corporation_id' => 98_171_900 + $characterId % 100],
                    array_filter($body, static fn (int $characterId): bool => !\in_array($characterId, $unresolvedPilotIds, true)),
                ));
            },
        );
        $esiClient->method('getPaginated')->willReturnCallback(
            static fn (string $endpoint): array => match ($endpoint) {
                self::CORPORATION_CONTACTS => [['contact_id' => self::ACTIVE_PILOT_ID, 'contact_type' => 'character', 'standing' => -5.0]],
                self::ALLIANCE_CONTACTS => [],
                default => throw new \LogicException('Unexpected ESI endpoint '.$endpoint),
            },
        );

        return new IntelPilotDangerReader(
            new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock('2026-12-24 12:00:00'), 'https://zkillboard.test'),
            new IntelPilotResolver($esiClient, new ArrayAdapter()),
            new IntelPilotStandingReader($esiClient, new ArrayAdapter()),
        );
    }

    private function user(): User
    {
        $character = (new Character())
            ->setEveCharacterId(2_112_171_100)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_171_001)
            ->setCorporationName('Verhoeven Deep Core')
            ->setAllianceId(99_171_001);
        $character->setEveToken((new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setScopes(['esi-corporations.read_contacts.v1', 'esi-alliances.read_contacts.v1']));
        $user = new User();
        $user->addCharacter($character);
        $user->setMainCharacter($character);

        return $user;
    }
}
