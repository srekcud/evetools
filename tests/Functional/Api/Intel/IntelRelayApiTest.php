<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\Character;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Service\Mercure\MercurePublisherService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[Group('issue-1670')]
final class IntelRelayApiTest extends WebTestCase
{
    private const string ENDPOINT = '/api/intel/relay/reports';
    private const int MINUTE_MS = 60_000;
    private const int LIFETIME_SECONDS = 1800;

    private const int REGION_ID = 10_167_001;
    private const int CONSTELLATION_ID = 20_167_001;
    private const int K7_MDS = 31_670_001;
    private const int MJ_5F9 = 31_670_002;
    private const int UNKNOWN_SYSTEM = 31_670_999;
    private const int OUT_OF_INT4 = 3_000_000_000;

    private KernelBrowser $client;
    private ?User $loggedInUser = null;
    private EntityManagerInterface $em;
    private int $corporationId;
    private int $otherCorporationId;
    private int $nextEveCharacterId = 2_116_700_001;
    private bool $hubIsDown = false;

    /** @var list<Update> */
    private array $publishedUpdates = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->corporationId = 98_000_000 + random_int(1, 400_000);
        $this->otherCorporationId = $this->corporationId + 500_000;

        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            if ($this->hubIsDown) {
                throw new \RuntimeException('Hub down');
            }
            $this->publishedUpdates[] = $update;

