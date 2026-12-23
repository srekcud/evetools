<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Repository\CachedIndustryJobRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(CachedIndustryJobRepository::class)]
#[Group('issue-1543')]
final class CachedIndustryJobRepositoryLatestEndDatesTest extends IntegrationTestCase
{
    private const int FIRST_STRUCTURE_ID = 1_040_000_001_000;
    private const int SECOND_STRUCTURE_ID = 1_040_000_002_000;
    private const int THIRD_STRUCTURE_ID = 1_040_000_003_000;
    private const string DATE_FORMAT = 'Y-m-d H:i:s';

    private CachedIndustryJobRepository $repository;
    private int $nextJobId = 541_300_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(CachedIndustryJobRepository::class);
    }

    public function testLatestEndDateIsReturnedByCharacterAndByStructure(): void
    {
        $firstPilot = $this->createCharacter(null, 'Pilot A');
        $secondPilot = $this->createCharacter(null, 'Pilot B');
        $this->createJobEndingAt($firstPilot, self::FIRST_STRUCTURE_ID, '2026-03-02 08:00:00');
        $this->createJobEndingAt($firstPilot, self::SECOND_STRUCTURE_ID, '2026-03-05 21:30:00');
        $this->createJobEndingAt($secondPilot, self::FIRST_STRUCTURE_ID, '2026-03-10 06:15:00');
        $this->flushAndClear();

        $endDates = $this->repository->latestEndDatesByCharacterAndStructure([$this->reload($firstPilot), $this->reload($secondPilot)]);

        self::assertSame(
            [
                $firstPilot->getId()->toRfc4122() => [self::FIRST_STRUCTURE_ID => '2026-03-02 08:00:00', self::SECOND_STRUCTURE_ID => '2026-03-05 21:30:00'],
                $secondPilot->getId()->toRfc4122() => [self::FIRST_STRUCTURE_ID => '2026-03-10 06:15:00'],
            ],
            $this->formatted($endDates),
        );
    }

    public function testOlderJobAtTheSameStructureIsIgnoredInFavourOfTheLatestOne(): void
    {
        $pilot = $this->createCharacter(null, 'Pilot A');
        $this->createJobEndingAt($pilot, self::FIRST_STRUCTURE_ID, '2026-03-01 12:00:00');
        $this->createJobEndingAt($pilot, self::FIRST_STRUCTURE_ID, '2026-03-04 09:45:00');
        $this->createJobEndingAt($pilot, self::FIRST_STRUCTURE_ID, '2026-03-03 23:59:59');
        $this->flushAndClear();

        $endDates = $this->repository->latestEndDatesByCharacterAndStructure([$this->reload($pilot)]);

        self::assertSame([$pilot->getId()->toRfc4122() => [self::FIRST_STRUCTURE_ID => '2026-03-04 09:45:00']], $this->formatted($endDates));
    }

    public function testCharactersOutsideTheListAreIgnored(): void
    {
        $listed = $this->createCharacter(null, 'Pilot A');
        $unlisted = $this->createCharacter(null, 'Pilot B');
        $this->createJobEndingAt($listed, self::FIRST_STRUCTURE_ID, '2026-03-02 08:00:00');
        $this->createJobEndingAt($unlisted, self::FIRST_STRUCTURE_ID, '2026-03-20 08:00:00');
        $this->createJobEndingAt($unlisted, self::THIRD_STRUCTURE_ID, '2026-03-21 08:00:00');
        $this->flushAndClear();

        $endDates = $this->repository->latestEndDatesByCharacterAndStructure([$this->reload($listed)]);

        self::assertSame([$listed->getId()->toRfc4122() => [self::FIRST_STRUCTURE_ID => '2026-03-02 08:00:00']], $this->formatted($endDates));
    }

    public function testJobWithoutStationIsIgnored(): void
    {
        $pilot = $this->createCharacter(null, 'Pilot A');
        $this->createJobEndingAt($pilot, null, '2026-03-02 08:00:00');
        $this->flushAndClear();

        self::assertSame([], $this->repository->latestEndDatesByCharacterAndStructure([$this->reload($pilot)]));
    }

    public function testCharacterWithoutJobHasNoEntry(): void
    {
        $withJob = $this->createCharacter(null, 'Pilot A');
        $idle = $this->createCharacter(null, 'Pilot B');
        $this->createJobEndingAt($withJob, self::FIRST_STRUCTURE_ID, '2026-03-02 08:00:00');
        $this->flushAndClear();

        $endDates = $this->repository->latestEndDatesByCharacterAndStructure([$this->reload($withJob), $this->reload($idle)]);

        self::assertSame([$withJob->getId()->toRfc4122()], array_keys($endDates));
    }

    public function testNoCharacterGivesNoEndDate(): void
    {
        $pilot = $this->createCharacter(null, 'Pilot A');
        $this->createJobEndingAt($pilot, self::FIRST_STRUCTURE_ID, '2026-03-02 08:00:00');
        $this->flushAndClear();

        self::assertSame([], $this->repository->latestEndDatesByCharacterAndStructure([]));
    }

    private function createJobEndingAt(Character $character, ?int $stationId, string $endDate): void
    {
        $end = new \DateTimeImmutable($endDate);
        $this->em->persist(
            (new CachedIndustryJob())
                ->setCharacter($character)
                ->setJobId($this->nextJobId++)
                ->setActivityId(1)
                ->setBlueprintTypeId(1_000_001)
                ->setProductTypeId(1_000_002)
                ->setRuns(1)
                ->setCost(1_000.0)
                ->setStatus('delivered')
                ->setStationId($stationId)
                ->setStartDate($end->modify('-1 day'))
                ->setEndDate($end),
        );
    }

    private function reload(Character $character): Character
    {
        return $this->em->getReference(Character::class, $character->getId());
    }

    private function formatted(array $endDatesByCharacterAndStructure): array
    {
        $formatted = [];
        foreach ($endDatesByCharacterAndStructure as $characterId => $endDatesByStructure) {
            ksort($endDatesByStructure);
            $formatted[$characterId] = array_map(static fn (\DateTimeImmutable $endDate): string => $endDate->format(self::DATE_FORMAT), $endDatesByStructure);
        }
        ksort($formatted);

        return $formatted;
    }
}
