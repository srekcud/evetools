<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Intel;

use App\Entity\AnsiblexJumpGate;
use App\Entity\Character;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\Sde\MapSolarSystemJump;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1685')]
final class IntelModuleApiTest extends WebTestCase
{
    private const string BRIDGES_ENDPOINT = '/api/intel/bridges';
    private const string MAP_ENDPOINT = '/api/intel/map';

    private const int REGION_ID = 10_168_501;
    private const int CONSTELLATION_ID = 20_168_501;
    private const int ARDEN = 31_685_001;
    private const int BRAVOS = 31_685_002;
    private const int CALDRIS = 31_685_003;
    private const int DORVAN = 31_685_004;

    private const int USER_ALLIANCE_ID = 99_168_541;
    private const int OTHER_ALLIANCE_ID = 99_168_542;
    private const int FRESH_BRIDGE_ID = 1_016_850_000_001;
    private const int NOT_SEEN_FOR_EIGHT_DAYS_BRIDGE_ID = 1_016_850_000_002;
    private const int DEACTIVATED_BRIDGE_ID = 1_016_850_000_003;
    private const int OTHER_ALLIANCE_BRIDGE_ID = 1_016_850_000_004;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $nextEveCharacterId = 2_112_168_541;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousRequestsAreRefused(): void
    {
        foreach ([self::BRIDGES_ENDPOINT, self::MAP_ENDPOINT.'?originSolarSystemId='.self::ARDEN.'&range=3'] as $endpoint) {
            $this->client->request('GET', $endpoint, server: ['HTTP_ACCEPT' => 'application/json']);

            self::assertResponseStatusCodeSame(401);
        }
    }

    public function testBridgesAreTheOnesOfTheAllianceOfTheMainCharacterWithStaleOnesMarked(): void
    {
        $user = $this->persistPilotInAlliance(self::USER_ALLIANCE_ID);
        $this->seedSolarSystems();
        $now = new \DateTimeImmutable();
        $this->persistBridge(self::FRESH_BRIDGE_ID, self::ARDEN, self::DORVAN, self::USER_ALLIANCE_ID, true, $now->modify('-1 hour'));
        $this->persistBridge(self::NOT_SEEN_FOR_EIGHT_DAYS_BRIDGE_ID, self::BRAVOS, self::DORVAN, self::USER_ALLIANCE_ID, true, $now->modify('-8 days'));
        $this->persistBridge(self::DEACTIVATED_BRIDGE_ID, self::ARDEN, self::CALDRIS, self::USER_ALLIANCE_ID, false, $now->modify('-1 hour'));
        $this->persistBridge(self::OTHER_ALLIANCE_BRIDGE_ID, self::CALDRIS, self::DORVAN, self::OTHER_ALLIANCE_ID, true, $now->modify('-1 hour'));
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::BRIDGES_ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertArrayHasKey('allianceId', $payload);
        self::assertSame(self::USER_ALLIANCE_ID, $payload['allianceId']);
        $staleByStructureId = [];
        foreach ($payload['bridges'] as $bridge) {
            $staleByStructureId[$bridge['structureId']] = $bridge['stale'];
        }
        ksort($staleByStructureId);
        self::assertSame([
            self::FRESH_BRIDGE_ID => false,
            self::NOT_SEEN_FOR_EIGHT_DAYS_BRIDGE_ID => true,
            self::DEACTIVATED_BRIDGE_ID => true,
        ], $staleByStructureId);
        $freshBridge = $payload['bridges'][array_search(self::FRESH_BRIDGE_ID, array_column($payload['bridges'], 'structureId'), true)];
        self::assertSame(self::ARDEN, $freshBridge['source']['solarSystemId']);
        self::assertSame('Arden', $freshBridge['source']['solarSystemName']);
        self::assertSame('Placid Reach', $freshBridge['source']['regionName']);
        self::assertSame(self::DORVAN, $freshBridge['destination']['solarSystemId']);
        self::assertArrayHasKey('jumpsFromOrigin', $freshBridge);
        self::assertNull($freshBridge['jumpsFromOrigin']);
    }

    public function testUserWithoutAllianceGetsAnExplicitNullAllianceAndNoBridges(): void
    {
        $user = $this->persistPilotInAlliance(null);
        $this->seedSolarSystems();
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::BRIDGES_ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        self::assertArrayHasKey('allianceId', $payload);
        self::assertNull($payload['allianceId']);
        self::assertSame([], $payload['bridges']);
    }