            return 'urn:uuid:published';
        });
        self::getContainer()->set(MercurePublisherService::class, new MercurePublisherService($hub, new NullLogger()));
        $this->seedSolarSystems();
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        $this->request('POST', ['reports' => [$this->hostileReport()]]);
        self::assertResponseStatusCodeSame(401);

        $this->request('GET');
        self::assertResponseStatusCodeSame(401);
        self::assertSame([], $this->publishedUpdates);
    }

    public function testAMemberRelaysAReportWhoseSystemNameIsReadFromTheSdeAndTheCorporationTopicReceivesIt(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $report = $this->hostileReport();

        $this->request('POST', ['reports' => [$report]]);

        self::assertResponseStatusCodeSame(200);
        $expected = [
            'solarSystemId' => self::K7_MDS,
            'solarSystemName' => 'K7-MDS',
            'status' => 'hostile',
            'hostileCount' => 2,
            'pilots' => ['Dras Okoye', 'Ilsa Verhoeven'],
            'ships' => ['Loki'],
            'pilotShips' => [],
            'channel' => 'aldarin.intel',
            'at' => $report['at'],
        ];
        self::assertSame(['reports' => [$expected]], $this->responseJson());
        self::assertCount(1, $this->publishedUpdates);
        $update = $this->publishedUpdates[0];
        self::assertSame(['/corp/'.$this->corporationId.'/intel'], $update->getTopics());
        self::assertTrue($update->isPrivate());
        $payload = json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($payload['intelRelay']);
        self::assertSame([$expected], $payload['reports']);
    }

    public function testThePairingOfShipsWithPilotsIsRelayedAndAReportWithoutItIsRelayedWithAnEmptyPairing(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $pairing = [['pilot' => 'Dras Okoye', 'ships' => ['Loki']], ['pilot' => 'Ilsa Verhoeven', 'ships' => ['Sabre', 'Rifter']]];
        $paired = $this->hostileReport(['ships' => ['Loki', 'Sabre', 'Rifter'], 'pilotShips' => $pairing]);
        $withoutPairing = $this->hostileReport();

        $this->request('POST', ['reports' => [$paired, $withoutPairing]]);

        self::assertResponseStatusCodeSame(200);
        $relayed = $this->responseJson()['reports'];
        self::assertSame($pairing, $relayed[0]['pilotShips']);
        self::assertSame([], $relayed[1]['pilotShips']);
        $this->request('GET');
        self::assertSame($pairing, $this->responseJson()['reports'][0]['pilotShips']);
    }

    public function testARejectedBatchAnswers422PublishesNothingAndLeavesTheBufferEmpty(): void
    {
        $member = $this->persistPilotInCorporation($this->corporationId);
        $this->loginAs($member);
        $validReport = $this->hostileReport();
        $tooManyReports = array_fill(0, 21, $validReport);
        $rejectedBodies = [
            'unknown solar system' => ['reports' => [$this->hostileReport(['solarSystemId' => self::UNKNOWN_SYSTEM])]],
            'solar system outside int4' => ['reports' => [$this->hostileReport(['solarSystemId' => self::OUT_OF_INT4])]],
            'one invalid report among valid ones' => ['reports' => [$validReport, $this->hostileReport(['solarSystemId' => self::UNKNOWN_SYSTEM])]],
            'twenty-one reports' => ['reports' => $tooManyReports],
            'no report' => ['reports' => []],
            'status maybe' => ['reports' => [$this->hostileReport(['status' => 'maybe'])]],
            'report thirty-one minutes old' => ['reports' => [$this->hostileReport(['at' => $this->nowMs() - 31 * self::MINUTE_MS])]],
            'report six minutes in the future' => ['reports' => [$this->hostileReport(['at' => $this->nowMs() + 6 * self::MINUTE_MS])]],
            'timestamp outside int8' => ['reports' => [$this->hostileReport(['at' => PHP_INT_MAX])]],
            'hostile count 1000' => ['reports' => [$this->hostileReport(['hostileCount' => 1000])]],
            'negative hostile count' => ['reports' => [$this->hostileReport(['hostileCount' => -1])]],
            'twenty-one pilots' => ['reports' => [$this->hostileReport(['pilots' => $this->names(21)])]],
            'twenty-one ships' => ['reports' => [$this->hostileReport(['ships' => $this->names(21)])]],
            'empty pilot name' => ['reports' => [$this->hostileReport(['pilots' => ['']])]],
            'pilot name of 101 characters' => ['reports' => [$this->hostileReport(['pilots' => [str_repeat('p', 101)]])]],
            'empty ship name' => ['reports' => [$this->hostileReport(['ships' => ['']])]],
            'ship name of 101 characters' => ['reports' => [$this->hostileReport(['ships' => [str_repeat('s', 101)]])]],
            'pilot ships that is not a list' => ['reports' => [$this->hostileReport(['pilotShips' => 'Loki'])]],
            'twenty-one pilot ships' => ['reports' => [$this->hostileReport(['pilotShips' => array_map(static fn (string $name): array => ['pilot' => $name, 'ships' => ['Loki']], $this->names(21))])]],
            'pilot ships without pilot' => ['reports' => [$this->hostileReport(['pilotShips' => [['ships' => ['Loki']]]])]],
            'pilot ships with a blank pilot' => ['reports' => [$this->hostileReport(['pilotShips' => [['pilot' => ' ', 'ships' => ['Loki']]]])]],
            'pilot ships without ships' => ['reports' => [$this->hostileReport(['pilotShips' => [['pilot' => 'Dras Okoye']]])]],
            'pilot ships with an empty ship list' => ['reports' => [$this->hostileReport(['pilotShips' => [['pilot' => 'Dras Okoye', 'ships' => []]]])]],
            'pilot ships with a ship name of 101 characters' => ['reports' => [$this->hostileReport(['pilotShips' => [['pilot' => 'Dras Okoye', 'ships' => [str_repeat('s', 101)]]]])]],
            'pilot ships with an unknown key' => ['reports' => [$this->hostileReport(['pilotShips' => [['pilot' => 'Dras Okoye', 'ships' => ['Loki'], 'extra' => 1]]])]],
            'empty channel' => ['reports' => [$this->hostileReport(['channel' => ''])]],
            'channel of 101 characters' => ['reports' => [$this->hostileReport(['channel' => str_repeat('c', 101)])]],
            'body without reports' => [],
        ];
        foreach (['solarSystemId', 'status', 'pilots', 'ships', 'channel', 'at'] as $requiredField) {
            $withoutField = $validReport;
            unset($withoutField[$requiredField]);
            $rejectedBodies['report without '.$requiredField] = ['reports' => [$withoutField]];
        }

        foreach ($rejectedBodies as $label => $body) {
            $this->request('POST', $body);

            self::assertResponseStatusCodeSame(422, $label);
        }

        self::assertSame([], $this->publishedUpdates);
        $this->request('GET');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseJson()['reports']);
    }

    public function testTheBoundsOfTheBatchAreAccepted(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $boundaryReport = $this->hostileReport([
            'hostileCount' => 999,
            'pilots' => array_map(static fn (int $index): string => str_pad((string) $index, 100, 'p'), range(1, 20)),
            'ships' => $this->names(20),
            'channel' => str_repeat('c', 100),
        ]);
        $reports = array_fill(0, 20, $boundaryReport);

        $this->request('POST', ['reports' => $reports]);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(20, $this->responseJson()['reports']);
        self::assertCount(1, $this->publishedUpdates);
    }

    public function testAMemberWithoutCorporationGets409OnBothRoutesAndNothingIsPublished(): void
    {
        $this->loginAs($this->persistUserWithoutCorporation());

        $this->request('POST', ['reports' => [$this->hostileReport()]]);
        self::assertResponseStatusCodeSame(409);
        self::assertNotSame('', (string) $this->client->getResponse()->getContent());

        $this->request('GET');
        self::assertResponseStatusCodeSame(409);
        self::assertSame([], $this->publishedUpdates);
    }

    public function testTheBufferOfACorporationIsReadByItsMembersAndNeverByAnotherCorporation(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $report = $this->hostileReport();
        $this->request('POST', ['reports' => [$report]]);
        self::assertResponseStatusCodeSame(200);

        $this->request('GET');
        self::assertResponseStatusCodeSame(200);
        $ownBuffer = $this->responseJson();
        self::assertSame(self::LIFETIME_SECONDS, $ownBuffer['lifetimeSeconds']);
        self::assertSame([[self::K7_MDS, 'K7-MDS', $report['at']]], array_map(
            static fn (array $stored): array => [$stored['solarSystemId'], $stored['solarSystemName'], $stored['at']],
            $ownBuffer['reports'],
        ));

        $this->loginAs($this->persistPilotInCorporation($this->otherCorporationId));
        $this->request('GET');
        self::assertResponseStatusCodeSame(200);
        self::assertSame(['reports' => [], 'lifetimeSeconds' => self::LIFETIME_SECONDS], $this->responseJson());
    }

    public function testTheBufferListsTheMostRecentReportFirst(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $older = $this->hostileReport(['at' => $this->nowMs() - 10 * self::MINUTE_MS]);
        $newer = $this->hostileReport(['solarSystemId' => self::MJ_5F9, 'status' => 'clear', 'hostileCount' => null, 'pilots' => [], 'ships' => [], 'at' => $this->nowMs() - 2 * self::MINUTE_MS]);
        $this->request('POST', ['reports' => [$older]]);
        $this->request('POST', ['reports' => [$newer]]);

        $this->request('GET');

        self::assertResponseStatusCodeSame(200);
        $reports = $this->responseJson()['reports'];
        self::assertSame([self::MJ_5F9, self::K7_MDS], array_column($reports, 'solarSystemId'));
        self::assertArrayHasKey('hostileCount', $reports[0]);
        self::assertNull($reports[0]['hostileCount']);
    }

    public function testAReportIsStillBufferedWhenTheMercureHubIsDown(): void
    {
        $this->loginAs($this->persistPilotInCorporation($this->corporationId));
        $this->hubIsDown = true;

        $this->request('POST', ['reports' => [$this->hostileReport()]]);

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->publishedUpdates);
        $this->request('GET');
        self::assertResponseStatusCodeSame(200);
        self::assertSame([self::K7_MDS], array_column($this->responseJson()['reports'], 'solarSystemId'));
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function hostileReport(array $overrides = []): array
    {
        return array_merge([
            'solarSystemId' => self::K7_MDS,
            'status' => 'hostile',
            'hostileCount' => 2,
            'pilots' => ['Dras Okoye', 'Ilsa Verhoeven'],
            'ships' => ['Loki'],
            'channel' => 'aldarin.intel',
            'at' => $this->nowMs() - self::MINUTE_MS,
        ], $overrides);
    }

    /**
     * @return list<string>
     */
    private function names(int $count): array
    {
        return array_map(static fn (int $index): string => 'Name '.$index, range(1, $count));
    }

    private function nowMs(): int
    {
        return (int) (microtime(true) * 1000);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, ?array $body = null): void
    {
        if ($this->loggedInUser !== null) {
            $this->client->getKernel()->boot();
            $this->client->loginUser($this->loggedInUser, 'api');
        }
        $this->client->request(
            $method,
            self::ENDPOINT,
            server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function responseJson(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function loginAs(User $user): void
    {
        $this->loggedInUser = $user;
    }

    private function persistPilotInCorporation(int $corporationId): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId($corporationId)
            ->setCorporationName('Verhoeven Deep Core');
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);
        $this->em->flush();

        return $user;
    }

    private function persistUserWithoutCorporation(): User
    {
        $user = new User();
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function seedSolarSystems(): void
    {
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        foreach ([self::K7_MDS => 'K7-MDS', self::MJ_5F9 => 'MJ-5F9'] as $solarSystemId => $name) {
            $this->em->persist((new MapSolarSystem())
                ->setSolarSystemId($solarSystemId)
                ->setSolarSystemName($name)
                ->setConstellation($constellation)
                ->setRegionId(self::REGION_ID));
        }
        $this->em->flush();
    }
}
