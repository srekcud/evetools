<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\FleetDoctrine;
use App\Entity\FleetDoctrineFit;
use App\Entity\IndustryStockpileTarget;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Doctrine\CharacterLossReader;
use App\Tests\Functional\Api\MiningOperation\SeedsBoostShipSde;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2221')]
final class FleetDoctrineLossesApiTest extends WebTestCase
{
    use SeedsBoostShipSde;

    private const string LOSSES_URI = '/api/industry/doctrine-losses';
    private const string RESTOCK_URI = '/api/industry/doctrine-losses/restock';

    private const int RIFTER = 587;
    private const int CRUCIFIER = 2161;

    private const int ARIA_EVE_ID = 2_221_000_011;
    private const int BRANN_EVE_ID = 2_221_000_012;
    private const int CLEO_EVE_ID = 2_221_000_013;
    private const int DORA_EVE_ID = 2_221_000_014;
    private const int BOB_EVE_ID = 2_221_000_021;
    private const int FOREIGN_PILOT_EVE_ID = 2_221_999_001;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $alice;
    private User $bob;
    private ?User $actingUser = null;

    /** @var list<string> */
    private array $requestedEndpoints = [];

    /** @var list<int> */
    private array $failingEveCharacterIds = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $ships = $this->sdeCategory($this->em, 6, 'Ship');
        $frigates = $this->sdeGroup($this->em, 25, 'Frigate', $ships);
        $this->sdeType($this->em, self::RIFTER, 'Rifter', $frigates);
        $this->sdeType($this->em, self::CRUCIFIER, 'Crucifier', $frigates);

        $this->alice = $this->persistUser([
            ['Aria Solberg', self::ARIA_EVE_ID, [CharacterLossReader::KILLMAILS_SCOPE]],
            ['Brann Holt', self::BRANN_EVE_ID, [CharacterLossReader::KILLMAILS_SCOPE]],
            ['Cleo Vance', self::CLEO_EVE_ID, ['esi-skills.read_skills.v1']],
        ]);
        $this->bob = $this->persistUser([['Bob Lenoir', self::BOB_EVE_ID, [CharacterLossReader::KILLMAILS_SCOPE]]]);
        $this->persistDoctrine($this->alice, 'Rifter wing');
        $this->em->flush();

