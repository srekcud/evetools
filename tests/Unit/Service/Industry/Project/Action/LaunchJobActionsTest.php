<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Repository\Sde\IndustryBlueprintRepository;
use App\Service\Industry\Project\Action\ActionPlace;
use App\Service\Industry\Project\Action\FreeJobSlots;
use App\Service\Industry\Project\Action\LaunchJobActions;
use App\Service\Industry\Project\Action\LaunchJobSplitter;
use App\Service\Industry\Project\Action\NoFreeJobSlots;
use App\Service\Industry\Project\Action\PlacedAction;
use App\Service\Industry\Project\Action\PlacedActionCode;
use App\Service\Industry\Project\Action\ProjectLineReservations;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStock;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StartedJobConsumption;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Industry\Project\StockNettedLines;
use App\Service\Industry\Project\StructureAccess\MemberStructureAccess;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Service\Industry\Project\BuildsStockNettingPlans;
use App\Tests\Unit\Service\Industry\Project\InMemoryFreeJobSlots;
use App\Tests\Unit\Service\Industry\Project\StructureAccess\BuildsStructureAccess;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(LaunchJobActions::class)]
#[Group('issue-1300')]
#[Group('issue-1336')]
final class LaunchJobActionsTest extends TestCase
{
    use BuildsActionPlaces;
    use BuildsLineReservations;
    use BuildsStockNettingPlans;
    use BuildsStructureAccess;
    use BuildsWorkshopProjects;

    private const int COMPONENT_TYPE_ID = 11_540;
    private const int RAM_TYPE_ID = 11_478;
    private const int ISHTAR_TYPE_ID = 12_005;
    private const int DRAKE_TYPE_ID = 24_698;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int CRYSTALLITE_ALLOY_TYPE_ID = 16_670;
    private const int SYLRAMIC_FIBERS_TYPE_ID = 16_678;

    private ?IndustryProjectLineReservationRepository $reservations = null;

    public function testJobLineWithRunsStillToLaunchIsAnActionWithTheRemainingRunsAtTheStationOfItsStep(): void
    {
        $owner = new User();
        $azbel = $this->azbelConfig();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $component = $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 8, 8, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());
        $this->matchedRunsOn($component, 3);
        $this->materialOf($project, self::TRITANIUM_TYPE_ID, 'Tritanium', 500, 0);

        $actions = $this->launchJobActions($owner, [$azbel])->actionsOf($project, $owner);

