<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Overview;

use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Service\Industry\Project\Action\UserActionReader;
use App\State\Provider\Industry\Project\ProjectOverviewCollectionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectOverviewCollectionProvider::class)]
#[CoversClass(UserActionReader::class)]
#[Group('issue-1542')]
#[Group('issue-1543')]
final class OverviewReadCountsTest extends TestCase
{
    use BuildsOverviewReadGraph;

    private const int PROJECT_COUNT = 3;

    public function testThreeProjectsOfTheSameOwnerReadTheCorporationAssetsOnceWhateverTheNumberOfParticipants(): void
    {
        $withTwoParticipants = $this->readCountsOfTheOverview(2);
        $withFiveParticipants = $this->readCountsOfTheOverview(5);

        self::assertSame(1, $withTwoParticipants['assets']);
        self::assertSame(1, $withFiveParticipants['assets']);
    }

    public function testThreeProjectsOfTheSameOwnerReadEachPlanOnceWhateverTheNumberOfParticipants(): void
    {
        $withTwoParticipants = $this->readCountsOfTheOverview(2);
        $withFiveParticipants = $this->readCountsOfTheOverview(5);

        self::assertSame(self::PROJECT_COUNT, $withTwoParticipants['plans']);
        self::assertSame(self::PROJECT_COUNT, $withFiveParticipants['plans']);
    }

    public function testThreeProjectsReadTheReservationsOnceEachWhateverTheNumberOfParticipants(): void
    {
        $withTwoParticipants = $this->readCountsOfTheOverview(2);
        $withFiveParticipants = $this->readCountsOfTheOverview(5);

        self::assertSame(self::PROJECT_COUNT, $withTwoParticipants['reservations']);
        self::assertSame(self::PROJECT_COUNT, $withFiveParticipants['reservations']);
    }

    public function testThreeProjectsReadTheStructureConfigurationsOfTheOwnerAndTheStationOfJitaOnceWhateverTheNumberOfParticipants(): void
    {
        $withTwoParticipants = $this->readCountsOfTheOverview(2);
        $withFiveParticipants = $this->readCountsOfTheOverview(5);

        self::assertSame([1, 1], [$withTwoParticipants['structureConfigsOfTheOwner'], $withTwoParticipants['jitaStation']]);
        self::assertSame([1, 1], [$withFiveParticipants['structureConfigsOfTheOwner'], $withFiveParticipants['jitaStation']]);
    }

    public function testStructureAccessCostsTwoQueriesForEachParticipantWhateverTheNumberOfProjects(): void
    {
        $withTwoParticipants = $this->readCountsOfTheOverview(2);
        $withFiveParticipants = $this->readCountsOfTheOverview(5);

        self::assertSame(4, $withTwoParticipants['accessQueries']);
        self::assertSame(10, $withFiveParticipants['accessQueries']);
    }

    public function testCountsOfOneProjectReadTheAssetsThePlanAndTheReservationsOnceForFiveParticipants(): void
    {
        $users = $this->prepareOneProjectOfParticipants(5);

        $this->actionReader->countsOfProject($this->worldProjects[0], $users);

        self::assertSame(
            ['assets' => 1, 'plans' => 1, 'reservations' => 1, 'structureConfigsOfTheOwner' => 1, 'jitaStation' => 1, 'accessQueries' => 10],
            $this->readCounts(),
        );
    }

    public function testActionsOfOneUserOnThreeProjectsReadTheAssetsAndTheConfigurationsOnceAndThePlanOncePerProject(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        for ($index = 1; $index <= self::PROJECT_COUNT; ++$index) {
            $this->worldProject($owner, 'Batch '.$index, []);
        }
        $this->buildReadGraph($owner);

        $this->actionReader->ofUser($owner);

        self::assertSame(
            ['assets' => 1, 'plans' => 3, 'reservations' => 3, 'structureConfigsOfTheOwner' => 1, 'jitaStation' => 1, 'accessQueries' => 2],
            $this->readCounts(),
        );
    }

    public function testTwelveJobLinesInAStructureForOneParticipantOfThreeCharactersCostTwoAccessQueries(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $this->worldProject($owner, 'Batch 1', [], ProjectStatus::InProgress, 12);
        $this->buildReadGraph($owner);

        $actions = $this->actionReader->ofUser($owner);

        self::assertCount(14, $actions);
        self::assertSame(2, $this->accessQueryCount);
        self::assertSame(1, $this->placeReads['structureConfigs']);
    }

    public function testTenLinesBoughtInJitaForFourParticipantsReadTheStationOfJitaOnce(): void
    {
        $users = $this->prepareOneProjectOfParticipants(4, extraMaterialLineCount: 8);

        $counts = $this->actionReader->countsOfProject($this->worldProjects[0], $users);

        self::assertSame([11, 11, 11, 11], $counts);
        self::assertSame(1, $this->placeReads['jitaStation']);
    }

