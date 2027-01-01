<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Industry;

use App\Entity\IndustryStructureConfig;
use App\Entity\Notification;
use App\Entity\SystemCostIndexReading;
use App\Entity\User;
use App\Industry\Application\SystemCostIndices;
use App\Industry\Domain\ActivityKind;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\SystemCostIndexReadingRepository;
use App\Service\Industry\CostIndexWatcher;
use App\Service\Notification\NotificationDispatcher;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Clock\MockClock;

#[Group('issue-2218')]
final class CostIndexWatcherTest extends IntegrationTestCase
{
    private const int WATCHED_SYSTEM = 30_002_537;
    private const int OTHER_SYSTEM = 30_000_142;
    private const string YESTERDAY = '2027-01-01';
    private const string TODAY = '2027-01-02';
    private const string NOW = '2027-01-02T10:00:00+00:00';

    /** @var array<int, array<string, float>> */
    private array $currentCostIndices = [];

    private MockClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new MockClock(self::NOW);
    }

    public function testAnIndexGoingFromTwoToFivePercentNotifiesTheOwnerOnce(): void
    {
        $owner = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, self::YESTERDAY, 0.02);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.05;
        $this->em->flush();

        $alerts = $this->watcher()->recordAndAlert();

        $this->assertSame(1, $alerts);
        $notifications = $this->notificationsOf($owner);
        $this->assertCount(1, $notifications);
        $this->assertSame(Notification::CATEGORY_INDUSTRY, $notifications[0]->getCategory());
        $this->assertSame(Notification::LEVEL_WARNING, $notifications[0]->getLevel());
        $this->assertStringContainsString('2.00 % to 5.00 %', $notifications[0]->getMessage());
        $this->assertStringContainsString('Raitaru One', $notifications[0]->getMessage());
    }

    public function testAnUnchangedIndexNotifiesNobody(): void
    {
        $owner = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, self::YESTERDAY, 0.02);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.02;
        $this->em->flush();

        $alerts = $this->watcher()->recordAndAlert();

        $this->assertSame(0, $alerts);
        $this->assertSame([], $this->notificationsOf($owner));
    }

    public function testTheSameJumpIsNotNotifiedAgainByTheNextSyncOfTheDay(): void
    {
        $owner = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, self::YESTERDAY, 0.02);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.05;
        $this->em->flush();

        $this->watcher()->recordAndAlert();
        $this->clock->sleep(2 * 3600);
        $secondRunAlerts = $this->watcher()->recordAndAlert();

        $this->assertSame(0, $secondRunAlerts);
        $this->assertCount(1, $this->notificationsOf($owner));
    }

    public function testTheFirstReadingOfASystemHasNoBaselineAndNotifiesNobody(): void
    {
        $owner = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.05;
        $this->em->flush();

        $alerts = $this->watcher()->recordAndAlert();

        $this->assertSame(0, $alerts);
        $this->assertSame([], $this->notificationsOf($owner));
        $this->assertSame([0.05], $this->storedCostIndices(self::WATCHED_SYSTEM, ActivityKind::Manufacturing));
    }

    public function testTheTodayReadingIsUpdatedByEachSyncInsteadOfDuplicated(): void
    {
        $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.02;
        $this->em->flush();

        $this->watcher()->recordAndAlert();
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.021;
        $this->watcher()->recordAndAlert();

        $this->assertSame([0.021], $this->storedCostIndices(self::WATCHED_SYSTEM, ActivityKind::Manufacturing));
    }

    public function testOnlyTheSystemsOfProductionStructuresAreRecorded(): void
    {
        $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->ownerOfStructureIn(self::OTHER_SYSTEM, 'Jita 4-4', IndustryStructureConfig::NPC_STATION_STRUCTURE_TYPE);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.02;
        $this->currentCostIndices[self::OTHER_SYSTEM][ActivityKind::Manufacturing->name] = 0.05;
        $this->em->flush();

        $this->watcher()->recordAndAlert();

        $this->assertSame([0.02], $this->storedCostIndices(self::WATCHED_SYSTEM, ActivityKind::Manufacturing));
        $this->assertSame([], $this->storedCostIndices(self::OTHER_SYSTEM, ActivityKind::Manufacturing));
    }

    public function testAnActivityWithoutEsiIndexIsNotRecordedAsZero(): void
    {
        $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.02;
        $this->em->flush();

        $this->watcher()->recordAndAlert();

        $this->assertSame([], $this->storedCostIndices(self::WATCHED_SYSTEM, ActivityKind::Reaction));
    }

    public function testReadingsOlderThanTheHistoryWindowAreDeleted(): void
    {
        $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, '2026-12-02', 0.02);
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, '2026-12-03', 0.03);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.03;
        $this->em->flush();

        $this->watcher()->recordAndAlert();

        $this->assertSame([0.03, 0.03], $this->storedCostIndices(self::WATCHED_SYSTEM, ActivityKind::Manufacturing));
    }

    public function testEachOwnerOfAStructureInTheSystemIsNotifiedWithTheirOwnStructures(): void
    {
        $first = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Raitaru One');
        $second = $this->ownerOfStructureIn(self::WATCHED_SYSTEM, 'Azbel Two');
        $this->readingOf(self::WATCHED_SYSTEM, ActivityKind::Manufacturing, self::YESTERDAY, 0.02);
        $this->currentCostIndices[self::WATCHED_SYSTEM][ActivityKind::Manufacturing->name] = 0.05;
        $this->em->flush();

        $this->watcher()->recordAndAlert();

        $this->assertStringContainsString('Raitaru One', $this->notificationsOf($first)[0]->getMessage());
        $this->assertStringNotContainsString('Azbel Two', $this->notificationsOf($first)[0]->getMessage());
        $this->assertStringContainsString('Azbel Two', $this->notificationsOf($second)[0]->getMessage());
    }

    private function watcher(): CostIndexWatcher
    {
        $container = self::getContainer();
        $currentCostIndices = &$this->currentCostIndices;
        $costIndices = new class($currentCostIndices) implements SystemCostIndices {
            /** @param array<int, array<string, float>> $costIndices */
            public function __construct(private array &$costIndices)
            {
            }

            public function costIndexOf(int $solarSystemId, ActivityKind $activity): ?float
            {
                return $this->costIndices[$solarSystemId][$activity->name] ?? null;
            }
        };

        return new CostIndexWatcher(
            $container->get(IndustryStructureConfigRepository::class),
            $costIndices,
            $container->get(SystemCostIndexReadingRepository::class),
            $container->get(MapSolarSystemRepository::class),
            $container->get(NotificationDispatcher::class),
            $this->em,
            $this->clock,
        );
    }

    private function ownerOfStructureIn(int $solarSystemId, string $structureName, string $structureType = 'engineering_complex'): User
    {
        $owner = $this->createUser();
        $this->em->flush();
        $structure = (new IndustryStructureConfig())
            ->setUser($owner)
            ->setName($structureName)
            ->setSecurityType('nullsec')
            ->setStructureType($structureType)
            ->setSolarSystemId($solarSystemId);
        $this->em->persist($structure);

        return $owner;
    }

    private function readingOf(int $solarSystemId, ActivityKind $activity, string $day, float $costIndex): void
    {
        $this->em->persist(new SystemCostIndexReading($solarSystemId, $activity->name, new \DateTimeImmutable($day), $costIndex));
    }

    /**
     * @return list<Notification>
     */
    private function notificationsOf(User $owner): array
    {
        $this->em->clear();

        return array_values($this->em->getRepository(Notification::class)->findBy(['user' => $owner->getId()]));
    }

    /**
     * @return list<float>
     */
    private function storedCostIndices(int $solarSystemId, ActivityKind $activity): array
    {
        $this->em->clear();
        $readings = $this->em->getRepository(SystemCostIndexReading::class)->findBy(['solarSystemId' => $solarSystemId, 'activity' => $activity->name], ['readOn' => 'ASC']);

        return array_map(static fn (SystemCostIndexReading $reading): float => $reading->getCostIndex(), $readings);
    }
}
