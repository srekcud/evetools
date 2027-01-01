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
use App\Entity\User;
use App\Entity\UserNotificationPreference;
use App\Exception\EsiApiException;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureNotificationReceiptRepository;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\ESI\CharacterNotificationsService;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\DiscordWebhookSender;
use App\Service\Notification\NotificationDispatcher;
use App\Service\Notification\StructureNotificationRelay;
use App\Service\Notification\StructureNotificationRelayReport;
use App\Service\Notification\WebPushService;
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

        $this->relay = new StructureNotificationRelay(
            $notificationsService,
            $receiptRepository,
            $dispatcher,
            $typeRepository,
            $solarSystemRepository,
            $entityManager,
            $this->clock,
            $this->logger,
        );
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
