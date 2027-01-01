<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\StructureTimer;
use App\Enum\StructureTimerKind;
use App\Enum\StructureTimerSource;
use App\Repository\StructureTimerRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-2212')]
final class StructureTimerRepositoryTest extends IntegrationTestCase
{
    private const int CORPORATION_ID = 98_212_001;
    private const int OTHER_CORPORATION_ID = 98_212_002;
    private const int STRUCTURE_ID = 1_035_212_000_101;
    private const int BEYOND_INT4_STRUCTURE_ID = 3_000_000_001;
    private const int TOLERANCE_SECONDS = 600;
    private const string NOW = '2027-01-02 12:00:00';

    private StructureTimerRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(StructureTimerRepository::class);
    }

    public function testFindByCorporationsReturnsOnlyTheRequestedCorporationsOrderedByExitTime(): void
    {
        $this->persistTimer(self::CORPORATION_ID, '2027-01-04 10:00:00');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-03 10:00:00');
        $this->persistTimer(self::OTHER_CORPORATION_ID, '2027-01-03 11:00:00');
        $this->persistTimer(98_212_999, '2027-01-03 09:00:00');
        $this->flushAndClear();

        $timers = $this->repository->findByCorporations([self::CORPORATION_ID, self::OTHER_CORPORATION_ID]);

        self::assertSame(
            [[self::CORPORATION_ID, '2027-01-03 10:00:00'], [self::OTHER_CORPORATION_ID, '2027-01-03 11:00:00'], [self::CORPORATION_ID, '2027-01-04 10:00:00']],
            array_map(static fn (StructureTimer $timer): array => [$timer->getCorporationId(), $timer->getExitAt()->format('Y-m-d H:i:s')], $timers),
        );
        self::assertSame([], $this->repository->findByCorporations([]));
    }

    public function testFindNearbyMatchesTheSameStructureKindAndCorporationWithinTheToleranceOnly(): void
    {
        $this->persistTimer(self::CORPORATION_ID, '2027-01-03 10:00:00', structureId: self::BEYOND_INT4_STRUCTURE_ID);
        $this->flushAndClear();
        $exitAt = new \DateTimeImmutable('2027-01-03 10:00:00');

        self::assertNotNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::BEYOND_INT4_STRUCTURE_ID, $exitAt));
        self::assertNotNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::BEYOND_INT4_STRUCTURE_ID, $exitAt->modify('+600 seconds')));
        self::assertNotNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::BEYOND_INT4_STRUCTURE_ID, $exitAt->modify('-600 seconds')));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::BEYOND_INT4_STRUCTURE_ID, $exitAt->modify('+601 seconds')));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Hull, self::BEYOND_INT4_STRUCTURE_ID, $exitAt));
        self::assertNull($this->nearby(self::OTHER_CORPORATION_ID, StructureTimerKind::Armor, self::BEYOND_INT4_STRUCTURE_ID, $exitAt));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::STRUCTURE_ID, $exitAt));
    }

    public function testFindNearbyIdentifiesAStructureWithoutAnIdByItsTypeAndSystem(): void
    {
        $this->persistTimer(self::CORPORATION_ID, '2027-01-03 10:00:00', structureId: null, structureTypeId: 35_832, solarSystemId: 30_002_659);
        $this->flushAndClear();
        $exitAt = new \DateTimeImmutable('2027-01-03 10:00:00');

        self::assertNotNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, null, $exitAt, 35_832, 30_002_659));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, null, $exitAt, 35_833, 30_002_659));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, null, $exitAt, 35_832, 30_000_142));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, null, $exitAt, null, null));
        self::assertNull($this->nearby(self::CORPORATION_ID, StructureTimerKind::Armor, self::STRUCTURE_ID, $exitAt, 35_832, 30_002_659));
    }

    public function testFindDueForReminderKeepsTimersExitingWithinTheLeadAndNotRemindedYet(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $soon = $this->persistTimer(self::CORPORATION_ID, '2027-01-02 12:30:00');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-02 13:00:00');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-02 13:00:01');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-02 12:00:00');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-02 11:00:00');
        $reminded = $this->persistTimer(self::CORPORATION_ID, '2027-01-02 12:45:00');
        $reminded->markReminderSent($now->modify('-5 minutes'));
        $this->flushAndClear();

        $due = $this->repository->findDueForReminder($now, 3600);

        self::assertSame(['2027-01-02 12:30:00', '2027-01-02 13:00:00'], array_map(static fn (StructureTimer $timer): string => $timer->getExitAt()->format('Y-m-d H:i:s'), $due));
        self::assertSame($soon->getId()?->toRfc4122(), $due[0]->getId()?->toRfc4122());
    }

    public function testDeleteExitedBeforeRemovesOnlyTheTimersExitedStrictlyBeforeTheThreshold(): void
    {
        $this->persistTimer(self::CORPORATION_ID, '2027-01-01 11:59:59');
        $this->persistTimer(self::CORPORATION_ID, '2027-01-01 12:00:00');
        $this->persistTimer(self::OTHER_CORPORATION_ID, '2027-01-05 12:00:00');
        $this->flushAndClear();

        $deleted = $this->repository->deleteExitedBefore(new \DateTimeImmutable('2027-01-01 12:00:00'));
        $this->em->clear();

        self::assertSame(1, $deleted);
        self::assertSame(
            ['2027-01-01 12:00:00', '2027-01-05 12:00:00'],
            array_map(static fn (StructureTimer $timer): string => $timer->getExitAt()->format('Y-m-d H:i:s'), $this->repository->findByCorporations([self::CORPORATION_ID, self::OTHER_CORPORATION_ID])),
        );
    }

    private function nearby(int $corporationId, StructureTimerKind $kind, ?int $structureId, \DateTimeImmutable $exitAt, ?int $structureTypeId = null, ?int $solarSystemId = null): ?StructureTimer
    {
        return $this->repository->findNearby($corporationId, $kind, $structureId, $structureTypeId, $solarSystemId, $exitAt, self::TOLERANCE_SECONDS);
    }

    private function persistTimer(int $corporationId, string $exitAt, ?int $structureId = self::STRUCTURE_ID, ?int $structureTypeId = null, ?int $solarSystemId = null): StructureTimer
    {
        $timer = new StructureTimer(
            corporationId: $corporationId,
            kind: StructureTimerKind::Armor,
            source: StructureTimerSource::Notification,
            exitAt: new \DateTimeImmutable($exitAt),
            createdAt: new \DateTimeImmutable(self::NOW),
            structureId: $structureId,
            structureTypeId: $structureTypeId,
            solarSystemId: $solarSystemId,
        );
        $this->em->persist($timer);

        return $timer;
    }
}
