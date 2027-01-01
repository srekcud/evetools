<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\StructureTimer;

use App\Entity\Character;
use App\Entity\Notification;
use App\Entity\Sde\InvType;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\StructureTimer;
use App\Entity\User;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Repository\CharacterRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\StructureTimerRepository;
use App\Service\Notification\NotificationDispatcher;
use App\Service\StructureTimer\StructureTimerReminder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

#[CoversClass(StructureTimerReminder::class)]
#[Group('issue-2212')]
final class StructureTimerReminderTest extends TestCase
{
    private const int CORPORATION_ID = 98_212_001;
    private const int DODIXIE_ID = 30_002_659;
    private const int ASTRAHUS_TYPE_ID = 35_832;
    private const string NOW = '2027-01-02 12:00:00';

    private MockClock $clock;

    /** @var list<StructureTimer> */
    private array $dueTimers = [];

    /** @var list<Character> */
    private array $corporationCharacters = [];

    /** @var list<array{User, string, string, string, string, array<string, mixed>|null, string|null}> */
    private array $dispatched = [];

    private int $flushes = 0;
    private int $deletedCount = 0;
    private ?\DateTimeImmutable $purgeThreshold = null;
    private StructureTimerReminder $reminder;

    protected function setUp(): void
    {
        $this->clock = new MockClock(self::NOW, 'UTC');

        $timerRepository = $this->createStub(StructureTimerRepository::class);
        $timerRepository->method('findDueForReminder')->willReturnCallback(function (\DateTimeImmutable $now, int $leadSeconds): array {
            self::assertEquals($this->clock->now(), $now);
            self::assertSame(3600, $leadSeconds);

            return $this->dueTimers;
        });
        $timerRepository->method('deleteExitedBefore')->willReturnCallback(function (\DateTimeImmutable $threshold): int {
            $this->purgeThreshold = $threshold;

            return $this->deletedCount;
        });

        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByCorporationId')->willReturnCallback(fn (int $corporationId): array => $corporationId === self::CORPORATION_ID ? $this->corporationCharacters : []);

        $dispatcher = $this->createStub(NotificationDispatcher::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (User $user, string $category, string $level, string $title, string $message, ?array $data = null, ?string $route = null): void {
            $this->dispatched[] = [$user, $category, $level, $title, $message, $data, $route];
        });

        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('findByTypeId')->willReturnCallback(
            static fn (int $typeId): ?InvType => $typeId === self::ASTRAHUS_TYPE_ID ? (new InvType())->setTypeId($typeId)->setTypeName('Astrahus') : null,
        );
        $solarSystemRepository = $this->createStub(MapSolarSystemRepository::class);
        $solarSystemRepository->method('findBySolarSystemId')->willReturnCallback(
            static fn (int $solarSystemId): ?MapSolarSystem => $solarSystemId === self::DODIXIE_ID ? (new MapSolarSystem())->setSolarSystemId($solarSystemId)->setSolarSystemName('Dodixie') : null,
        );

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willReturnCallback(function (): void {
            ++$this->flushes;
        });

        $this->reminder = new StructureTimerReminder($timerRepository, $characterRepository, $dispatcher, $typeRepository, $solarSystemRepository, $entityManager, $this->clock);
    }

