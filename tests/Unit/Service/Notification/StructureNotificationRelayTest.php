<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use App\Constant\EveConstants;
use App\Dto\CharacterNotification;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\Notification;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\StructureNotificationReceipt;
use App\Entity\StructureTimer;
use App\Entity\User;
use App\Entity\UserNotificationPreference;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureNotificationReceiptRepository;
use App\Repository\StructureTimerRepository;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\ESI\CharacterNotificationsService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\DiscordWebhookSender;
use App\Service\Notification\NotificationDispatcher;
use App\Service\Notification\StructureNotificationRelay;
use App\Service\Notification\StructureNotificationRelayReport;
use App\Service\Notification\WebPushService;
use App\Service\StructureTimer\StructureTimerRecorder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(StructureNotificationRelay::class)]
#[Group('issue-2211')]
final class StructureNotificationRelayTest extends TestCase
{
    private const int CORPORATION_ID = 98_211_001;
    private const int OTHER_CORPORATION_ID = 98_211_002;
    private const int NPC_CORPORATION_ID = 1_000_035;
    private const int DODIXIE_ID = 30_002_659;
    private const string DODIXIE_NAME = 'Dodixie';
    private const int ASTRAHUS_TYPE_ID = 35_832;
    private const string ASTRAHUS_NAME = 'Astrahus';
    private const int FORTIZAR_TYPE_ID = 35_833;
    private const string FORTIZAR_NAME = 'Fortizar';
    private const int RAITARU_TYPE_ID = 35_825;
    private const string RAITARU_NAME = 'Raitaru';
    private const int UNKNOWN_SYSTEM_ID = 30_009_999;
    private const int UNKNOWN_STRUCTURE_TYPE_ID = 35_999;
    private const int STRUCTURE_ID = 1_035_000_000_101;
    private const int OTHER_STRUCTURE_ID = 1_035_000_000_202;
    private const string NOW = '2027-01-01 12:00:00';
    private const string RECENT = '2027-01-01T11:30:00Z';
    private const string RECENT_ATOM = '2027-01-01T11:30:00+00:00';
    private const int TWO_DAYS_TIME_LEFT = 1_728_000_000_000;
    private const int THIRTY_MINUTES_TIME_LEFT = 18_000_000_000;

    private MockClock $clock;
    private BufferingLogger $logger;
    private ?UserNotificationPreference $preference = null;
    private int $nextEveCharacterId = 2_112_211_201;

    /** @var array<int, list<CharacterNotification>|\Throwable> */
    private array $esiByEveCharacterId = [];

    /** @var list<int> */
    private array $readEveCharacterIds = [];

    /** @var list<object> */
    private array $persisted = [];

    private StructureNotificationRelay $relay;

