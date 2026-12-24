<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\AnsiblexJumpGate;
use App\Repository\AnsiblexJumpGateRepository;
use App\Tests\Integration\IntegrationTestCase;

/**
 * Issue #34 : `deactivateStaleGates()` désactive les portes Ansiblex qu'aucune sync n'a vues
 * depuis le seuil (`lastSeenAt`, mis à jour par `touch()` à chaque sync qui voit la porte).
 */
final class AnsiblexJumpGateRepositoryTest extends IntegrationTestCase
{
    private const STALE_GATE_THRESHOLD = '-7 days';
    private const int OWN_ALLIANCE_ID = 99001664;
    private const int OTHER_ALLIANCE_ID = 99001665;

    private static int $nextStructureId = 1_990_000_000_000;

    private AnsiblexJumpGateRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(AnsiblexJumpGateRepository::class);
        // Désactive les portes périmées déjà présentes en base de test (transaction annulée en fin de test),
        // pour que le nombre de désactivations ne compte que les portes du test.
        $this->repository->deactivateStaleGates(new \DateTimeImmutable(self::STALE_GATE_THRESHOLD));
    }

    public function testDeactivateStaleGatesDeactivatesGatesNotSeenSinceTheThresholdAndKeepsRecentOnesActive(): void
    {
        $lastSeenEightDaysAgo = $this->createActiveGate(new \DateTimeImmutable('-8 days'));
        $lastSeenThirtyDaysAgo = $this->createActiveGate(new \DateTimeImmutable('-30 days'));
        $lastSeenSixDaysAgo = $this->createActiveGate(new \DateTimeImmutable('-6 days'));
        $lastSeenAnHourAgo = $this->createActiveGate(new \DateTimeImmutable('-1 hour'));
        $this->flushAndClear();

        $deactivatedCount = $this->repository->deactivateStaleGates(new \DateTimeImmutable(self::STALE_GATE_THRESHOLD));

        self::assertSame(2, $deactivatedCount);
        self::assertSame([
            $lastSeenEightDaysAgo => false,
            $lastSeenThirtyDaysAgo => false,
            $lastSeenSixDaysAgo => true,
            $lastSeenAnHourAgo => true,
        ], $this->activeFlagsByStructureId([$lastSeenEightDaysAgo, $lastSeenThirtyDaysAgo, $lastSeenSixDaysAgo, $lastSeenAnHourAgo]));
    }

    public function testDeactivateStaleGatesDoesNotCountGatesAlreadyInactive(): void
    {
        $inactiveLastSeenTenDaysAgo = $this->createActiveGate(new \DateTimeImmutable('-10 days'));
        $this->flushAndClear();
        $this->repository->deactivateStaleGates(new \DateTimeImmutable(self::STALE_GATE_THRESHOLD));

        self::assertSame(0, $this->repository->deactivateStaleGates(new \DateTimeImmutable(self::STALE_GATE_THRESHOLD)));
        self::assertSame(
            [$inactiveLastSeenTenDaysAgo => false],
            $this->activeFlagsByStructureId([$inactiveLastSeenTenDaysAgo]),
        );
    }

    public function testAdjacencyListScopedToAnAllianceKeepsOnlyItsActiveGatesAndOmitsOtherAlliancesGates(): void
    {
        $this->createGate(self::OWN_ALLIANCE_ID, 91000001, 91000002);
        $this->createGate(self::OTHER_ALLIANCE_ID, 91000003, 91000004);
        $this->createGate(self::OWN_ALLIANCE_ID, 91000005, 91000006, false);
        $this->flushAndClear();

        $graph = $this->repository->getAdjacencyList(self::OWN_ALLIANCE_ID);

        self::assertSame([
            91000001 => [91000002],
            91000002 => [91000001],
        ], $graph);
    }

    public function testAdjacencyListWithoutAllianceKeepsEveryActiveGateLikeTheListWithoutAlliance(): void
    {
        $this->createGate(self::OWN_ALLIANCE_ID, 91000011, 91000012);
        $this->createGate(self::OTHER_ALLIANCE_ID, 91000013, 91000014);
        $this->createGate(self::OTHER_ALLIANCE_ID, 91000015, 91000016, false);
        $this->flushAndClear();

        $graph = $this->repository->getAdjacencyList();

        self::assertSame([91000012], $graph[91000011]);
        self::assertSame([91000014], $graph[91000013]);
        self::assertArrayNotHasKey(91000015, $graph);
    }

    public function testAdjacencyListSeenSinceDropsTheGatesNotSeenSinceThatDateAndKeepsTheRecentOnes(): void
    {
        $this->createGate(self::OWN_ALLIANCE_ID, 91000021, 91000022, true, new \DateTimeImmutable('-1 day'));
        $this->createGate(self::OWN_ALLIANCE_ID, 91000023, 91000024, true, new \DateTimeImmutable('-10 days'));
        $this->flushAndClear();

        $graph = $this->repository->getAdjacencyList(self::OWN_ALLIANCE_ID, new \DateTimeImmutable('-7 days'));

        self::assertSame([
            91000021 => [91000022],
            91000022 => [91000021],
        ], $graph);
    }

    public function testAdjacencyListWithoutSeenSinceKeepsGatesWhateverTheirLastSeenDate(): void
    {
        $this->createGate(self::OWN_ALLIANCE_ID, 91000031, 91000032, true, new \DateTimeImmutable('-30 days'));
        $this->flushAndClear();

        $graph = $this->repository->getAdjacencyList(self::OWN_ALLIANCE_ID);

        self::assertSame([91000032], $graph[91000031]);
    }

    private function createGate(
        int $ownerAllianceId,
        int $sourceSystemId,
        int $destinationSystemId,
        bool $active = true,
        ?\DateTimeImmutable $lastSeenAt = null,
    ): void {
        $gate = (new AnsiblexJumpGate())
            ->setStructureId(self::$nextStructureId++)
            ->setName('Scoped Bridge')
            ->setSourceSolarSystemId($sourceSystemId)
            ->setSourceSolarSystemName('Source')
            ->setDestinationSolarSystemId($destinationSystemId)
            ->setDestinationSolarSystemName('Destination')
            ->setOwnerAllianceId($ownerAllianceId)
            ->setIsActive($active)
            ->setLastSeenAt($lastSeenAt ?? new \DateTimeImmutable('-1 hour'));
        $this->em->persist($gate);
    }

    private function createActiveGate(\DateTimeImmutable $lastSeenAt): int
    {
        $structureId = self::$nextStructureId++;
        $gate = (new AnsiblexJumpGate())
            ->setStructureId($structureId)
            ->setName('1DQ1-A » 8QT-H4 - Test Bridge')
            // Une seule porte par paire (source, destination) : contrainte unique.
            ->setSourceSolarSystemId($structureId % 1_000_000)
            ->setSourceSolarSystemName('1DQ1-A')
            ->setDestinationSolarSystemId(30004712)
            ->setDestinationSolarSystemName('8QT-H4')
            ->setIsActive(true)
            ->setLastSeenAt($lastSeenAt);
        $this->em->persist($gate);

        return $structureId;
    }

    /**
     * @param list<int> $structureIds
     *
     * @return array<int, bool>
     */
    private function activeFlagsByStructureId(array $structureIds): array
    {
        $this->em->clear();
        $activeFlags = [];
        foreach ($structureIds as $structureId) {
            $gate = $this->repository->find($structureId);
            self::assertNotNull($gate);
            $activeFlags[$structureId] = $gate->isActive();
        }

        return $activeFlags;
    }
}
