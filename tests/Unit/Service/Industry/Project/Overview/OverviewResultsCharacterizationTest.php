<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Overview;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\StructureAccessStatus;
use App\Service\Industry\Project\Action\UserActionReader;
use App\State\Provider\Industry\Project\ProjectOverviewCollectionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectOverviewCollectionProvider::class)]
#[CoversClass(UserActionReader::class)]
#[Group('issue-1542')]
#[Group('issue-1543')]
final class OverviewResultsCharacterizationTest extends TestCase
{
    use BuildsOverviewReadGraph;

    private const string JITA = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';

    private User $owner;
    private User $pilotB;
    private User $pilotC;
    private User $pilotD;
    private IndustryProject $firstBatch;
    private IndustryProject $secondBatch;

    protected function setUp(): void
    {
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $this->owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $this->pilotB = $this->pilotWorldNamed('Pilot B', self::CORPORATION_ID);
        $this->pilotC = $this->pilotWorldNamed('Pilot C', self::CORPORATION_ID);
        $this->pilotD = $this->pilotWorldNamed('Pilot D', self::CORPORATION_ID);
        $members = [$this->pilotB, $this->pilotC, $this->pilotD];
        $this->worldProject($this->owner, 'Draft batch', $members, ProjectStatus::Draft);
        $this->firstBatch = $this->worldProject($this->owner, 'Batch 1', $members, ProjectStatus::InProgress, 1, 500, 900);
        $this->secondBatch = $this->worldProject($this->owner, 'Batch 2', $members, ProjectStatus::InProgress, 2, 800, 300);
        $this->worldProject($this->owner, 'Completed batch', $members, ProjectStatus::Completed);

        $firstLines = $this->firstBatch->getBomItems()->toArray();
        $secondLines = $this->secondBatch->getBomItems()->toArray();
        $this->reserveInWorld($firstLines[0], $this->pilotC, 60);
        $this->reserveInWorld($firstLines[1], $this->pilotD, 25);
        $this->reserveInWorld($secondLines[2], $this->pilotB, 2);
        $this->accessRowInWorld($this->pilotB->getCharacters()->first(), StructureAccessStatus::Granted);
        foreach ($this->pilotC->getCharacters() as $character) {
            $this->accessRowInWorld($character, StructureAccessStatus::Denied);
        }
        $this->buildReadGraph($this->owner);
    }