    public function testPlanThatCannotBeComputedIsReadOnceAndRememberedAsUnknownForThreeParticipants(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $this->worldProject($owner, 'Batch 1', [$this->pilotWorldNamed('Pilot B', self::CORPORATION_ID), $this->pilotWorldNamed('Pilot C', self::CORPORATION_ID)]);
        $this->planFails = true;
        $this->buildReadGraph($owner);

        $overview = $this->overviewOf();

        self::assertSame(1, $this->reads['plans']);
        self::assertNull($overview[0]->flow);
        self::assertSame('plan_unavailable', $overview[0]->flowReason);
    }

    public function testTwoOwnersOfTheSameCorporationEachReadTheAssetsForThemselves(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $pilotA = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $pilotB = $this->pilotWorldNamed('Pilot B', self::CORPORATION_ID);
        $this->worldProject($pilotA, 'Batch of A', [$pilotB]);
        $this->worldProject($pilotB, 'Batch of B', [$pilotA]);
        $this->buildReadGraph($pilotA);

        $this->overviewOf();

        self::assertSame(2, $this->reads['assets']);
    }

    public function testTwoOwnersOfTwoCorporationsEachReadTheAssetsOfTheirCorporation(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $this->stockOfCorporation(self::OTHER_CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 700, self::PYERITE_TYPE_ID => 15]);
        $pilotA = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $pilotB = $this->pilotWorldNamed('Pilot B', self::OTHER_CORPORATION_ID);
        $this->worldProject($pilotA, 'Batch of A', [$pilotB]);
        $this->worldProject($pilotB, 'Batch of B', [$pilotA]);
        $this->buildReadGraph($pilotA);

        $this->overviewOf();

        self::assertSame(2, $this->reads['assets']);
    }

    public function testOutsideAnyScopeTwoReadsOfTheVisibleAssetsAreTwoReadsAndTheSecondSeesTheNewStock(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $this->buildReadGraph($owner);

        $first = $this->assetsFinder->findVisibleAssets(self::CORPORATION_ID, null, $owner);
        $this->replaceStockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 20, self::PYERITE_TYPE_ID => 40]);
        $second = $this->assetsFinder->findVisibleAssets(self::CORPORATION_ID, null, $owner);

        self::assertSame(2, $this->reads['assets']);
        self::assertSame([120, 20], [$this->tritaniumQuantityOf($first), $this->tritaniumQuantityOf($second)]);
    }

    public function testOutsideAnyScopeTwoLoadsOfTheJobMaterialNeedsAreTwoReadsOfThePlan(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $project = $this->worldProject($owner, 'Batch 1', []);
        $this->buildReadGraph($owner);
        $jobLines = array_values(array_filter($project->getBomItems()->toArray(), static fn ($line): bool => $line->isJob()));
        $jobLineId = $jobLines[0]->getId()->toRfc4122();

        $first = $this->needsLoader->load($project, $jobLines);
        $this->planFails = true;
        $second = $this->needsLoader->load($project, $jobLines);

        self::assertSame(2, $this->reads['plans']);
        self::assertSame([$jobLineId => [self::TRITANIUM_TYPE_ID => self::ISHTAR_TRITANIUM_NEED]], $first);
        self::assertNull($second);
    }

    private function readCountsOfTheOverview(int $participantCount): array
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $members = [];
        for ($index = 1; $index < $participantCount; ++$index) {
            $members[] = $this->pilotWorldNamed('Pilot '.chr(ord('A') + $index), self::CORPORATION_ID);
        }
        for ($index = 1; $index <= self::PROJECT_COUNT; ++$index) {
            $this->worldProject($owner, 'Batch '.$index, $members, ProjectStatus::InProgress, 1, 500 + $index, 900 + $index);
        }
        $this->buildReadGraph($owner);

        $this->overviewOf();

        return $this->readCounts();
    }

    private function prepareOneProjectOfParticipants(int $participantCount, int $extraMaterialLineCount = 0): array
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $members = [];
        for ($index = 1; $index < $participantCount; ++$index) {
            $members[] = $this->pilotWorldNamed('Pilot '.chr(ord('A') + $index), self::CORPORATION_ID);
        }
        $this->worldProject($owner, 'Batch 1', $members, ProjectStatus::InProgress, 1, 500, 900, $extraMaterialLineCount);
        $this->buildReadGraph($owner);

        return [$owner, ...$members];
    }

    private function tritaniumQuantityOf(array $assets): int
    {
        foreach ($assets as $asset) {
            if (self::TRITANIUM_TYPE_ID === $asset->getTypeId()) {
                return $asset->getQuantity();
            }
        }

        throw new \LogicException('The stock of the corporation always holds Tritanium.');
    }
}