    public function testMapRefusesARangeOutsideTheAllowedValues(): void
    {
        $user = $this->persistPilotInAlliance(self::USER_ALLIANCE_ID);
        $this->seedSolarSystems();
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::MAP_ENDPOINT.'?originSolarSystemId='.self::ARDEN.'&range=4', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testMapRejectsAnOriginBeyondTheIntegerRangeWith422(): void
    {
        $user = $this->persistPilotInAlliance(self::USER_ALLIANCE_ID);
        $this->seedSolarSystems();
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::MAP_ENDPOINT.'?originSolarSystemId=99999999999&range=3', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testMapReturnsTheSchematicTwoDimensionalPositionOfEachSystemAndNullWhenTheSdeHasNone(): void
    {
        $user = $this->persistPilotInAlliance(null);
        $this->seedSolarSystems();
        $this->em->flush();
        $arden = $this->em->find(MapSolarSystem::class, self::ARDEN);
        self::assertNotNull($arden);
        $arden->setX(10.0)->setZ(20.0)->setX2d(1.5e16)->setY2d(-2.5e16);
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::MAP_ENDPOINT.'?originSolarSystemId='.self::ARDEN.'&range=3', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $positionsBySolarSystemId = [];
        foreach ($this->decodedResponse()['systems'] as $system) {
            $positionsBySolarSystemId[$system['solarSystemId']] = [$system['x'], $system['z'], $system['x2d'], $system['y2d']];
        }
        self::assertSame([10.0, 20.0, 1.5e16, -2.5e16], $positionsBySolarSystemId[self::ARDEN]);
        self::assertSame([null, null, null, null], $positionsBySolarSystemId[self::BRAVOS]);
    }

    public function testUserWithoutAllianceSeesNoBridgeLinkOnTheMap(): void
    {
        $user = $this->persistPilotInAlliance(null);
        $this->seedSolarSystems();
        $this->persistBridge(self::FRESH_BRIDGE_ID, self::ARDEN, self::DORVAN, self::OTHER_ALLIANCE_ID, true, new \DateTimeImmutable('-1 hour'));
        $this->em->flush();
        $this->client->loginUser($user, 'api');

        $this->client->request('GET', self::MAP_ENDPOINT.'?originSolarSystemId='.self::ARDEN.'&range=8', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        $payload = $this->decodedResponse();
        $jumpsBySolarSystemId = [];
        foreach ($payload['systems'] as $system) {
            $jumpsBySolarSystemId[$system['solarSystemId']] = $system['jumps'];
        }
        ksort($jumpsBySolarSystemId);
        self::assertSame([self::ARDEN => 0, self::BRAVOS => 1, self::CALDRIS => 2, self::DORVAN => 3], $jumpsBySolarSystemId);
        self::assertSame([
            [self::ARDEN, self::BRAVOS, false],
            [self::BRAVOS, self::CALDRIS, false],
            [self::CALDRIS, self::DORVAN, false],
        ], array_map(
            static fn (array $link): array => [$link['fromSolarSystemId'], $link['toSolarSystemId'], $link['viaAnsiblex']],
            $payload['links'],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodedResponse(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function persistPilotInAlliance(?int $allianceId): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Ilsa Verhoeven')
            ->setCorporationId(98_168_541)
            ->setCorporationName('Verhoeven Deep Core')
            ->setAllianceId($allianceId);
        $user->addCharacter($character);
        $user->setMainCharacter($character);
        $this->em->persist($character);

        return $user;
    }

    private function seedSolarSystems(): void
    {
        $region = (new MapRegion())->setRegionId(self::REGION_ID)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(self::CONSTELLATION_ID)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        foreach ([self::ARDEN => 'Arden', self::BRAVOS => 'Bravos', self::CALDRIS => 'Caldris', self::DORVAN => 'Dorvan'] as $solarSystemId => $name) {
            $this->em->persist((new MapSolarSystem())
                ->setSolarSystemId($solarSystemId)
                ->setSolarSystemName($name)
                ->setConstellation($constellation)
                ->setRegionId(self::REGION_ID));
        }
        foreach ([[self::ARDEN, self::BRAVOS], [self::BRAVOS, self::CALDRIS], [self::CALDRIS, self::DORVAN]] as [$from, $to]) {
            $this->em->persist((new MapSolarSystemJump())
                ->setFromSolarSystemId($from)
                ->setToSolarSystemId($to)
                ->setFromRegionId(self::REGION_ID)
                ->setFromConstellationId(self::CONSTELLATION_ID)
                ->setToRegionId(self::REGION_ID)
                ->setToConstellationId(self::CONSTELLATION_ID));
        }
    }

    private function persistBridge(int $structureId, int $sourceSolarSystemId, int $destinationSolarSystemId, int $allianceId, bool $isActive, \DateTimeImmutable $lastSeenAt): void
    {
        $names = [self::ARDEN => 'Arden', self::BRAVOS => 'Bravos', self::CALDRIS => 'Caldris', self::DORVAN => 'Dorvan'];
        $this->em->persist((new AnsiblexJumpGate())
            ->setStructureId($structureId)
            ->setName($names[$sourceSolarSystemId].' » '.$names[$destinationSolarSystemId])
            ->setSourceSolarSystemId($sourceSolarSystemId)
            ->setSourceSolarSystemName($names[$sourceSolarSystemId])
            ->setDestinationSolarSystemId($destinationSolarSystemId)
            ->setDestinationSolarSystemName($names[$destinationSolarSystemId])
            ->setOwnerAllianceId($allianceId)
            ->setIsActive($isActive)
            ->setLastSeenAt($lastSeenAt));
    }
}
