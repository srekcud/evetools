<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Mining;

use App\Entity\Character;
use App\Entity\CorporationMiningSyncState;
use App\Entity\CorporationStructure;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Enum\CorporationMiningSyncFailure;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[Group('issue-2210')]
final class CorporationStructuresApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string ENDPOINT = '/api/mining/corporation-structures';
    private const string NOW = '2027-01-01T12:00:00+00:00';
    private const int CORPORATION_A = 98_210_001;
    private const int CORPORATION_B = 98_210_002;
    private const int CORPORATION_C = 98_210_003;
    private const int CORPORATION_D = 98_210_004;
    private const int ROCK_HOLLOW_ID = 1_035_210_000_101;
    private const int DEEP_CORE_ID = 1_035_210_000_102;
    private const int OFFLINE_ATHANOR_ID = 1_035_210_000_103;
    private const int DRY_ATHANOR_ID = 1_035_210_000_104;
    private const int UNKNOWN_FUEL_ID = 1_035_210_000_105;
    private const int FOREIGN_ID = 1_035_210_000_201;
    private const int STALE_ID = 1_035_210_000_401;
    private const int ATHANOR_TYPE_ID = 35_835;
    private const int TATARA_TYPE_ID = 35_836;
    private const int NOL_M9_ID = 30_004_712;
    private const int IHAKANA_ID = 30_003_135;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $aria;
    private User $brann;
    private User $cyra;
    private int $nextEveCharacterId = 2_112_210_000;

    protected function setUp(): void
    {
        self::mockTime(new \DateTimeImmutable(self::NOW));
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->set('logger', new NullLogger());
        $this->em = self::getContainer()->get(EntityManagerInterface::class);

        $this->seedSde();
        $this->aria = $this->persistPilot('Aria Solberg', self::CORPORATION_A);
        $this->persistCharacter($this->aria, 'Aria Solberg Alt', self::CORPORATION_C);
        $this->brann = $this->persistPilot('Brann Holt', self::CORPORATION_B);
        $this->cyra = $this->persistPilot('Cyra Venn', self::CORPORATION_D);
        $this->seedStructures();
        $this->em->flush();
    }

    public function testTheStructuresRequireAuthentication(): void
    {
        $this->client->request('GET', self::ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTheStructuresAreSortedByFuelDaysAscendingWithUnknownFuelLast(): void
    {
        $corporation = $this->corporationOf($this->aria, self::CORPORATION_A);

        self::assertSame(
            [self::DRY_ATHANOR_ID, self::ROCK_HOLLOW_ID, self::OFFLINE_ATHANOR_ID, self::DEEP_CORE_ID, self::UNKNOWN_FUEL_ID],
            array_column($corporation['structures'], 'structureId'),
        );
    }

    public function testAStructureLowOnFuelExposesEveryFieldOfTheContract(): void
    {
        $corporation = $this->corporationOf($this->aria, self::CORPORATION_A);
        $rockHollow = $this->structureOf($corporation, self::ROCK_HOLLOW_ID);

        $exposedKeys = array_keys($rockHollow);
        sort($exposedKeys);
        self::assertSame(
            ['fuelDays', 'fuelExpiresAt', 'health', 'name', 'offlineServiceNames', 'solarSystemId', 'solarSystemName', 'stage', 'state', 'structureId', 'typeId', 'typeName'],
            $exposedKeys,
        );
        self::assertEquals(2.0, $rockHollow['fuelDays']);
        unset($rockHollow['fuelDays']);
        self::assertSame(
            [
                'structureId' => self::ROCK_HOLLOW_ID,
                'name' => 'NOL-M9 - Rock Hollow',
                'typeId' => self::ATHANOR_TYPE_ID,
                'typeName' => 'Athanor',
                'solarSystemId' => self::NOL_M9_ID,
                'solarSystemName' => 'NOL-M9',
                'state' => 'shield_vulnerable',
                'health' => 'low-fuel',
                'fuelExpiresAt' => '2027-01-03T12:00:00+00:00',
                'offlineServiceNames' => [],
                'stage' => 'three_days',
            ],
            $rockHollow,
        );
    }

    public function testEachStructureReportsItsHealthFuelDaysAndStage(): void
    {
        $corporation = $this->corporationOf($this->aria, self::CORPORATION_A);

        $summary = [];
        foreach ($corporation['structures'] as $structure) {
            self::assertArrayHasKey('fuelDays', $structure);
            self::assertArrayHasKey('stage', $structure);
            $summary[$structure['structureId']] = [$structure['health'], $structure['fuelDays'] === null ? null : (float) $structure['fuelDays'], $structure['stage']];
        }

        self::assertSame(
            [
                self::DRY_ATHANOR_ID => ['low-fuel', 0.0, 'empty'],
                self::ROCK_HOLLOW_ID => ['low-fuel', 2.0, 'three_days'],
                self::OFFLINE_ATHANOR_ID => ['offline-service', 6.0, 'week'],
                self::DEEP_CORE_ID => ['ok', 8.0, null],
                self::UNKNOWN_FUEL_ID => ['unknown', null, null],
            ],
            $summary,
        );
        self::assertSame(['Reprocessing', 'Market'], $this->structureOf($corporation, self::OFFLINE_ATHANOR_ID)['offlineServiceNames']);
    }

    public function testAStructureWithoutFuelExpiryTypeAndSystemExposesNullsAndNeverOk(): void
    {
        $unknown = $this->structureOf($this->corporationOf($this->aria, self::CORPORATION_A), self::UNKNOWN_FUEL_ID);

        foreach (['typeId', 'typeName', 'solarSystemId', 'solarSystemName', 'fuelDays', 'fuelExpiresAt', 'stage'] as $nullKey) {
            self::assertArrayHasKey($nullKey, $unknown);
            self::assertNull($unknown[$nullKey], $nullKey);
        }
        self::assertSame(['unknown', 'Unreadable Fortizar'], [$unknown['health'], $unknown['name']]);
    }

    public function testACorporationNeverSyncedIsListedWithAnEmptyListAndNoLastSuccess(): void
    {
        $corporation = $this->corporationOf($this->aria, self::CORPORATION_C);

        self::assertArrayHasKey('lastSuccessAt', $corporation);
        self::assertNull($corporation['lastSuccessAt']);
        self::assertSame(['never_synced', []], [$corporation['access'], $corporation['structures']]);
    }

    public function testASyncedCorporationExposesItsAccessAndLastSuccess(): void
    {
        $corporation = $this->corporationOf($this->aria, self::CORPORATION_A);

        self::assertSame(['ok', '2027-01-01T11:45:00+00:00'], [$corporation['access'], $corporation['lastSuccessAt']]);
    }

    public function testOnlyTheCorporationsOfTheCharactersOfTheUserAreListedWhateverTheQuery(): void
    {
        $this->loginAndRequest($this->aria, self::ENDPOINT . '?corporationId=' . self::CORPORATION_B);

        $corporations = $this->responseJson()['corporations'];
        $corporationIds = array_column($corporations, 'corporationId');
        sort($corporationIds);
        self::assertSame([self::CORPORATION_A, self::CORPORATION_C], $corporationIds);
        self::assertNotContains(self::FOREIGN_ID, array_column(array_merge(...array_column($corporations, 'structures')), 'structureId'));
    }

    public function testAnotherCorporationSeesItsOwnStructuresOnly(): void
    {
        $corporation = $this->corporationOf($this->brann, self::CORPORATION_B);

        self::assertSame([self::FOREIGN_ID], array_column($corporation['structures'], 'structureId'));
        self::assertSame([self::CORPORATION_B], array_column($this->responseJson()['corporations'], 'corporationId'));
    }

    public function testAFailedSyncKeepsTheAccessStateAndStillListsTheLastReadStructures(): void
    {
        $corporation = $this->corporationOf($this->cyra, self::CORPORATION_D);

        self::assertSame('reconnect', $corporation['access']);
        self::assertSame([self::STALE_ID], array_column($corporation['structures'], 'structureId'));
    }

    private function seedSde(): void
    {
        $region = (new MapRegion())->setRegionId(10_000_210)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(20_000_210)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        foreach ([self::NOL_M9_ID => 'NOL-M9', self::IHAKANA_ID => 'Ihakana'] as $solarSystemId => $name) {
            $this->em->persist((new MapSolarSystem())->setSolarSystemId($solarSystemId)->setSolarSystemName($name)->setConstellation($constellation)->setRegionId(10_000_210));
        }
        $category = (new InvCategory())->setCategoryId(65)->setCategoryName('Structure');
        $group = (new InvGroup())->setGroupId(1_406)->setGroupName('Refinery')->setCategory($category);
        $this->em->persist($category);
        $this->em->persist($group);
        foreach ([self::ATHANOR_TYPE_ID => 'Athanor', self::TATARA_TYPE_ID => 'Tatara'] as $typeId => $typeName) {
            $this->em->persist((new InvType())->setTypeId($typeId)->setTypeName($typeName)->setGroup($group)->setPublished(true));
        }
    }

    private function seedStructures(): void
    {
        $this->em->persist((new CorporationMiningSyncState())->setCorporationId(self::CORPORATION_A)->setLastSuccessAt(new \DateTimeImmutable('2027-01-01T11:45:00+00:00'))->setLastAttemptAt(new \DateTimeImmutable('2027-01-01T11:45:00+00:00')));
        $this->em->persist((new CorporationMiningSyncState())->setCorporationId(self::CORPORATION_D)->setLastAttemptAt(new \DateTimeImmutable('2027-01-01T11:45:00+00:00'))->setLastFailure(CorporationMiningSyncFailure::ReconnectRequired));
        $this->persistStructure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, 'NOL-M9 - Rock Hollow', self::ATHANOR_TYPE_ID, self::NOL_M9_ID, '2027-01-03T12:00:00+00:00', []);
        $this->persistStructure(self::CORPORATION_A, self::DEEP_CORE_ID, 'Ihakana - Deep Core', self::TATARA_TYPE_ID, self::IHAKANA_ID, '2027-01-09T12:00:00+00:00', []);
        $this->persistStructure(self::CORPORATION_A, self::OFFLINE_ATHANOR_ID, 'Ihakana - Offline Athanor', self::ATHANOR_TYPE_ID, self::IHAKANA_ID, '2027-01-07T12:00:00+00:00', ['Reprocessing', 'Market']);
        $this->persistStructure(self::CORPORATION_A, self::DRY_ATHANOR_ID, 'NOL-M9 - Dry Athanor', self::ATHANOR_TYPE_ID, self::NOL_M9_ID, '2027-01-01T11:00:00+00:00', []);
        $this->persistStructure(self::CORPORATION_A, self::UNKNOWN_FUEL_ID, 'Unreadable Fortizar', null, null, null, []);
        $this->persistStructure(self::CORPORATION_B, self::FOREIGN_ID, 'Foreign Athanor', self::ATHANOR_TYPE_ID, self::NOL_M9_ID, '2027-01-02T12:00:00+00:00', []);
        $this->persistStructure(self::CORPORATION_D, self::STALE_ID, 'Last Read Tatara', self::TATARA_TYPE_ID, self::IHAKANA_ID, '2027-01-04T12:00:00+00:00', []);
    }

    private function persistStructure(int $corporationId, int $structureId, string $name, ?int $typeId, ?int $systemId, ?string $fuelExpiresAt, array $offlineServiceNames): void
    {
        $this->em->persist((new CorporationStructure())
            ->setCorporationId($corporationId)
            ->setStructureId($structureId)
            ->setName($name)
            ->setTypeId($typeId)
            ->setSystemId($systemId)
            ->setState('shield_vulnerable')
            ->setFuelExpiresAt($fuelExpiresAt === null ? null : new \DateTimeImmutable($fuelExpiresAt))
            ->setOfflineServiceNames($offlineServiceNames)
            ->setSyncedAt(new \DateTimeImmutable('2027-01-01T11:45:00+00:00')));
    }

    private function persistPilot(string $name, int $corporationId): User
    {
        $user = new User();
        $this->em->persist($user);
        $character = $this->persistCharacter($user, $name, $corporationId);
        $user->setMainCharacter($character);

        return $user;
    }

    private function persistCharacter(User $user, string $name, int $corporationId): Character
    {
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName($name)
            ->setCorporationId($corporationId)
            ->setCorporationName(sprintf('Corporation %d', $corporationId));
        $user->addCharacter($character);
        $this->em->persist($character);

        return $character;
    }

    private function loginAndRequest(User $user, string $uri): void
    {
        $this->client->loginUser($user, 'api');
        $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
        self::assertResponseIsSuccessful();
    }

    private function corporationOf(User $user, int $corporationId): array
    {
        $this->loginAndRequest($user, self::ENDPOINT);
        $matching = array_values(array_filter(
            $this->responseJson()['corporations'],
            static fn (array $corporation): bool => $corporation['corporationId'] === $corporationId,
        ));
        self::assertCount(1, $matching, sprintf('Corporation %d is listed once', $corporationId));

        return $matching[0];
    }

    private function structureOf(array $corporation, int $structureId): array
    {
        $matching = array_values(array_filter(
            $corporation['structures'],
            static fn (array $structure): bool => $structure['structureId'] === $structureId,
        ));
        self::assertCount(1, $matching, sprintf('Structure %d is listed once', $structureId));

        return $matching[0];
    }

    private function responseJson(): array
    {
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($decoded) ? $decoded : [];
    }
}