        $this->stubEsi([
            self::ARIA_EVE_ID => [
                [3001, self::ARIA_EVE_ID, self::RIFTER, '-1 day'],
                [3002, self::ARIA_EVE_ID, self::RIFTER, '-2 days'],
                [3003, self::FOREIGN_PILOT_EVE_ID, self::CRUCIFIER, '-1 day'],
                [3004, self::ARIA_EVE_ID, self::RIFTER, '-20 days'],
            ],
            self::BRANN_EVE_ID => [
                [3005, self::BRANN_EVE_ID, self::CRUCIFIER, '-3 days'],
            ],
            self::BOB_EVE_ID => [
                [3006, self::BOB_EVE_ID, self::RIFTER, '-1 day'],
            ],
        ]);
    }

    public function testTwoLossesOfADoctrineHullInThePeriodAreProposedAsTwoAndALossOutsideEveryDoctrineIsOnlyListed(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI);

        self::assertResponseIsSuccessful();
        $json = $this->responseJson();
        self::assertSame(7, $json['days']);
        self::assertSame(
            [
                ['hullTypeId' => self::RIFTER, 'hullName' => 'Rifter', 'losses' => 2, 'doctrineNames' => ['Rifter wing'], 'inDoctrine' => true],
                ['hullTypeId' => self::CRUCIFIER, 'hullName' => 'Crucifier', 'losses' => 1, 'doctrineNames' => [], 'inDoctrine' => false],
            ],
            $json['hulls'],
        );
    }

    public function testEachCharacterSaysWhetherItWasReadAndACharacterThatCouldNotBeReadHasNoCountInsteadOfZero(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI);

        self::assertSame(
            [
                ['characterId' => self::ARIA_EVE_ID, 'characterName' => 'Aria Solberg', 'status' => 'read', 'lossCount' => 2],
                ['characterId' => self::BRANN_EVE_ID, 'characterName' => 'Brann Holt', 'status' => 'read', 'lossCount' => 1],
                ['characterId' => self::CLEO_EVE_ID, 'characterName' => 'Cleo Vance', 'status' => 'missing_scope', 'lossCount' => null],
            ],
            $this->responseJson()['characters'],
        );
        self::assertNotContains('/characters/'.self::CLEO_EVE_ID.'/killmails/recent/', $this->requestedEndpoints);
    }

    public function testALongerPeriodCountsTheOlderLossToo(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI.'?days=30');

        self::assertSame(30, $this->responseJson()['days']);
        self::assertSame(3, $this->responseJson()['hulls'][0]['losses']);
    }

    #[DataProvider('invalidDays')]
    public function testAnInvalidPeriodIsRefused(string $days): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI.'?days='.$days);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDays(): iterable
    {
        yield 'zero' => ['0'];
        yield 'above the maximum' => ['31'];
        yield 'not a number' => ['week'];
    }

    public function testACharacterWhoseKillmailsCannotBeReadIsReportedUnavailableWhileTheOthersStayCounted(): void
    {
        $this->failingEveCharacterIds = [self::ARIA_EVE_ID];
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI);

        $characters = $this->responseJson()['characters'];
        self::assertSame(['unavailable', null], [$characters[0]['status'], $characters[0]['lossCount']]);
        self::assertSame(['read', 1], [$characters[1]['status'], $characters[1]['lossCount']]);
        self::assertSame(1, $this->responseJson()['hulls'][0]['losses']);
    }

    public function testTheLossesOfAnotherUserAreNeverReadNorCounted(): void
    {
        $this->actAs($this->alice);

        $this->request('GET', self::LOSSES_URI);

        self::assertNotContains('/characters/'.self::BOB_EVE_ID.'/killmails/recent/', $this->requestedEndpoints);
        $this->actAs($this->bob);
        $this->request('GET', self::LOSSES_URI);
        self::assertSame([['hullTypeId' => self::RIFTER, 'hullName' => 'Rifter', 'losses' => 1, 'doctrineNames' => [], 'inDoctrine' => false]], $this->responseJson()['hulls']);
    }

    public function testRestockRaisesTheTargetOfTheLostDoctrineHullByItsLossesAndNeverAddsAHullOutsideADoctrine(): void
    {
        $this->em->persist((new IndustryStockpileTarget())->setUser($this->alice)->setTypeId(self::RIFTER)->setTypeName('Rifter')->setTargetQuantity(3)->setStage('final_product'));
        $this->em->flush();
        $this->actAs($this->alice);

        $this->request('POST', self::RESTOCK_URI, ['days' => 7]);

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['days' => 7, 'targets' => [['typeId' => self::RIFTER, 'typeName' => 'Rifter', 'addedQuantity' => 2, 'targetQuantity' => 5]]],
            $this->responseJson(),
        );
        self::assertSame([self::RIFTER => 5], $this->targetQuantitiesOf($this->alice));
    }

    public function testRestockCreatesTheTargetOfAHullThatHadNone(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::RESTOCK_URI, ['days' => 7]);

        self::assertResponseIsSuccessful();
        self::assertSame([self::RIFTER => 2], $this->targetQuantitiesOf($this->alice));
    }

    public function testRestockWithoutAnyDoctrineHullLossIsRefusedAndStoresNothing(): void
    {
        $this->actAs($this->bob);

        $this->request('POST', self::RESTOCK_URI, ['days' => 7]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->targetQuantitiesOf($this->bob));
    }

    public function testRestockRefusesAPeriodOutsideTheBounds(): void
    {
        $this->actAs($this->alice);

        $this->request('POST', self::RESTOCK_URI, ['days' => 90]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->targetQuantitiesOf($this->alice));
    }

    public function testAnonymousVisitorsAreRefused(): void
    {
        $this->request('GET', self::LOSSES_URI);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @param array<int, list<array{int, int, int, string}>> $killmailsByCharacter
     */
    private function stubEsi(array $killmailsByCharacter): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('getWithCache')->willReturnCallback(function (string $endpoint) use ($killmailsByCharacter): array {
            foreach ($this->failingEveCharacterIds as $eveCharacterId) {
                if (str_contains($endpoint, '/characters/'.$eveCharacterId.'/')) {
                    throw EsiApiException::fromResponse(503, 'ESI is down', $endpoint);
                }
            }

            return $this->esiAnswer($endpoint, $killmailsByCharacter);
        });
        self::getContainer()->set(EsiClient::class, $esiClient);
    }

    /**
     * @param array<int, list<array{int, int, int, string}>> $killmailsByCharacter
     *
     * @return array<mixed>
     */
    private function esiAnswer(string $endpoint, array $killmailsByCharacter): array
    {
        $this->requestedEndpoints[] = $endpoint;
        if (1 === preg_match('#^/characters/(\d+)/killmails/recent/$#', $endpoint, $matches)) {
            return array_map(
                static fn (array $killmail): array => ['killmail_id' => $killmail[0], 'killmail_hash' => 'hash'.$killmail[0]],
                $killmailsByCharacter[(int) $matches[1]] ?? [],
            );
        }
        self::assertSame(1, preg_match('#^/killmails/(\d+)/hash\d+/$#', $endpoint, $matches), $endpoint);
        foreach ($killmailsByCharacter as $killmails) {
            foreach ($killmails as [$killmailId, $victimEveId, $shipTypeId, $when]) {
                if ($killmailId === (int) $matches[1]) {
                    return [
                        'killmail_time' => (new \DateTimeImmutable($when))->format('Y-m-d\TH:i:s\Z'),
                        'victim' => ['character_id' => $victimEveId, 'ship_type_id' => $shipTypeId],
                        'attackers' => [],
                    ];
                }
            }
        }
        self::fail('Unknown killmail '.$endpoint);
    }

    /**
     * @param list<array{string, int, list<string>}> $characters
     */
    private function persistUser(array $characters): User
    {
        $user = new User();
        foreach ($characters as [$name, $eveCharacterId, $scopes]) {
            $character = (new Character())
                ->setEveCharacterId($eveCharacterId)
                ->setName($name)
                ->setCorporationId(98_221_001)
                ->setCorporationName('Corporation 98221001');
            $token = (new EveToken())
                ->setAccessToken('access-'.$name)
                ->setRefreshTokenEncrypted('refresh-'.$name)
                ->setAccessTokenExpiresAt(new \DateTimeImmutable('+20 minutes'))
                ->setScopes($scopes);
            $character->setEveToken($token);
            $user->addCharacter($character);
            $this->em->persist($character);
            $this->em->persist($token);
        }
        $user->setMainCharacter($user->getCharacters()->first());
        $this->em->persist($user);

        return $user;
    }

    private function persistDoctrine(User $owner, string $name): void
    {
        $doctrine = (new FleetDoctrine())->setOwner($owner)->setName($name);
        $doctrine->addFit(
            (new FleetDoctrineFit())
                ->setName('Fit A')
                ->setEft('[Rifter, Fit A]')
                ->setHullTypeId(self::RIFTER)
                ->setHullName('Rifter')
                ->setEntries([])
                ->setUnresolvedNames([]),
        );
        $this->em->persist($doctrine);
    }

    /**
     * @return array<int, int>
     */
    private function targetQuantitiesOf(User $user): array
    {
        $this->em->clear();
        $quantities = [];
        foreach ($this->em->getRepository(IndustryStockpileTarget::class)->findBy(['user' => $user->getId()]) as $target) {
            $quantities[$target->getTypeId()] = $target->getTargetQuantity();
        }
        ksort($quantities);

        return $quantities;
    }

    private function actAs(User $user): void
    {
        $this->actingUser = $user;
        $this->client->getKernel()->boot();
        $this->client->loginUser($this->em->find(User::class, $user->getId()), 'api');
    }

    private function request(string $method, string $uri, array|object|null $body = null): void
    {
        if (null !== $this->actingUser) {
            $this->client->getKernel()->boot();
            $this->client->loginUser($this->em->find(User::class, $this->actingUser->getId()), 'api');
        }
        $this->client->request(
            $method,
            $uri,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: null === $body ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }
}
