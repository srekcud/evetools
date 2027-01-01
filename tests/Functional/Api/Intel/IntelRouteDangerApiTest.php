<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Service\ESI\EsiClient;
use App\Service\Intel\Zkillboard\ZkillboardClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('issue-2203')]
final class IntelRouteDangerApiTest extends WebTestCase
{
    private const string ENDPOINT = '/api/intel/route-danger';
    private const int MAXIMUM_SYSTEMS = 20;
    private const int SYSTEM_ID = 30_203_501;
    private const int GATE_ID = 50_203_501;
    private const int HIC_TYPE_ID = 990_203_001;
    private const int HIC_GROUP_ID = 990_203_001;
    private const int SHIP_CATEGORY_ID = 990_203_001;
    private const int UNKNOWN_SYSTEM_ID = 30_203_999;
    private const int REGION_ID = 10_203_001;
    private const int CONSTELLATION_ID = 20_203_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private EsiClient&Stub $esiClient;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->esiClient = $this->createStub(EsiClient::class);
        self::getContainer()->set(EsiClient::class, $this->esiClient);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        $this->client->request('GET', self::ENDPOINT.'?ids='.self::SYSTEM_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdLists(): iterable
    {
        yield 'ids parameter absent' => [''];
        yield 'ids empty' => ['?ids='];
        yield 'twenty-one ids' => ['?ids='.implode(',', range(30_203_600, 30_203_600 + self::MAXIMUM_SYSTEMS))];
        yield 'zero id' => ['?ids=30203501,0'];
        yield 'id not a number' => ['?ids=30203501,abc'];
    }

    #[DataProvider('invalidIdLists')]
    public function testAnInvalidIdListIsRefusedWith422(string $queryString): void
    {
        $this->client->loginUser($this->persistUser(), 'api');

        $this->client->request('GET', self::ENDPOINT.$queryString, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAnUnknownSolarSystemIsRefusedWith422BeforeAnyRead(): void
    {
        $this->client->loginUser($this->persistUser(), 'api');
        $this->persistSolarSystem();
        $this->stubZkillboard([]);

        $this->client->request('GET', self::ENDPOINT.'?ids='.self::SYSTEM_ID.','.self::UNKNOWN_SYSTEM_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAKillAtAStargateWithAHeavyInterdictionCruiserIsReportedWithItsHints(): void
    {
        $this->client->loginUser($this->persistUser(), 'api');
        $this->persistSolarSystem();
        $this->persistHeavyInterdictionCruiser();
        $this->esiClient->method('getWithCache')->willReturn(['stargates' => [self::GATE_ID]]);
        $this->stubZkillboard([new MockResponse(json_encode([[
            'killmail_time' => '2027-01-01T11:30:00Z',
            'attackers' => [['ship_type_id' => self::HIC_TYPE_ID]],
            'zkb' => ['locationID' => self::GATE_ID],
        ]], JSON_THROW_ON_ERROR), ['http_code' => 200])]);

        $this->client->request('GET', self::ENDPOINT.'?ids='.self::SYSTEM_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertSame([
            'id' => 'route-danger',
            'retryAfterSeconds' => null,
            'systems' => [[
                'solarSystemId' => self::SYSTEM_ID,
                'state' => 'ready',
                'hints' => ['interdictor', 'gate_kill'],
                'killCount' => 1,
                'lastKillAt' => '2027-01-01T11:30:00+00:00',
                'readAt' => '2027-01-01T12:00:00+00:00',
            ]],
        ], $this->decodedResponse());
    }

    public function testZkillboardPauseGivesUnknownNotSafeWithTheRetryAfter(): void
    {
        $this->client->loginUser($this->persistUser(), 'api');
        $this->persistSolarSystem();
        $this->stubZkillboard([new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 30']])]);

        $this->client->request('GET', self::ENDPOINT.'?ids='.self::SYSTEM_ID, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertSame(30, $payload['retryAfterSeconds']);
        self::assertSame('unknown', $payload['systems'][0]['state']);
        self::assertNull($payload['systems'][0]['hints']);
    }

    /**
     * @param list<MockResponse> $answers
     */
    private function stubZkillboard(array $answers): void
    {
        $httpClient = new MockHttpClient(static function () use (&$answers): MockResponse {
            return array_shift($answers) ?? new MockResponse('', ['http_code' => 429, 'response_headers' => ['Retry-After: 30']]);
        });
        self::getContainer()->set(ZkillboardClient::class, new ZkillboardClient($httpClient, new ArrayAdapter(), new MockClock('2027-01-01 12:00:00'), 'https://zkillboard.test'));
    }

    private function persistSolarSystem(): void
    {
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        $this->em->persist((new MapSolarSystem())
            ->setSolarSystemId(self::SYSTEM_ID)
            ->setSolarSystemName('Arden')
            ->setConstellation($constellation)
            ->setRegionId(self::REGION_ID));
        $this->em->flush();
    }

    private function persistHeavyInterdictionCruiser(): void
    {
        $category = (new InvCategory())->setCategoryId(self::SHIP_CATEGORY_ID)->setCategoryName('Fixture Ship 2203');
        $group = (new InvGroup())->setGroupId(self::HIC_GROUP_ID)->setGroupName('Heavy Interdiction Cruiser')->setCategory($category);
        $type = (new InvType())->setTypeId(self::HIC_TYPE_ID)->setTypeName('Fixture HIC 2203')->setGroup($group);
        $this->em->persist($category);
        $this->em->persist($group);
        $this->em->persist($type);
        $this->em->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedResponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function persistUser(): User
    {
        $user = new User();
        $character = (new Character())
            ->setEveCharacterId(2_112_203_100)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_203_001)
            ->setCorporationName('Verhoeven Deep Core');
        $character->setEveToken((new EveToken())
            ->setAccessToken('access-token')
            ->setRefreshTokenEncrypted('refresh-token')
            ->setAccessTokenExpiresAt(new \DateTimeImmutable('+1 hour'))
            ->setScopes([]));
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($user);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }
}
