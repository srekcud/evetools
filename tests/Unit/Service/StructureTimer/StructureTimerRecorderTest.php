<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\StructureTimer;

use App\Entity\StructureTimer;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Repository\StructureTimerRepository;
use App\Service\Mercure\MercurePublisherService;
use App\Service\StructureTimer\ReinforcementTimer;
use App\Service\StructureTimer\StructureTimerRecorder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[CoversClass(StructureTimerRecorder::class)]
#[Group('issue-2212')]
final class StructureTimerRecorderTest extends TestCase
{
    private const int CORPORATION_ID = 98_212_001;
    private const string NOW = '2027-01-02 12:00:00';

    private MockClock $clock;
    private ?StructureTimer $existing = null;

    /** @var list<object> */
    private array $persisted = [];

    /** @var list<Update> */
    private array $published = [];

    /** @var list<array<int, mixed>> */
    private array $searches = [];

    private StructureTimerRecorder $recorder;

    protected function setUp(): void
    {
        $this->clock = new MockClock(self::NOW, 'UTC');

        $timerRepository = $this->createStub(StructureTimerRepository::class);
        $timerRepository->method('findNearby')->willReturnCallback(function (mixed ...$arguments): ?StructureTimer {
            $this->searches[] = $arguments;

            return $this->existing;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });
        $hub = $this->createStub(HubInterface::class);
        $hub->method('publish')->willReturnCallback(function (Update $update): string {
            $this->published[] = $update;

            return 'id';
        });

        $this->recorder = new StructureTimerRecorder($timerRepository, $entityManager, new MercurePublisherService($hub, new NullLogger()), $this->clock);
    }

    public function testAnUpcomingReinforcementIsStoredAndPublishedOnTheCorporationTopic(): void
    {
        $created = $this->recorder->recordReinforcement($this->reinforcement('2027-01-03 12:00:00'));

        self::assertTrue($created);
        self::assertCount(1, $this->persisted);
        $timer = $this->persisted[0];
        self::assertInstanceOf(StructureTimer::class, $timer);
        self::assertSame(
            [self::CORPORATION_ID, StructureTimerKind::Hull, StructureTimerSource::Notification, 1_729_212_001, 1_035_000_000_101, 35_832, 30_002_659],
            [$timer->getCorporationId(), $timer->getKind(), $timer->getSource(), $timer->getNotificationId(), $timer->getStructureId(), $timer->getStructureTypeId(), $timer->getSolarSystemId()],
        );
        self::assertCount(1, $this->published);
        self::assertSame(['/corp/98212001/structure-timers'], $this->published[0]->getTopics());
        self::assertTrue($this->published[0]->isPrivate());
        self::assertTrue(json_decode($this->published[0]->getData(), true)['structureTimers']);
    }

    public function testTheDuplicateSearchUsesTheTenMinuteToleranceOnTheSameIdentity(): void
    {
        $this->recorder->recordReinforcement($this->reinforcement('2027-01-03 12:00:00'));

        self::assertCount(1, $this->searches);
        self::assertSame(600, StructureTimerRecorder::DUPLICATE_TOLERANCE_SECONDS);
        self::assertSame(
            [self::CORPORATION_ID, StructureTimerKind::Hull, 1_035_000_000_101, 35_832, 30_002_659, 600],
            [$this->searches[0][0], $this->searches[0][1], $this->searches[0][2], $this->searches[0][3], $this->searches[0][4], $this->searches[0][6]],
        );
        self::assertEquals(new \DateTimeImmutable('2027-01-03 12:00:00', new \DateTimeZone('UTC')), $this->searches[0][5]);
    }

    public function testAReinforcementAlreadyOnTheBoardIsNotStoredNorPublishedAgain(): void
    {
        $this->existing = new StructureTimer(self::CORPORATION_ID, StructureTimerKind::Hull, StructureTimerSource::Manual, new \DateTimeImmutable('2027-01-03 12:05:00'), $this->clock->now());

        $created = $this->recorder->recordReinforcement($this->reinforcement('2027-01-03 12:00:00'));

        self::assertFalse($created);
        self::assertSame([], $this->persisted);
        self::assertSame([], $this->published);
    }

    public function testAReinforcementWhoseExitTimeHasPassedIsNeitherSearchedNorStored(): void
    {
        self::assertFalse($this->recorder->recordReinforcement($this->reinforcement(self::NOW)));
        self::assertFalse($this->recorder->recordReinforcement($this->reinforcement('2027-01-02 11:59:59')));

        self::assertSame([], $this->searches);
        self::assertSame([], $this->persisted);
        self::assertSame([], $this->published);
    }

    private function reinforcement(string $exitAt): ReinforcementTimer
    {
        return new ReinforcementTimer(self::CORPORATION_ID, StructureTimerKind::Hull, new \DateTimeImmutable($exitAt, new \DateTimeZone('UTC')), 1_729_212_001, 1_035_000_000_101, 35_832, 30_002_659);
    }
}
