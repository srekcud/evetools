<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\StructureTimer;

use App\Entity\Character;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapConstellation;
use App\Entity\Sde\MapRegion;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\StructureTimer;
use App\Entity\User;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[Group('issue-2212')]
final class StructureTimerApiTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private const string ENDPOINT = '/api/structure-timers';
    private const string NOW = '2027-01-02T12:00:00+00:00';
    private const int CORPORATION_A = 98_212_001;
    private const int CORPORATION_B = 98_212_002;
    private const int CORPORATION_C = 98_212_003;
    private const int NPC_CORPORATION = 1_000_035;
    private const int NOL_M9_ID = 30_004_712;
    private const int ATHANOR_TYPE_ID = 35_835;
    private const int STRUCTURE_ID = 1_035_212_000_101;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private User $aria;
    private User $brann;
    private User $cyra;
    private int $nextEveCharacterId = 2_112_212_000;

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
        $this->cyra = $this->persistPilot('Cyra Venn', self::NPC_CORPORATION);
        $this->em->flush();
    }

    public function testTheBoardRequiresAuthentication(): void
    {
        $this->client->request('GET', self::ENDPOINT, server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTheBoardListsTheTimersOfEveryCorporationOfMyCharactersByExitTimeAndNothingElse(): void
    {
        $this->persistTimer(self::CORPORATION_A, '2027-01-04T10:00:00+00:00');
        $this->persistTimer(self::CORPORATION_C, '2027-01-03T10:00:00+00:00');
        $this->persistTimer(self::CORPORATION_B, '2027-01-03T09:00:00+00:00');
        $this->em->flush();

        $timers = $this->request($this->aria, 'GET');

        self::assertResponseIsSuccessful();
        self::assertSame(
            [[self::CORPORATION_C, '2027-01-03T10:00:00+00:00'], [self::CORPORATION_A, '2027-01-04T10:00:00+00:00']],
            array_map(static fn (array $timer): array => [$timer['corporationId'], $timer['exitAt']], $timers),
        );
    }

    public function testATimerFromANotificationExposesEveryFieldOfTheContractWithItsNames(): void
    {
        $this->em->persist(new StructureTimer(
            corporationId: self::CORPORATION_A,
            kind: StructureTimerKind::Hull,
            source: StructureTimerSource::Notification,
            exitAt: new \DateTimeImmutable('2027-01-03T10:00:00+00:00'),
            createdAt: new \DateTimeImmutable(self::NOW),
            structureId: self::STRUCTURE_ID,
            structureTypeId: self::ATHANOR_TYPE_ID,
            solarSystemId: self::NOL_M9_ID,
            notificationId: 1_729_212_001,
        ));
        $this->em->flush();

        $timers = $this->request($this->aria, 'GET');

        self::assertCount(1, $timers);
        $timer = $timers[0];
        self::assertNotEmpty($timer['id']);
        unset($timer['id']);
        self::assertSame(
            [
                'corporationId' => self::CORPORATION_A,
                'structureId' => self::STRUCTURE_ID,
                'structureTypeId' => self::ATHANOR_TYPE_ID,
                'structureTypeName' => 'Athanor',
                'solarSystemId' => self::NOL_M9_ID,
                'solarSystemName' => 'NOL-M9',
                'kind' => 'hull',
                'source' => 'notification',
                'exitAt' => '2027-01-03T10:00:00+00:00',
                'createdAt' => self::NOW,
            ],
            $timer,
        );
    }

    public function testAMemberAddsATimerByHandAndItIsTrimmedStoredAndListed(): void
    {
        $created = $this->request($this->aria, 'POST', [
            'corporationId' => self::CORPORATION_A,
            'kind' => 'armor',
            'solarSystemId' => self::NOL_M9_ID,
            'structureName' => '  Rock Hollow  ',
            'exitAt' => '2027-01-03T18:30:00+00:00',
            'note' => '  bring logistics  ',
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame(
            ['manual', 'armor', 'Rock Hollow', 'NOL-M9', '2027-01-03T18:30:00+00:00', 'bring logistics'],
            [$created['source'], $created['kind'], $created['structureName'], $created['solarSystemName'], $created['exitAt'], $created['note']],
        );
        $stored = $this->em->getRepository(StructureTimer::class)->findAll();
        self::assertCount(1, $stored);
        self::assertSame($this->aria->getId()?->toRfc4122(), $stored[0]->getCreatedBy()?->getId()?->toRfc4122());
    }

    public function testAnotherMemberOfTheCorporationSeesTheTimerAddedByHand(): void
    {
        $this->persistTimer(self::CORPORATION_C, '2027-01-03T10:00:00+00:00');
        $this->persistCharacter($this->brann, 'Brann Holt Alt', self::CORPORATION_C);
        $this->em->flush();

        self::assertCount(1, $this->request($this->brann, 'GET'));
    }

    public function testATimerCannotBeAddedForACorporationOfWhichTheUserIsNotAMember(): void
    {
        $this->request($this->aria, 'POST', $this->validInput(['corporationId' => self::CORPORATION_B]));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->em->getRepository(StructureTimer::class)->findAll());
    }

    public function testATimerCannotBeAddedForAnNpcCorporation(): void
    {
        $this->request($this->cyra, 'POST', $this->validInput(['corporationId' => self::NPC_CORPORATION]));

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'unknown kind' => [['kind' => 'shield'], 422];
        yield 'exit time in the past' => [['exitAt' => '2027-01-02T11:59:59+00:00'], 422];
        yield 'exit time now' => [['exitAt' => self::NOW], 422];
        yield 'exit time beyond thirty days' => [['exitAt' => '2027-02-01T12:00:01+00:00'], 422];
        yield 'unreadable exit time' => [['exitAt' => 'tomorrow evening'], 422];
        yield 'unknown solar system' => [['solarSystemId' => 30_009_999], 422];
        yield 'structure name too long' => [['structureName' => str_repeat('a', 121)], 422];
        yield 'note too long' => [['note' => str_repeat('a', 256)], 422];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidInputs')]
    public function testAnInvalidTimerIsRejectedAndNothingIsStored(array $override, int $expectedStatus): void
    {
        $this->request($this->aria, 'POST', $this->validInput($override));

        self::assertResponseStatusCodeSame($expectedStatus);
        self::assertSame([], $this->em->getRepository(StructureTimer::class)->findAll());
    }

    public function testTheExitTimeExactlyThirtyDaysAheadIsAccepted(): void
    {
        $this->request($this->aria, 'POST', $this->validInput(['exitAt' => '2027-02-01T12:00:00+00:00']));

        self::assertResponseStatusCodeSame(201);
    }

    public function testAMemberRemovesATimerOfTheirCorporation(): void
    {
        $timer = $this->persistTimer(self::CORPORATION_C, '2027-01-03T10:00:00+00:00');
        $this->em->flush();

        $this->request($this->aria, 'DELETE', id: $timer->getId()?->toRfc4122());

        self::assertResponseStatusCodeSame(204);
        $this->em->clear();
        self::assertSame([], $this->em->getRepository(StructureTimer::class)->findAll());
    }

    public function testATimerOfAnotherCorporationCannotBeRemovedAndItsExistenceIsNotRevealed(): void
    {
        $timer = $this->persistTimer(self::CORPORATION_B, '2027-01-03T10:00:00+00:00');
        $this->em->flush();

        $this->request($this->aria, 'DELETE', id: $timer->getId()?->toRfc4122());

        self::assertResponseStatusCodeSame(404);
        $this->em->clear();
        self::assertCount(1, $this->em->getRepository(StructureTimer::class)->findAll());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownIdentifiers(): iterable
    {
        yield 'unknown uuid' => ['6b0c8a52-1f63-4d4f-9a55-0d2c5f7b1e11'];
        yield 'malformed id' => ['not-a-uuid'];
    }

    #[DataProvider('unknownIdentifiers')]
    public function testRemovingAnUnknownOrMalformedIdIsNotFound(string $id): void
    {
        $this->request($this->aria, 'DELETE', id: $id);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function validInput(array $override = []): array
    {
        return array_merge([
            'corporationId' => self::CORPORATION_A,
            'kind' => 'armor',
            'solarSystemId' => self::NOL_M9_ID,
            'structureName' => 'Rock Hollow',
            'exitAt' => '2027-01-03T18:30:00+00:00',
        ], $override);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return list<array<string, mixed>>|array<string, mixed>
     */
    private function request(User $user, string $method, ?array $body = null, ?string $id = null): array
    {
        $this->client->loginUser($user, 'api');
        $this->client->request(
            $method,
            self::ENDPOINT . ($id === null ? '' : '/' . $id),
            server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
            content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR),
        );

        $content = (string) $this->client->getResponse()->getContent();

        return $content === '' ? [] : (array) json_decode($content, true);
    }

    private function persistTimer(int $corporationId, string $exitAt): StructureTimer
    {
        $timer = new StructureTimer(
            corporationId: $corporationId,
            kind: StructureTimerKind::Armor,
            source: StructureTimerSource::Manual,
            exitAt: new \DateTimeImmutable($exitAt),
            createdAt: new \DateTimeImmutable(self::NOW),
            solarSystemId: self::NOL_M9_ID,
        );
        $this->em->persist($timer);

        return $timer;
    }

    private function seedSde(): void
    {
        $region = (new MapRegion())->setRegionId(10_000_212)->setRegionName('Placid Reach');
        $constellation = (new MapConstellation())->setConstellationId(20_000_212)->setConstellationName('Quiet Marches')->setRegion($region);
        $this->em->persist($region);
        $this->em->persist($constellation);
        $this->em->persist((new MapSolarSystem())->setSolarSystemId(self::NOL_M9_ID)->setSolarSystemName('NOL-M9')->setConstellation($constellation)->setRegionId(10_000_212));
        $category = (new InvCategory())->setCategoryId(65)->setCategoryName('Structure');
        $group = (new InvGroup())->setGroupId(1_406)->setGroupName('Refinery')->setCategory($category);
        $this->em->persist($category);
        $this->em->persist($group);
        $this->em->persist((new InvType())->setTypeId(self::ATHANOR_TYPE_ID)->setTypeName('Athanor')->setGroup($group)->setPublished(true));
    }

    private function persistPilot(string $name, int $corporationId): User
    {
        $user = new User();
        $this->em->persist($user);
        $user->setMainCharacter($this->persistCharacter($user, $name, $corporationId));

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
}