        self::assertEquals(
            [
                new PlacedAction(
                    $project->getId()->toRfc4122(),
                    'Ishtar batch',
                    PlacedActionCode::LaunchJob,
                    $component->getId()->toRfc4122(),
                    self::COMPONENT_TYPE_ID,
                    'Composant X',
                    5,
                    ActionPlace::station(self::AZBEL_LOCATION_ID, self::AZBEL_NAME, self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME),
                    StructureAccessStatus::Unknown,
                ),
            ],
            $actions,
        );
    }

    #[Group('issue-1737')]
    public function testRemainingRunsAboveTheMaxRunsOfTheFormulaAreProposedAsJobsUnderTheMax(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 693, 693, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 544]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::CRYSTALLITE_ALLOY_TYPE_ID, 693]], $this->codesWithTypeIdsAndQuantities($actions));
        self::assertSame([['characterName' => null, 'runs' => 347, 'count' => 1], ['characterName' => null, 'runs' => 346, 'count' => 1]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testJobsOfTheSameRunsAreGroupedWithTheirCount(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 1_200, 1_200, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 400]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([['characterName' => null, 'runs' => 400, 'count' => 3]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testRunsAlreadyCountedByLinkedJobsAreTakenOffBeforeTheSplit(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $line = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 900, 900, 0)->setActivityType('reaction');
        $this->matchedRunsOn($line, 100);
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 400]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::CRYSTALLITE_ALLOY_TYPE_ID, 800]], $this->codesWithTypeIdsAndQuantities($actions));
        self::assertSame([['characterName' => null, 'runs' => 400, 'count' => 2]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testRunsAreSpreadOverTheFreeReactionSlotsOfTheEngagedCharacters(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 693, 693, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 544]);
        $slots = new InMemoryFreeJobSlots(['Alpha' => 9], ['Alpha' => 2, 'Bravo' => 4]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog, $slots)->actionsOf($project, $owner);

        self::assertSame(
            [
                ['characterName' => 'Bravo', 'runs' => 116, 'count' => 3],
                ['characterName' => 'Bravo', 'runs' => 115, 'count' => 1],
                ['characterName' => 'Alpha', 'runs' => 115, 'count' => 2],
            ],
            $actions[0]->jobs,
        );
    }

    #[Group('issue-1737')]
    public function testManufacturingLineReadsTheFreeManufacturingSlotsNotTheReactionOnes(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ships', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 10, 10, 0)->setActivityType('manufacturing');
        $catalog = $this->blueprintsWithMaxRuns([self::ISHTAR_TYPE_ID => 20]);
        $slots = new InMemoryFreeJobSlots(['Alpha' => 2], ['Bravo' => 5]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog, $slots)->actionsOf($project, $owner);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 5, 'count' => 2]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testRunsAlreadyCountedAreTakenOffBeforeTheyAreSpreadOverTheSlots(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $line = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 700, 700, 0)->setActivityType('reaction');
        $this->matchedRunsOn($line, 100);
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 544]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog, new InMemoryFreeJobSlots([], ['Alpha' => 3]))->actionsOf($project, $owner);

        self::assertSame([['characterName' => 'Alpha', 'runs' => 200, 'count' => 3]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testRemainingRunsUnderTheMaxStayOneJob(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 120, 120, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 544]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([['characterName' => null, 'runs' => 120, 'count' => 1]], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testLineWithoutRecipeOrWithoutRunsHasNoJobSplit(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Mixed', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 693, 693, 0)->setActivityType('reaction');
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 2, 0);
        $catalog = $this->blueprintsWithMaxRuns([self::ISHTAR_TYPE_ID => 1]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([[], []], array_map(static fn (PlacedAction $action): array => $action->jobs, $actions));
    }

    #[Group('issue-1737')]
    public function testBlueprintJobLineHasNoJobSplit(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Copies', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'blueprint', 30, 30, 0)->setActivityType('copy');
        $catalog = $this->blueprintsWithMaxRuns([self::ISHTAR_TYPE_ID => 10]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertSame([[]], array_map(static fn (PlacedAction $action): array => $action->jobs, $actions));
    }

    public function testJobLineWithoutRunCountStaysAnActionWithAnUnknownQuantity(): void
    {
        $owner = new User();
        $azbel = $this->azbelConfig();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 2, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());

        $actions = $this->launchJobActions($owner, [$azbel])->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::ISHTAR_TYPE_ID, null]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    public function testRunsCountedByActiveJobsAreNotToLaunchAgain(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $this->matchedRunsOn($this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 8, 8, 0), 2);
        $partlyLaunched = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->matchedRunsOn($partlyLaunched, 4);
        $this->matchedRunsOn($partlyLaunched, 3);
        $fullyLaunched = $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 6, 6, 0);
        $this->matchedRunsOn($fullyLaunched, 6);

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        self::assertEqualsCanonicalizing(
            [[PlacedActionCode::LaunchJob, self::COMPONENT_TYPE_ID, 6], [PlacedActionCode::LaunchJob, self::RAM_TYPE_ID, 2]],
            $this->codesWithTypeIdsAndQuantities($actions),
        );
    }

    public function testJobLineWhoseRunsAreAllDeliveredIsNotToLaunchAgain(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $line = $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 4, 4, 0);
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(612_336_001)->setRuns(4)->setStatus('delivered'));

        self::assertSame([], $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    public function testJobLineWithoutPlannedStructureStaysAnActionAtAnUnresolvedStation(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 3, 3, 0);

        $actions = $this->launchJobActions($owner, [$this->azbelConfig()])->actionsOf($project, $owner);

        self::assertCount(1, $actions);
        self::assertEquals(ActionPlace::unknown(ActionPlace::UNKNOWN_STATION_UNRESOLVED), $actions[0]->place);
        self::assertNull($actions[0]->access);
    }

    public function testStepStationIsReadFromTheConfigurationsOfTheOwnerNotOfTheReader(): void
    {
        $owner = $this->pilot();
        $reader = new User();
        $azbel = $this->azbelConfig();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 3, 3, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());

        $actions = $this->launchJobActions($owner, [$azbel])->actionsOf($project, $reader);

        self::assertSame(self::AZBEL_LOCATION_ID, $actions[0]->place->locationId);
    }

    #[DataProvider('statusesWithTheirActionCount')]
    public function testOnlyInProgressProjectsAskToLaunchJobs(ProjectStatus $status, int $expectedActionCount): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Sabre batch', $status, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 2, 2, 0);

        self::assertCount($expectedActionCount, $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    public static function statusesWithTheirActionCount(): iterable
    {
        yield 'draft' => [ProjectStatus::Draft, 0];
        yield 'published' => [ProjectStatus::Published, 0];
        yield 'in progress' => [ProjectStatus::InProgress, 1];
        yield 'selling' => [ProjectStatus::Selling, 0];
        yield 'completed' => [ProjectStatus::Completed, 0];
    }

    #[DataProvider('storedProofsWithTheOfferedAccess')]
    public function testStepInAStructureIsOfferedUnlessTheReaderIsDeniedThere(?StructureAccessStatus $storedStatus, ?StructureAccessStatus $expectedAccess): void
    {
        $character = $this->characterOf();
        $reader = $this->pilotOf($character);
        $azbel = $this->azbelConfig();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $component = $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 8, 8, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());
        $this->matchedRunsOn($component, 3);
        $rows = null === $storedStatus ? [] : [$this->accessRowOf($character, self::AZBEL_LOCATION_ID, $storedStatus, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00')];

        $actions = $this->launchJobActions($reader, [$azbel], $this->memberAccessHolding($rows))->actionsOf($project, $reader);

        self::assertEquals(
            null === $expectedAccess ? [] : [
                new PlacedAction(
                    $project->getId()->toRfc4122(),
                    'Ishtar batch',
                    PlacedActionCode::LaunchJob,
                    $component->getId()->toRfc4122(),
                    self::COMPONENT_TYPE_ID,
                    'Composant X',
                    5,
                    ActionPlace::station(self::AZBEL_LOCATION_ID, self::AZBEL_NAME, self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME),
                    $expectedAccess,
                ),
            ],
            $actions,
        );
    }

    public static function storedProofsWithTheOfferedAccess(): iterable
    {
        yield 'denied reader gets no action' => [StructureAccessStatus::Denied, null];
        yield 'reader without proof gets the action flagged unknown' => [null, StructureAccessStatus::Unknown];
        yield 'granted reader gets the action flagged granted' => [StructureAccessStatus::Granted, StructureAccessStatus::Granted];
    }

    public function testStepInANpcStationCarriesNoAccess(): void
    {
        $reader = $this->pilotOf($this->characterOf());
        $jitaFortizar = $this->azbelConfig(self::JITA_FORTIZAR_STATION_ID);
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 8, 8, 0)->setPlannedStructureId($jitaFortizar->getId()->toRfc4122());

        $actions = $this->launchJobActions($reader, [$jitaFortizar])->actionsOf($project, $reader);

        self::assertCount(1, $actions);
        self::assertSame(self::JITA_FORTIZAR_STATION_ID, $actions[0]->place->locationId);
        self::assertNull($actions[0]->access);
    }

    public function testJobLineReservedByAnotherMemberIsNoActionForAViewerWithoutReservation(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->reservations = $this->reservationsHolding($this->reservationOf($ram, $this->reserverNamed('Mira Kessel'), 3));

        self::assertSame([], $this->launchJobActions($viewer, [])->actionsOf($project, $viewer));
    }

    public function testViewerWhoReservedTheJobLineKeepsTheActionWithTheSameRemainingRuns(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->matchedRunsOn($ram, 4);
        $this->reservations = $this->reservationsHolding($this->reservationOf($ram, $viewer, 3));

        $actions = $this->launchJobActions($viewer, [])->actionsOf($project, $viewer);

        self::assertSame([[PlacedActionCode::LaunchJob, self::RAM_TYPE_ID, 5]], $this->codesWithTypeIdsAndQuantities($actions));
        self::assertSame([], $actions[0]->reservedByOthers);
    }

    public function testViewerWhoReservedTheJobLineKeepsTheActionAndSeesTheOtherReservationsInOrder(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->reservations = $this->reservationsHolding(
            $this->reservationOf($ram, $this->reserverNamed('Mira Kessel'), 3),
            $this->reservationOf($ram, $viewer, 2),
            $this->reservationOf($ram, $this->reserverNamed('Torin Vael'), 4),
        );

        $actions = $this->launchJobActions($viewer, [])->actionsOf($project, $viewer);

        self::assertSame([[PlacedActionCode::LaunchJob, self::RAM_TYPE_ID, 9]], $this->codesWithTypeIdsAndQuantities($actions));
        self::assertSame([['characterName' => 'Mira Kessel', 'quantity' => 3], ['characterName' => 'Torin Vael', 'quantity' => 4]], $actions[0]->reservedByOthers);
    }

    public function testJobLineReservedByAMemberWithoutUserIsNoActionForAViewerWithoutReservation(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->reservations = $this->reservationsHolding($this->reservationOf($ram, null, 3));

        self::assertSame([], $this->launchJobActions($viewer, [])->actionsOf($project, $viewer));
    }

    public function testReservationOfAnotherJobLineDoesNotHideTheOtherJobLines(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 6, 6, 0);
        $this->reservations = $this->reservationsHolding($this->reservationOf($ram, $this->reserverNamed('Mira Kessel'), 3));

        $actions = $this->launchJobActions($viewer, [])->actionsOf($project, $viewer);

        self::assertSame([[PlacedActionCode::LaunchJob, self::COMPONENT_TYPE_ID, 6]], $this->codesWithTypeIdsAndQuantities($actions));
        self::assertSame([], $actions[0]->reservedByOthers);
    }

    public function testJobLineWithoutRunCountFollowsTheSameReservationRules(): void
    {
        $reserver = $this->reserverNamed('Mira Kessel');
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ishtar = $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 2, 0);
        $this->reservations = $this->reservationsHolding($this->reservationOf($ishtar, $reserver, 1));

        self::assertSame([], $this->launchJobActions($viewer, [])->actionsOf($project, $viewer));
        self::assertSame([[PlacedActionCode::LaunchJob, self::ISHTAR_TYPE_ID, null]], $this->codesWithTypeIdsAndQuantities($this->launchJobActions($reserver, [])->actionsOf($project, $reserver)));
    }

    public function testReservationsAreReadOnceForTheWholeProject(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0);
        $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 6, 6, 0);
        $reservations = $this->createMock(IndustryProjectLineReservationRepository::class);
        $reservations->expects(self::once())->method('findByProject')->with($project)->willReturn([]);
        $this->reservations = $reservations;

        self::assertCount(2, $this->launchJobActions($viewer, [])->actionsOf($project, $viewer));
    }

    public function testReservationsAreNotReadWhenTheProjectIsNotInProgress(): void
    {
        $viewer = $this->pilot();
        $project = $this->workshopProject('Sabre batch', ProjectStatus::Published, $this->pilot());
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 2, 2, 0);
        $reservations = $this->createMock(IndustryProjectLineReservationRepository::class);
        $reservations->expects(self::never())->method('findByProject');
        $this->reservations = $reservations;

        self::assertSame([], $this->launchJobActions($viewer, [])->actionsOf($project, $viewer));
    }

    #[Group('issue-1543')]
    public function testEachParticipantOfTheSameProjectGetsItsOwnAccessAndItsOwnViewOfTheReservationsOfTheOthers(): void
    {
        $granted = $this->characterOf();
        $denied = $this->characterOf();
        $undecided = $this->characterOf();
        $grantedPilot = $this->pilotOf($granted);
        $deniedPilot = $this->pilotOf($denied);
        $undecidedPilot = $this->pilotOf($undecided);
        $azbel = $this->azbelConfig();
        $fortizar = $this->azbelConfig(self::JITA_FORTIZAR_STATION_ID)->setName('Fortizar');
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $this->pilot());
        $ram = $this->jobOf($project, self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 'component', 9, 9, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());
        $drake = $this->jobOf($project, self::DRAKE_TYPE_ID, 'Drake', 'final', 3, 3, 0)->setPlannedStructureId($azbel->getId()->toRfc4122());
        $component = $this->jobOf($project, self::COMPONENT_TYPE_ID, 'Composant X', 'component', 6, 6, 0)->setPlannedStructureId($fortizar->getId()->toRfc4122());
        $ishtar = $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 2, 2, 0);
        $this->matchedRunsOn($component, 1);
        $reserver = $this->reserverNamed('Mira Kessel');
        $this->reservations = $this->reservationsHolding(
            $this->reservationOf($ram, $reserver, 4),
            $this->reservationOf($ram, $grantedPilot, 2),
        );
        $rows = [
            $this->accessRowOf($granted, self::AZBEL_LOCATION_ID, StructureAccessStatus::Granted, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00'),
            $this->accessRowOf($denied, self::AZBEL_LOCATION_ID, StructureAccessStatus::Denied, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00'),
        ];
        $launchJobActions = $this->launchJobActions($grantedPilot, [$azbel, $fortizar], $this->memberAccessHolding($rows));
        $azbelPlace = ActionPlace::station(self::AZBEL_LOCATION_ID, self::AZBEL_NAME, self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME);
        $fortizarPlace = ActionPlace::station(self::JITA_FORTIZAR_STATION_ID, 'Fortizar', self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME);
        $unresolvedPlace = ActionPlace::unknown(ActionPlace::UNKNOWN_STATION_UNRESOLVED);
        $projectId = $project->getId()->toRfc4122();
        $componentAction = new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $component->getId()->toRfc4122(), self::COMPONENT_TYPE_ID, 'Composant X', 5, $fortizarPlace, null);
        $ishtarAction = new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $ishtar->getId()->toRfc4122(), self::ISHTAR_TYPE_ID, 'Ishtar', 2, $unresolvedPlace, null);
        $drakeAction = static fn (StructureAccessStatus $access): PlacedAction => new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $drake->getId()->toRfc4122(), self::DRAKE_TYPE_ID, 'Drake', 3, $azbelPlace, $access);

        $grantedActions = $launchJobActions->actionsOf($project, $grantedPilot);
        $deniedActions = $launchJobActions->actionsOf($project, $deniedPilot);
        $undecidedActions = $launchJobActions->actionsOf($project, $undecidedPilot);

        self::assertEquals(
            [
                new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $ram->getId()->toRfc4122(), self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 9, $azbelPlace, StructureAccessStatus::Granted, [['characterName' => 'Mira Kessel', 'quantity' => 4]]),
                $drakeAction(StructureAccessStatus::Granted),
                $componentAction,
                $ishtarAction,
            ],
            $grantedActions,
        );
        self::assertEquals([$componentAction, $ishtarAction], $deniedActions);
        self::assertEquals([$drakeAction(StructureAccessStatus::Unknown), $componentAction, $ishtarAction], $undecidedActions);
    }

    #[Group('issue-1709')]
    public function testIntermediateCoveredByTheContainerIsNotToLaunchAndAPartlyCoveredOneLaunchesItsNetRunsLeft(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $covered = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 5, 1_000, 0)->setActivityType('reaction');
        $partlyCovered = $this->jobOf($project, self::SYLRAMIC_FIBERS_TYPE_ID, 'Sylramic Fibers', 'component', 4, 200, 0)->setActivityType('reaction');
        $this->matchedRunsOn($partlyCovered, 1);
        $grossPlan = self::planOf([
            self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_000, 0, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY_TYPE_ID, 5)]),
            self::SYLRAMIC_FIBERS_TYPE_ID => self::intermediateOf(200, 0, 50, [self::reactionJobOf(self::SYLRAMIC_FIBERS_TYPE_ID, 4)]),
        ], []);
        $nettedPlan = self::planOf([
            self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_000, 1_000, 200, []),
            self::SYLRAMIC_FIBERS_TYPE_ID => self::intermediateOf(200, 60, 50, [self::reactionJobOf(self::SYLRAMIC_FIBERS_TYPE_ID, 3)]),
        ], []);
        $containerFulfillment = $this->containerFulfillmentOf(
            new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY_TYPE_ID => 1_000, self::SYLRAMIC_FIBERS_TYPE_ID => 60]),
            StockNettedLines::of([$covered, $partlyCovered], $grossPlan, $nettedPlan),
        );

        $actions = $this->launchJobActions($owner, [], null, $containerFulfillment)->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::SYLRAMIC_FIBERS_TYPE_ID, 2]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1709')]
    public function testDeliveredRunsAboveTheNetRunsOfAReducedLineAreNoActionEvenBelowItsPersistedRuns(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $crystalliteAlloy = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 5, 1_000, 0)->setActivityType('reaction');
        $crystalliteAlloy->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_709_301)->setRuns(3)->setStatus('delivered'));
        $grossPlan = self::planOf([self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_000, 0, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY_TYPE_ID, 5)])], []);
        $nettedPlan = self::planOf([self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_000, 600, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY_TYPE_ID, 2)])], []);
        $containerFulfillment = $this->containerFulfillmentOf(
            new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY_TYPE_ID => 600]),
            StockNettedLines::of([$crystalliteAlloy], $grossPlan, $nettedPlan),
        );

        $actions = $this->launchJobActions($owner, [], null, $containerFulfillment)->actionsOf($project, $owner);

        self::assertSame([], $actions);
    }

    #[Group('issue-1709')]
    public function testLaunchedRunsAreAFloorOfTheNetRunsSoAFullyReducedPartlyLaunchedLineIsNoAction(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ishtar batch', ProjectStatus::InProgress, $owner);
        $crystalliteAlloy = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 6, 1_200, 0)->setActivityType('reaction');
        $this->matchedRunsOn($crystalliteAlloy, 4);
        $grossPlan = self::planOf([self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_200, 0, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY_TYPE_ID, 6)])], []);
        $nettedPlan = self::planOf([self::CRYSTALLITE_ALLOY_TYPE_ID => self::intermediateOf(1_200, 1_200, 200, [])], []);
        $containerFulfillment = $this->containerFulfillmentOf(
            new ProjectContainerStock(null, [self::CRYSTALLITE_ALLOY_TYPE_ID => 1_200]),
            StockNettedLines::of([$crystalliteAlloy], $grossPlan, $nettedPlan),
        );

        $actions = $this->launchJobActions($owner, [], null, $containerFulfillment)->actionsOf($project, $owner);

        self::assertSame([], $actions);
    }

    private function launchJobActions(User $owner, array $ownerConfigs, ?MemberStructureAccess $memberAccess = null, ?ProjectContainerFulfillment $containerFulfillment = null, ?IndustryBlueprintRepository $blueprints = null, ?FreeJobSlots $freeSlots = null): LaunchJobActions
    {
        return new LaunchJobActions(
            $this->placeResolver($ownerConfigs),
            $memberAccess ?? $this->memberAccessHolding(),
            new ProjectLineReservations($this->reservations ?? $this->noReservations(), new ReadScopeMemory()),
            $containerFulfillment ?? $this->containerFulfillmentOf(new ProjectContainerStock(ProjectContainerService::REASON_NO_CONTAINER_NAME), StockNettedLines::none()),
            new LaunchJobSplitter($blueprints ?? $this->blueprintsWithMaxRuns([]), $freeSlots ?? new NoFreeJobSlots()),
        );
    }

    /**
     * @param array<int, int> $maxRunsByProduct
     */
    private function blueprintsWithMaxRuns(array $maxRunsByProduct): IndustryBlueprintRepository
    {
        $blueprints = $this->createStub(IndustryBlueprintRepository::class);
        $blueprints->method('maxProductionLimitsByProduct')->willReturn($maxRunsByProduct);

        return $blueprints;
    }

    private function containerFulfillmentOf(ProjectContainerStock $stock, StockNettedLines $nettedLines): ProjectContainerFulfillment
    {
        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturn($stock);
        $consumptionReader = $this->createStub(StartedJobConsumptionReader::class);
        $consumptionReader->method('of')->willReturn(StartedJobConsumption::none());
        $stockNetting = $this->createStub(ProjectStockNetting::class);
        $stockNetting->method('of')->willReturn($nettedLines);

        return new ProjectContainerFulfillment($containerService, $consumptionReader, new ReadScopeMemory(), $stockNetting);
    }

    private function codesWithTypeIdsAndQuantities(array $actions): array
    {
        return array_map(static fn (PlacedAction $action): array => [$action->code, $action->typeId, $action->quantity], $actions);
    }
}
