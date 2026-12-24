<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('issue-1671')]
final class IntelPilotApiTest extends WebTestCase
{
    private const string DANGER_ENDPOINT = '/api/intel/pilots/danger';
    private const string CARD_ENDPOINT = '/api/intel/pilots/card';
    private const int MAXIMUM_PILOTS = 20;

    private const int ACTIVE_PILOT_ID = 2_112_171_001;
    private const int INACTIVE_PILOT_ID = 2_112_171_003;
    private const int MAIN_CORPORATION_ID = 98_171_001;
    private const int MAIN_ALLIANCE_ID = 99_171_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private EsiClient&Stub $esiClient;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->esiClient = $this->createStub(EsiClient::class);
        self::getContainer()->set(EsiClient::class, $this->esiClient);
        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturn('valid-access-token');
        self::getContainer()->set(TokenManager::class, $tokenManager);
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        foreach ([self::DANGER_ENDPOINT.'?ids='.self::ACTIVE_PILOT_ID, self::CARD_ENDPOINT.'?characterId='.self::ACTIVE_PILOT_ID] as $endpoint) {
            $this->client->request('GET', $endpoint, server: ['HTTP_ACCEPT' => 'application/json']);

            self::assertResponseStatusCodeSame(401);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdLists(): iterable
    {
        yield 'ids parameter absent' => [''];
        yield 'ids empty' => ['?ids='];
        yield 'twenty-one ids' => ['?ids='.implode(',', range(2_112_171_300, 2_112_171_300 + self::MAXIMUM_PILOTS))];
        yield 'zero id' => ['?ids=2112171001,0'];
        yield 'negative id' => ['?ids=-2112171001'];
        yield 'id beyond int4' => ['?ids=2147483648'];
        yield 'id not a number' => ['?ids=2112171001,abc'];
    }

    #[DataProvider('invalidIdLists')]
    public function testDangerRefusesAnInvalidIdListWith422(string $queryString): void
    {
        $this->client->loginUser($this->persistUserWithContactScopes(), 'api');

        $this->client->request('GET', self::DANGER_ENDPOINT.$queryString, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testDangerAcceptsTwentyIds(): void
    {
        $this->client->loginUser($this->persistUserWithContactScopes(), 'api');
        $this->stubEsi();
        $this->stubZkillboard([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 30']])]);

        $this->client->request('GET', self::DANGER_ENDPOINT.'?ids='.implode(',', range(2_112_171_300, 2_112_171_300 + self::MAXIMUM_PILOTS - 1)), server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertCount(self::MAXIMUM_PILOTS, $this->decodedResponse()['pilots']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCardQueries(): iterable
    {
        yield 'characterId absent' => [''];
        yield 'characterId zero' => ['?characterId=0'];
        yield 'characterId beyond int4' => ['?characterId=2147483648'];
        yield 'characterId not a number' => ['?characterId=abc'];
    }

    #[DataProvider('invalidCardQueries')]
    public function testCardRefusesAMissingOrInvalidCharacterIdWith422(string $queryString): void
    {
        $this->client->loginUser($this->persistUserWithContactScopes(), 'api');

        $this->client->request('GET', self::CARD_ENDPOINT.$queryString, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testDangerReturnsScoreLevelCountersAndStandingInTheRequestOrder(): void
    {
        $this->client->loginUser($this->persistUserWithContactScopes(), 'api');
        $this->stubEsi();
        $this->stubZkillboard([$this->fixtureResponse('inactive_pilot'), $this->fixtureResponse('active_pilot')]);

        $this->client->request('GET', self::DANGER_ENDPOINT.'?ids='.self::INACTIVE_PILOT_ID.','.self::ACTIVE_PILOT_ID.','.self::INACTIVE_PILOT_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertSame('pilot-danger', $payload['id']);
        self::assertArrayHasKey('retryAfterSeconds', $payload);
        self::assertNull($payload['retryAfterSeconds']);
        self::assertSame([
            ['characterId' => self::INACTIVE_PILOT_ID, 'state' => 'ready', 'score' => 12, 'level' => 'low', 'shipsDestroyed' => 3, 'shipsLost' => 19, 'standing' => ['state' => 'neutral', 'value' => null, 'source' => null, 'reason' => null]],
            ['characterId' => self::ACTIVE_PILOT_ID, 'state' => 'ready', 'score' => 92, 'level' => 'high', 'shipsDestroyed' => 412, 'shipsLost' => 37, 'standing' => ['state' => 'red', 'value' => -5.0, 'source' => 'character', 'reason' => null]],
        ], $payload['pilots']);
    }

    public function testDangerReportsAZkillboardLimitAsUnavailableWithAnExplicitRetryAfter(): void
    {
        $this->client->loginUser($this->persistUserWithContactScopes(), 'api');
        $this->stubEsi();
        $this->stubZkillboard([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 45']])]);

        $this->client->request('GET', self::DANGER_ENDPOINT.'?ids='.self::ACTIVE_PILOT_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertSame(45, $payload['retryAfterSeconds']);
        $pilot = $payload['pilots'][0];
        self::assertSame('unavailable', $pilot['state']);
        foreach (['score', 'level', 'shipsDestroyed', 'shipsLost'] as $nullField) {
            self::assertArrayHasKey($nullField, $pilot);
            self::assertNull($pilot[$nullField]);
        }
    }

    private function stubEsi(): void
    {
        $this->esiClient->method('post')->willReturnCallback(
            static fn (string $endpoint, array $body): array => array_map(
                static fn (int $characterId): array => ['character_id' => $characterId, 'corporation_id' => 98_171_900 + $characterId % 100],
                $body,
            ),
        );
        $this->esiClient->method('getPaginated')->willReturnCallback(
            static fn (string $endpoint): array => '/corporations/'.self::MAIN_CORPORATION_ID.'/contacts/' === $endpoint
                ? [['contact_id' => self::ACTIVE_PILOT_ID, 'contact_type' => 'character', 'standing' => -5.0]]
                : [],
        );
    }

    /**
     * @param list<MockResponse> $answers
     */
    private function stubZkillboard(array $answers): void
    {
        $httpClient = new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 30']]);
        });
        self::getContainer()->set(ZkillboardClient::class, new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock('2026-12-24 12:00:00'), 'https://zkillboard.test'));
    }

    private function fixtureResponse(string $fixture): MockResponse
    {
        return new MockResponse((string) file_get_contents(__DIR__.'/../../../Fixtures/Zkillboard/'.$fixture.'.json'), ['http_code' => 200, 'response_headers' => ['Content-Type: application/json']]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedResponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function persistUserWithContactScopes(): User
    {
        $user = new User();
        $character = (new Character())
            ->setEveCharacterId(2_112_171_100)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(self::MAIN_CORPORATION_ID)
            ->setCorporationName('Verhoeven Deep Core')
            ->setAllianceId(self::MAIN_ALLIANCE_ID);
        $character->setEveToken((new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setScopes(['esi-corporations.read_contacts.v1', 'esi-alliances.read_contacts.v1']));
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