    protected function setUp(): void
    {
        $this->clock = new MockClock(self::NOW, 'UTC');
        $this->logger = new BufferingLogger();

        $notificationsService = $this->createStub(CharacterNotificationsService::class);
        $notificationsService->method('getNotifications')->willReturnCallback(
            function (Character $character): array {
                $this->readEveCharacterIds[] = $character->getEveCharacterId();
                $result = $this->esiByEveCharacterId[$character->getEveCharacterId()] ?? [];
                if ($result instanceof \Throwable) {
                    throw $result;
                }

                return $result;
            },
        );

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $receiptRepository = $this->createStub(StructureNotificationReceiptRepository::class);
        $receiptRepository->method('hasReceipt')->willReturnCallback(
            fn (User $user, int $notificationId): bool => array_filter(
                $this->persisted,
                static fn (object $entity): bool => $entity instanceof StructureNotificationReceipt
                    && $entity->getUser() === $user
                    && $entity->getNotificationId() === $notificationId,
            ) !== [],
        );

        $preferenceRepository = $this->createStub(UserNotificationPreferenceRepository::class);
        $preferenceRepository->method('findByUserAndCategory')->willReturnCallback(fn (): ?UserNotificationPreference => $this->preference);

        $dispatcher = new NotificationDispatcher(
            $entityManager,
            $preferenceRepository,
            new MercurePublisherService($this->createStub(HubInterface::class), new NullLogger()),
            $this->createStub(WebPushService::class),
            $this->createStub(DiscordWebhookSender::class),
            new NullLogger(),
        );

        $structureTypes = [
            self::ASTRAHUS_TYPE_ID => self::ASTRAHUS_NAME,
            self::FORTIZAR_TYPE_ID => self::FORTIZAR_NAME,
            self::RAITARU_TYPE_ID => self::RAITARU_NAME,
        ];
        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('findByTypeId')->willReturnCallback(
            static fn (int $typeId): ?InvType => isset($structureTypes[$typeId])
                ? (new InvType())->setTypeId($typeId)->setTypeName($structureTypes[$typeId])
                : null,
        );

        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturnCallback(
            static fn (int $solarSystemId): ?MapSolarSystem => $solarSystemId === self::DODIXIE_ID
                ? (new MapSolarSystem())->setSolarSystemId(self::DODIXIE_ID)->setSolarSystemName(self::DODIXIE_NAME)
                : null,
        );

        $timerRepository = $this->createStub(StructureTimerRepository::class);
        $timerRepository->method('findNearby')->willReturnCallback(
            fn (int $corporationId, StructureTimerKind $kind, ?int $structureId, ?int $structureTypeId, ?int $solarSystemId, \DateTimeImmutable $exitAt, int $toleranceSeconds): ?StructureTimer => array_values(array_filter(
                $this->timers(),
                static fn (StructureTimer $timer): bool => $timer->getCorporationId() === $corporationId
                    && $timer->getKind() === $kind
                    && $timer->getStructureId() === $structureId
                    && abs($timer->getExitAt()->getTimestamp() - $exitAt->getTimestamp()) <= $toleranceSeconds,
            ))[0] ?? null,
        );
        $timerRecorder = new StructureTimerRecorder(
            $timerRepository,
            $entityManager,
            new MercurePublisherService($this->createStub(HubInterface::class), new NullLogger()),
            $this->clock,
        );

        $this->relay = new StructureNotificationRelay(
            $notificationsService,
            $receiptRepository,
            $dispatcher,
            $typeRepository,
            $solarSystemRepository,
            $entityManager,
            $timerRecorder,
            $this->clock,
            $this->logger,
        );
    }

    protected function tearDown(): void
    {
        $this->logger->cleanLogs();
    }