    public function testOverviewKeepsTheFlowAndTheAwaitedParticipantsOfEachProject(): void
    {
        $inProduction = static fn (int $inProduction): array => ['toBring' => 0, 'onSite' => 0, 'inProduction' => $inProduction, 'out' => 0, 'done' => 0];

        $overview = $this->overviewSummaryOf($this->overviewOf());

        self::assertSame(
            [
                [null, 0, 'not_started', []],
                [
                    $inProduction(1),
                    2,
                    null,
                    [
                        ['name' => 'Pilot A', 'mine' => true, 'count' => 3],
                        ['name' => 'Pilot B', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot D', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot C', 'mine' => false, 'count' => 2],
                    ],
                ],
                [
                    $inProduction(2),
                    3,
                    null,
                    [
                        ['name' => 'Pilot A', 'mine' => true, 'count' => 3],
                        ['name' => 'Pilot B', 'mine' => false, 'count' => 4],
                        ['name' => 'Pilot D', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot C', 'mine' => false, 'count' => 2],
                    ],
                ],
                [null, 0, 'completed', []],
            ],
            $overview,
        );
    }

    public function testPlanThatCannotBeComputedKeepsTheFlowUnknownAndTheAwaitedParticipants(): void
    {
        $this->planFails = true;
        $this->buildReadGraph($this->owner);

        $overview = $this->overviewSummaryOf($this->overviewOf());

        self::assertSame(
            [
                [null, 0, 'not_started', []],
                [
                    null,
                    0,
                    'plan_unavailable',
                    [
                        ['name' => 'Pilot A', 'mine' => true, 'count' => 3],
                        ['name' => 'Pilot B', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot D', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot C', 'mine' => false, 'count' => 2],
                    ],
                ],
                [
                    null,
                    0,
                    'plan_unavailable',
                    [
                        ['name' => 'Pilot A', 'mine' => true, 'count' => 3],
                        ['name' => 'Pilot B', 'mine' => false, 'count' => 4],
                        ['name' => 'Pilot D', 'mine' => false, 'count' => 3],
                        ['name' => 'Pilot C', 'mine' => false, 'count' => 2],
                    ],
                ],
                [null, 0, 'completed', []],
            ],
            $overview,
        );
    }

    public function testActionsOfTheOwnerHideTheJobLineReservedByAnotherParticipantAndNameTheReservationsOfTheOthers(): void
    {
        self::assertSame(
            [
                'Batch 1 | launch_job | Ishtar 0 | 2 | Azbel | access unknown | others none',
                'Batch 2 | launch_job | Ishtar 1 | 2 | Azbel | access unknown | others none',
                'Batch 1 | source_material | Pyerite | 835 | '.self::JITA.' | access none | others Pilot D 25',
                'Batch 1 | source_material | Tritanium | 270 | '.self::JITA.' | access none | others Pilot C 60',
                'Batch 2 | source_material | Pyerite | 260 | '.self::JITA.' | access none | others none',
                'Batch 2 | source_material | Tritanium | 580 | '.self::JITA.' | access none | others none',
            ],
            $this->placedActionsSummaryOf($this->owner),
        );
    }

    public function testActionsOfAParticipantGrantedTheStructureKeepTheJobLinesHeldByThatParticipant(): void
    {
        self::assertSame(
            [
                'Batch 1 | launch_job | Ishtar 0 | 2 | Azbel | access granted | others none',
                'Batch 2 | launch_job | Ishtar 0 | 2 | Azbel | access granted | others none',
                'Batch 2 | launch_job | Ishtar 1 | 2 | Azbel | access granted | others none',
                'Batch 1 | source_material | Pyerite | 835 | '.self::JITA.' | access none | others Pilot D 25',
                'Batch 1 | source_material | Tritanium | 270 | '.self::JITA.' | access none | others Pilot C 60',
                'Batch 2 | source_material | Pyerite | 260 | '.self::JITA.' | access none | others none',
                'Batch 2 | source_material | Tritanium | 580 | '.self::JITA.' | access none | others none',
            ],
            $this->placedActionsSummaryOf($this->pilotB),
        );
    }

    public function testActionsOfAParticipantDeniedTheStructureHaveNoJobToLaunchAndKeepTheirOwnReservation(): void
    {
        self::assertSame(
            [
                'Batch 1 | source_material | Pyerite | 835 | '.self::JITA.' | access none | others Pilot D 25',
                'Batch 1 | source_material | Tritanium | 330 | '.self::JITA.' | access none | others none',
                'Batch 2 | source_material | Pyerite | 260 | '.self::JITA.' | access none | others none',
                'Batch 2 | source_material | Tritanium | 580 | '.self::JITA.' | access none | others none',
            ],
            $this->placedActionsSummaryOf($this->pilotC),
        );
    }

    public function testActionsOfAParticipantWithoutProofOnTheStructureAreFlaggedUnknown(): void
    {
        self::assertSame(
            [
                'Batch 1 | launch_job | Ishtar 0 | 2 | Azbel | access unknown | others none',
                'Batch 2 | launch_job | Ishtar 1 | 2 | Azbel | access unknown | others none',
                'Batch 1 | source_material | Pyerite | 860 | '.self::JITA.' | access none | others none',
                'Batch 1 | source_material | Tritanium | 270 | '.self::JITA.' | access none | others Pilot C 60',
                'Batch 2 | source_material | Pyerite | 260 | '.self::JITA.' | access none | others none',
                'Batch 2 | source_material | Tritanium | 580 | '.self::JITA.' | access none | others none',
            ],
            $this->placedActionsSummaryOf($this->pilotD),
        );
    }

    public function testCountsOfTheSecondBatchFollowTheOrderOfTheParticipantsGiven(): void
    {
        $counts = $this->actionReader->countsOfProject($this->secondBatch, [$this->owner, $this->pilotB, $this->pilotC, $this->pilotD]);

        self::assertSame([3, 4, 2, 3], $counts);
        self::assertSame([3, 2, 4], $this->actionReader->countsOfProject($this->secondBatch, [$this->pilotD, $this->pilotC, $this->pilotB]));
    }

    public function testDraftAndCompletedProjectsReadNeitherAssetsNorPlanNorReservations(): void
    {
        $this->worldProjects = [];
        $draftOwner = $this->pilotWorldNamed('Pilot E', self::CORPORATION_ID);
        $this->worldProject($draftOwner, 'Draft batch', [$this->pilotB], ProjectStatus::Draft);
        $this->worldProject($draftOwner, 'Completed batch', [$this->pilotB], ProjectStatus::Completed);
        $this->buildReadGraph($draftOwner);

        $overview = $this->overviewSummaryOf($this->overviewOf());

        self::assertSame([[null, 0, 'not_started', []], [null, 0, 'completed', []]], $overview);
        self::assertSame(['assets' => 0, 'plans' => 0, 'reservations' => 0, 'planStructureConfigs' => 0], $this->reads);
        self::assertSame(0, $this->accessQueryCount);
    }

    public function testSecondRequestStartsFromAnEmptyMemoryAndSeesTheStockThatChangedMeanwhile(): void
    {
        $before = $this->placedActionsSummaryOf($this->pilotC);
        $this->replaceStockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 20, self::PYERITE_TYPE_ID => 40]);

        $after = $this->placedActionsSummaryOf($this->pilotC);

        self::assertSame('Batch 1 | source_material | Tritanium | 330 | '.self::JITA.' | access none | others none', $before[1]);
        self::assertSame('Batch 1 | source_material | Tritanium | 400 | '.self::JITA.' | access none | others none', $after[1]);
    }
}