    public function testEveryMemberOfTheCorporationIsRemindedOnceWithTheDetailsOfTheTimer(): void
    {
        $timer = $this->timer('2027-01-02 12:40:00', structureTypeId: self::ASTRAHUS_TYPE_ID, solarSystemId: self::DODIXIE_ID);
        $this->dueTimers = [$timer];
        $ilyra = $this->user();
        $torvald = $this->user();
        $this->corporationCharacters = [$this->characterOf($ilyra), $this->characterOf($ilyra), $this->characterOf($torvald)];

        $sent = $this->reminder->sendDue();

        self::assertSame(1, $sent);
        self::assertCount(2, $this->dispatched);
        self::assertSame([$ilyra, $torvald], array_map(static fn (array $call): User => $call[0], $this->dispatched));
        [, $category, $level, $title, $message, $data, $route] = $this->dispatched[0];
        self::assertSame(
            [Notification::CATEGORY_STRUCTURE_ALERT, 'warning', 'Structure timer ending soon', 'Astrahus in Dodixie: armor reinforcement ends at 12:40 UTC', '/mining/structures'],
            [$category, $level, $title, $message, $route],
        );
        self::assertSame(
            ['timerId' => $timer->getId()?->toRfc4122(), 'corporationId' => self::CORPORATION_ID, 'kind' => 'armor', 'exitAt' => '2027-01-02T12:40:00+00:00'],
            $data,
        );
        self::assertEquals($this->clock->now(), $timer->getReminderSentAt());
        self::assertSame(1, $this->flushes);
    }

    public function testAManualTimerIsDescribedByItsNameAndAMissingSdeRowByItsExplicitId(): void
    {
        $this->dueTimers = [
            $this->timer('2027-01-02 12:10:00', structureName: 'Rock Hollow', solarSystemId: 30_009_999),
            $this->timer('2027-01-02 12:20:00', structureTypeId: 35_999),
            $this->timer('2027-01-02 12:30:00'),
        ];
        $this->corporationCharacters = [$this->characterOf($this->user())];

        $this->reminder->sendDue();

        self::assertSame(
            [
                'Rock Hollow in System #30009999: armor reinforcement ends at 12:10 UTC',
                'Structure type #35999 in unknown system: armor reinforcement ends at 12:20 UTC',
                'Unknown structure type in unknown system: armor reinforcement ends at 12:30 UTC',
            ],
            array_map(static fn (array $call): string => $call[4], $this->dispatched),
        );
    }

    public function testNothingIsSentWhenNoTimerIsDue(): void
    {
        $this->corporationCharacters = [$this->characterOf($this->user())];

        self::assertSame(0, $this->reminder->sendDue());
        self::assertSame([], $this->dispatched);
        self::assertSame(0, $this->flushes);
    }

    public function testATimerIsMarkedRemindedEvenWhenNoKnownMemberRemains(): void
    {
        $timer = $this->timer('2027-01-02 12:40:00', solarSystemId: self::DODIXIE_ID);
        $this->dueTimers = [$timer];

        $sent = $this->reminder->sendDue();

        self::assertSame(1, $sent);
        self::assertSame([], $this->dispatched);
        self::assertNotNull($timer->getReminderSentAt());
    }

    public function testTimersExitedForMoreThanADayArePurged(): void
    {
        $this->deletedCount = 4;

        self::assertSame(4, $this->reminder->purgeExited());
        self::assertEquals(new \DateTimeImmutable('2027-01-01 12:00:00', new \DateTimeZone('UTC')), $this->purgeThreshold);
    }

    private function timer(string $exitAt, ?int $structureTypeId = null, ?int $solarSystemId = null, ?string $structureName = null): StructureTimer
    {
        $timer = new StructureTimer(
            corporationId: self::CORPORATION_ID,
            kind: StructureTimerKind::Armor,
            source: StructureTimerSource::Notification,
            exitAt: new \DateTimeImmutable($exitAt, new \DateTimeZone('UTC')),
            createdAt: $this->clock->now(),
            structureTypeId: $structureTypeId,
            solarSystemId: $solarSystemId,
            structureName: $structureName,
        );
        (new \ReflectionProperty(StructureTimer::class, 'id'))->setValue($timer, Uuid::v4());

        return $timer;
    }

    private function user(): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::v4());

        return $user;
    }

    private function characterOf(User $user): Character
    {
        $character = (new Character())->setEveCharacterId(random_int(2_112_212_000, 2_112_212_999))->setCorporationId(self::CORPORATION_ID);
        $user->addCharacter($character);

        return $character;
    }
}