    public function testStructureUnderAttackIsRelayedOnceAsACriticalAlertWithItsPayload(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_001, 'StructureUnderAttack', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, characters: 1), $report);
        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame($user, $notifications[0]->getUser());
        self::assertSame(
            ['structure_alert', 'critical', 'Structure under attack', 'Astrahus in Dodixie', null],
            [$notifications[0]->getCategory(), $notifications[0]->getLevel(), $notifications[0]->getTitle(), $notifications[0]->getMessage(), $notifications[0]->getRoute()],
        );
        $data = $notifications[0]->getData();
        self::assertIsArray($data);
        ksort($data);
        self::assertSame(
            [
                'corporationId' => self::CORPORATION_ID,
                'notificationId' => 1_729_211_001,
                'notifiedAt' => self::RECENT_ATOM,
                'solarSystemId' => self::DODIXIE_ID,
                'structureId' => self::STRUCTURE_ID,
                'type' => 'StructureUnderAttack',
            ],
            $data,
        );
        self::assertSame([1_729_211_001], $this->receiptNotificationIds());
    }

    public function testStructureIdIsReadFromTheShowInfoDataWhenTheStructureIdKeyIsAbsent(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $text = \sprintf("solarsystemID: %d\nstructureTypeID: %d\nstructureShowInfoData:\n- showinfo\n- %d\n- %d\n", self::DODIXIE_ID, self::FORTIZAR_TYPE_ID, self::FORTIZAR_TYPE_ID, self::OTHER_STRUCTURE_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_002, 'StructureFuelAlert', $text, self::RECENT),
        ];

        $this->relay->relayUser($user);

        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame(
            ['warning', 'Structure low on fuel', 'Fortizar in Dodixie', self::OTHER_STRUCTURE_ID],
            [$notifications[0]->getLevel(), $notifications[0]->getTitle(), $notifications[0]->getMessage(), $notifications[0]->getData()['structureId'] ?? 'absent'],
        );
    }

    public function testMissingSdeRowsAreNamedByTheirExplicitId(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_003, 'StructureAnchoring', $this->text(self::UNKNOWN_STRUCTURE_TYPE_ID, self::STRUCTURE_ID, self::UNKNOWN_SYSTEM_ID), self::RECENT),
        ];

        $this->relay->relayUser($user);

        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame(
            ['info', 'Structure anchoring', 'Structure type #35999 in System #30009999'],
            [$notifications[0]->getLevel(), $notifications[0]->getTitle(), $notifications[0]->getMessage()],
        );
    }

    public function testSameNotificationReadByTwoCharactersOfTheUserAlertsOnce(): void
    {
        $user = $this->user();
        $main = $this->characterOf($user, self::CORPORATION_ID);
        $alt = $this->characterOf($user, self::CORPORATION_ID);
        $row = $this->notification(1_729_211_004, 'StructureUnderAttack', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT);
        $this->esiByEveCharacterId[$main->getEveCharacterId()] = [$row];
        $this->esiByEveCharacterId[$alt->getEveCharacterId()] = [$row];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, duplicates: 1, characters: 2), $report);
        self::assertCount(1, $this->notifications());
        self::assertSame([1_729_211_004], $this->receiptNotificationIds());
    }

    public function testSameNotificationReturnedByTheNextPollIsNotRelayedAgain(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_005, 'StructureLostShields', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT),
        ];

        $firstReport = $this->relay->relayUser($user);
        $secondReport = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, characters: 1), $firstReport);
        self::assertEquals(new StructureNotificationRelayReport(duplicates: 1, characters: 1), $secondReport);
        self::assertCount(1, $this->notifications());
        self::assertCount(1, $this->receiptNotificationIds());
    }

    public function testSameNotificationReadByACharacterOfAnotherUserOfTheCorporationAlertsThatUserOnce(): void
    {
        $ilyra = $this->user();
        $ilyraCharacter = $this->characterOf($ilyra, self::CORPORATION_ID);
        $torvald = $this->user();
        $torvaldCharacter = $this->characterOf($torvald, self::CORPORATION_ID);
        $row = $this->notification(1_729_211_006, 'StructureLostArmor', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT);
        $this->esiByEveCharacterId[$ilyraCharacter->getEveCharacterId()] = [$row];
        $this->esiByEveCharacterId[$torvaldCharacter->getEveCharacterId()] = [$row];

        $ilyraReport = $this->relay->relayUser($ilyra);
        $torvaldReport = $this->relay->relayUser($torvald);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, characters: 1), $ilyraReport);
        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, characters: 1), $torvaldReport);
        self::assertSame([$ilyra, $torvald], array_map(static fn (Notification $notification): User => $notification->getUser(), $this->notifications()));
        self::assertSame(['error', 'error'], array_map(static fn (Notification $notification): string => $notification->getLevel(), $this->notifications()));
        self::assertCount(2, $this->receiptNotificationIds());
    }

    public function testUnknownNotificationTypeIsIgnoredAndCountedWithoutAlertNorReceipt(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_007, 'CorpAllBillMsg', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(ignoredUnknownType: 1, characters: 1), $report);
        self::assertSame([], $this->persisted);
    }

    public function testNotificationOlderThanTwentyFourHoursIsStaleWhileExactlyTwentyFourHoursIsRelayed(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_008, 'StructureFuelAlert', $this->text(self::FORTIZAR_TYPE_ID, self::STRUCTURE_ID), '2026-12-31T12:00:01Z'),
            $this->notification(1_729_211_009, 'StructureFuelAlert', $this->text(self::FORTIZAR_TYPE_ID, self::STRUCTURE_ID), '2026-12-31T12:00:00Z'),
            $this->notification(1_729_211_010, 'StructureFuelAlert', $this->text(self::FORTIZAR_TYPE_ID, self::STRUCTURE_ID), '2026-12-31T06:00:00Z'),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 2, stale: 1, characters: 1), $report);
        self::assertSame([1_729_211_008, 1_729_211_009], $this->receiptNotificationIds());
    }

    public function testStaleNotificationWritesNoReceiptAndNoAlert(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_011, 'StructureFuelAlert', $this->text(self::FORTIZAR_TYPE_ID, self::STRUCTURE_ID), '2026-12-30T18:00:00Z'),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(stale: 1, characters: 1), $report);
        self::assertSame([], $this->persisted);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableNotifications(): iterable
    {
        yield 'text is a scalar' => ['StructureUnderAttack', 'garbage'];
        yield 'text is not valid YAML' => ['StructureUnderAttack', "solarsystemID: [30002659\nstructureTypeID: {"];
        yield 'known type without solar system nor structure type' => ['StructureDestroyed', "structureID: 1035000000101\namount: 5\n"];
        yield 'timestamp is not a date' => ['StructureWentLowPower', "solarsystemID: 30002659\nstructureTypeID: 35832\n"];
    }

    #[DataProvider('unreadableNotifications')]
    public function testUnreadableNotificationIsCountedAndLoggedWithItsIdWithoutAlertNorReceipt(string $type, string $text): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $timestamp = $type === 'StructureWentLowPower' ? 'last tuesday' : self::RECENT;
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_012, $type, $text, $timestamp),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(unreadable: 1, characters: 1), $report);
        self::assertSame([], $this->persisted);
        self::assertTrue($this->logged('1729211012'), 'the unreadable notification id must be logged');
    }

    public function testDisabledStructureAlertPreferenceStillWritesTheReceiptButNoNotification(): void
    {
        $this->preference = (new UserNotificationPreference())->setEnabled(false);
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_211_013, 'StructureUnderAttack', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT),
        ];

        $this->relay->relayUser($user);
        $this->relay->relayUser($user);

        self::assertSame([], $this->notifications());
        self::assertSame([1_729_211_013], $this->receiptNotificationIds());
    }

    public function testCharacterWithoutTheScopeOrWithAnInvalidAuthIsSkippedWithoutAnEsiCall(): void
    {
        $user = $this->user();
        $withoutScope = $this->characterOf($user, self::CORPORATION_ID, []);
        $invalidAuth = $this->characterOf($user, self::CORPORATION_ID);
        $invalidAuth->markAuthInvalid();
        $readable = $this->characterOf($user, self::CORPORATION_ID);
        $row = $this->notification(1_729_211_014, 'StructureUnderAttack', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT);
        $this->esiByEveCharacterId[$withoutScope->getEveCharacterId()] = [$row];
        $this->esiByEveCharacterId[$invalidAuth->getEveCharacterId()] = [$row];
        $this->esiByEveCharacterId[$readable->getEveCharacterId()] = [];

        $report = $this->relay->relayUser($user);

        self::assertSame([$readable->getEveCharacterId()], $this->readEveCharacterIds);
        self::assertEquals(new StructureNotificationRelayReport(characters: 1), $report);
        self::assertSame([], $this->persisted);
    }

    public function testEsiFailureOfOneCharacterIsLoggedWithItsIdAndTheNextCharacterIsStillProcessed(): void
    {
        $user = $this->user();
        $failing = $this->characterOf($user, self::CORPORATION_ID);
        $next = $this->characterOf($user, self::OTHER_CORPORATION_ID);
        $this->esiByEveCharacterId[$failing->getEveCharacterId()] = EsiApiException::fromResponse(503, 'ESI unavailable');
        $this->esiByEveCharacterId[$next->getEveCharacterId()] = [
            $this->notification(1_729_211_015, 'StructureServicesOffline', $this->text(self::RAITARU_TYPE_ID, self::OTHER_STRUCTURE_ID), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertSame(1, $report->relayed);
        self::assertSame(1, $report->failedCharacters);
        self::assertSame([$failing->getEveCharacterId(), $next->getEveCharacterId()], $this->readEveCharacterIds);
        self::assertTrue($this->logged((string) $failing->getEveCharacterId()), 'the failing character id must be logged');
        $notifications = $this->notifications();
        self::assertCount(1, $notifications);
        self::assertSame(['warning', 'Structure services offline', 'Raitaru in Dodixie'], [$notifications[0]->getLevel(), $notifications[0]->getTitle(), $notifications[0]->getMessage()]);
        self::assertSame(self::OTHER_CORPORATION_ID, $notifications[0]->getData()['corporationId'] ?? null);
    }

    public function testEmptyNotificationListGivesAReportOfZerosWithoutError(): void
    {
        $user = $this->user();
        $this->characterOf($user, self::CORPORATION_ID);

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(characters: 1), $report);
        self::assertSame([], $this->persisted);
    }

    public function testShieldLostNotificationCreatesOneArmorTimerExitingTimeLeftAfterTheNotification(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_001, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertEquals(new StructureNotificationRelayReport(relayed: 1, characters: 1, timers: 1), $report);
        $timers = $this->timers();
        self::assertCount(1, $timers);
        self::assertSame(
            [self::CORPORATION_ID, StructureTimerKind::Armor, StructureTimerSource::Notification, self::STRUCTURE_ID, self::ASTRAHUS_TYPE_ID, self::DODIXIE_ID, 1_729_212_001, '2027-01-03T11:30:00+00:00'],
            [$timers[0]->getCorporationId(), $timers[0]->getKind(), $timers[0]->getSource(), $timers[0]->getStructureId(), $timers[0]->getStructureTypeId(), $timers[0]->getSolarSystemId(), $timers[0]->getNotificationId(), $timers[0]->getExitAt()->format(\DateTimeInterface::ATOM)],
        );
    }

    public function testArmorLostNotificationCreatesOneHullTimer(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_002, 'StructureLostArmor', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $this->relay->relayUser($user);

        $timers = $this->timers();
        self::assertCount(1, $timers);
        self::assertSame(StructureTimerKind::Hull, $timers[0]->getKind());
    }

    public function testSameReinforcementReadByTwoMembersOfTheCorporationCreatesTheTimerOnce(): void
    {
        $firstMember = $this->user();
        $secondMember = $this->user();
        $firstCharacter = $this->characterOf($firstMember, self::CORPORATION_ID);
        $secondCharacter = $this->characterOf($secondMember, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$firstCharacter->getEveCharacterId()] = [
            $this->notification(1_729_212_003, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];
        $this->esiByEveCharacterId[$secondCharacter->getEveCharacterId()] = [
            $this->notification(1_729_212_903, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $firstReport = $this->relay->relayUser($firstMember);
        $secondReport = $this->relay->relayUser($secondMember);

        self::assertSame([1, 0], [$firstReport->timers, $secondReport->timers]);
        self::assertSame([1, 1], [$firstReport->relayed, $secondReport->relayed]);
        self::assertCount(1, $this->timers());
    }

    public function testTheSameStructureReinforcedInTwoCorporationsKeepsOneTimerPerCorporation(): void
    {
        $firstMember = $this->user();
        $otherMember = $this->user();
        $firstCharacter = $this->characterOf($firstMember, self::CORPORATION_ID);
        $otherCharacter = $this->characterOf($otherMember, self::OTHER_CORPORATION_ID);
        $row = $this->notification(1_729_212_004, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT);
        $this->esiByEveCharacterId[$firstCharacter->getEveCharacterId()] = [$row];
        $this->esiByEveCharacterId[$otherCharacter->getEveCharacterId()] = [$row];

        $this->relay->relayUser($firstMember);
        $this->relay->relayUser($otherMember);

        self::assertSame([self::CORPORATION_ID, self::OTHER_CORPORATION_ID], array_map(static fn (StructureTimer $timer): int => $timer->getCorporationId(), $this->timers()));
    }

    public function testTimerIsCreatedEvenWhenTheUserDisabledTheStructureAlertPreference(): void
    {
        $this->preference = (new UserNotificationPreference())->setEnabled(false);
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_005, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $this->relay->relayUser($user);

        self::assertCount(0, $this->notifications());
        self::assertCount(1, $this->timers());
    }

    public function testOtherStructureNotificationsNeverCreateATimerEvenWithATimeLeft(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_006, 'StructureUnderAttack', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertSame([1, 0], [$report->relayed, $report->timers]);
        self::assertSame([], $this->timers());
    }

    public function testReinforcementWithoutAnExitTimeIsAlertedButCreatesNoTimerAndIsLogged(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_007, 'StructureLostShields', $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertSame([1, 0], [$report->relayed, $report->timers]);
        self::assertSame([], $this->timers());
        self::assertTrue($this->logged('1729212007'));
    }

    public static function unusableTimeLefts(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-10_000_000];
        yield 'under one second' => [9_999_999];
        yield 'more than thirty days' => [25_920_010_000_000];
    }

    #[DataProvider('unusableTimeLefts')]
    public function testUnusableTimeLeftCreatesNoTimer(int $timeLeft): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_008, 'StructureLostArmor', $this->reinforcementText($timeLeft), self::RECENT),
        ];

        $this->relay->relayUser($user);

        self::assertSame([], $this->timers());
    }

    public function testExitTimeAlreadyPassedCreatesNoTimer(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_009, 'StructureLostShields', $this->reinforcementText(self::THIRTY_MINUTES_TIME_LEFT), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertSame([1, 0], [$report->relayed, $report->timers]);
        self::assertSame([], $this->timers());
    }

    public function testReadingTheSameReinforcementAgainOnTheNextPollKeepsOneTimer(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_010, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $this->relay->relayUser($user);
        $this->relay->relayUser($user);

        self::assertCount(1, $this->timers());
    }

    public function testReinforcementReadByACharacterOfAnNpcCorporationIsAlertedButCreatesNoTimer(): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::NPC_CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_011, 'StructureLostShields', $this->reinforcementText(self::TWO_DAYS_TIME_LEFT), self::RECENT),
        ];

        $report = $this->relay->relayUser($user);

        self::assertSame([1, 0], [$report->relayed, $report->timers]);
        self::assertSame([], $this->timers());
    }

    public static function outOfRangeColumnValues(): iterable
    {
        yield 'solar system beyond int4' => ["solarsystemID: 2147483648\nstructureTypeID: 35832\nstructureID: 1035000000101\n", null, 35_832];
        yield 'structure type beyond int4' => ["solarsystemID: 30002659\nstructureTypeID: 2147483648\nstructureID: 1035000000101\n", 30_002_659, null];
        yield 'structure type zero' => ["solarsystemID: 30002659\nstructureTypeID: 0\nstructureID: 1035000000101\n", 30_002_659, null];
        yield 'largest int4 solar system' => ["solarsystemID: 2147483647\nstructureTypeID: 35832\nstructureID: 1035000000101\n", 2_147_483_647, 35_832];
    }

    #[DataProvider('outOfRangeColumnValues')]
    public function testSolarSystemOrTypeOutsideTheIntegerColumnRangeIsReadAsMissingInTheTimer(string $text, ?int $expectedSolarSystemId, ?int $expectedStructureTypeId): void
    {
        $user = $this->user();
        $character = $this->characterOf($user, self::CORPORATION_ID);
        $this->esiByEveCharacterId[$character->getEveCharacterId()] = [
            $this->notification(1_729_212_012, 'StructureLostShields', $text . "timeLeft: 1728000000000\n", self::RECENT),
        ];

        $this->relay->relayUser($user);

        $timers = $this->timers();
        self::assertCount(1, $timers);
        self::assertSame([$expectedSolarSystemId, $expectedStructureTypeId], [$timers[0]->getSolarSystemId(), $timers[0]->getStructureTypeId()]);
    }

    private function reinforcementText(int $timeLeft): string
    {
        return $this->text(self::ASTRAHUS_TYPE_ID, self::STRUCTURE_ID) . \sprintf("timeLeft: %d\n", $timeLeft);
    }

    /**
     * @return list<StructureTimer>
     */
    private function timers(): array
    {
        return array_values(array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof StructureTimer));
    }

    private function user(): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::v4());

        return $user;
    }

    /**
     * @param list<string>|null $scopes
     */
    private function characterOf(User $user, int $corporationId, ?array $scopes = null): Character
    {
        $character = (new Character())
            ->setEveCharacterId($this->nextEveCharacterId++)
            ->setName('Pilot ' . $this->nextEveCharacterId)
            ->setCorporationId($corporationId);
        $character->setEveToken((new EveToken())->setScopes($scopes ?? [EveConstants::CHARACTER_NOTIFICATIONS_SCOPE]));
        $user->addCharacter($character);

        return $character;
    }

    private function notification(int $notificationId, string $type, string $text, string $timestamp): CharacterNotification
    {
        return new CharacterNotification($notificationId, $type, $text, $timestamp);
    }

    private function text(int $structureTypeId, int $structureId, int $solarSystemId = self::DODIXIE_ID): string
    {
        return \sprintf("solarsystemID: %d\nstructureID: %d\nstructureTypeID: %d\n", $solarSystemId, $structureId, $structureTypeId);
    }

    /**
     * @return list<Notification>
     */
    private function notifications(): array
    {
        return array_values(array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof Notification));
    }

    /**
     * @return list<int>
     */
    private function receiptNotificationIds(): array
    {
        return array_values(array_map(
            static fn (StructureNotificationReceipt $receipt): int => $receipt->getNotificationId(),
            array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof StructureNotificationReceipt),
        ));
    }

    private function logged(string $needle): bool
    {
        foreach ($this->logger->cleanLogs() as [, $message, $context]) {
            if (str_contains((string) $message . json_encode($context, JSON_PARTIAL_OUTPUT_ON_ERROR), $needle)) {
                return true;
            }
        }

        return false;
    }
}
