<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\ProjectLifecycle;
use App\Industry\Application\PlannedCopyDurations;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryProjectSaleRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Industry\Project\Action\ReservationHeldByOther;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectChainBuilder;
use App\Service\Industry\Project\ProjectChainLoader;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Tests\Unit\Industry\Application\Double\InMemoryCharacterSkillLevels;
use App\Tests\Unit\Industry\Application\Double\InMemoryResearchBaseTimes;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Service\Industry\Project\BuildsLaunchedJobNeeds;
use App\Tests\Unit\Service\Industry\Project\InMemoryChainRecipeIngredients;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Component\Uid\Uuid;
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
use App\Repository\Sde\InvTypeRepository;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use App\Service\Industry\Project\Action\ActionPlace;
use App\Service\Industry\Project\Action\FreeJobSlots;
use App\Service\Industry\Project\Action\LaunchJobActions;
use App\Service\Industry\Project\Action\LaunchJobSplitter;
use App\Service\Industry\Project\Action\LaunchSplitOverhead;
use App\Service\Industry\Project\Action\LaunchSplitOverheads;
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
    use BuildsLaunchedJobNeeds;
    use BuildsLineReservations;
    use BuildsStockNettingPlans;
    use BuildsStructureAccess;
    use BuildsWorkshopProjects;

    private const int COMPONENT_TYPE_ID = 11_540;
    private const int RAM_TYPE_ID = 11_478;
    private const int ISHTAR_TYPE_ID = 12_005;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int DRAKE_TYPE_ID = 24_698;
    private const int CRYSTALLITE_ALLOY_TYPE_ID = 16_670;
    private const int SYLRAMIC_FIBERS_TYPE_ID = 16_678;
    private const int TITANIUM_CARBIDE_TYPE_ID = 16_671;
    private const int COBALT_TYPE_ID = 16_640;
    private const int CADMIUM_TYPE_ID = 16_643;
    private const int COMPONENT_COBALT_NEED = 200;
    private const int PRODUCT_CADMIUM_NEED = 330;
    private const int PRODUCT_ALLOY_NEED = 400;

    private ?IndustryProjectLineReservationRepository $reservations = null;
    private array $materialNeedsByTypeId = [];
    private bool $planFails = false;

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
                    [],
                    [],
                    'manufacturing',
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
        self::assertEquals([new LaunchJobGroup(null, 347, 1), new LaunchJobGroup(null, 346, 1)], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testJobsOfTheSameRunsAreGroupedWithTheirCount(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 1_200, 1_200, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 400]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertEquals([new LaunchJobGroup(null, 400, 3)], $actions[0]->jobs);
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
        self::assertEquals([new LaunchJobGroup(null, 400, 2)], $actions[0]->jobs);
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

        self::assertEquals(
            [
                new LaunchJobGroup('Bravo', 116, 3),
                new LaunchJobGroup('Bravo', 115, 1),
                new LaunchJobGroup('Alpha', 115, 2),
            ],
            $actions[0]->jobs,
        );
    }

    #[Group('issue-2214')]
    public function testSplitOverFreeSlotsAnnouncesTheMaterialsThatTheMeRoundingPerJobAddsToTheBom(): void
    {
        $owner = $this->pilot();
        $owner->method('getId')->willReturn(Uuid::v4());
        $project = $this->workshopProject('Ships', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 10, 10, 0)->setActivityType('manufacturing')->setMeLevel(10);
        $catalog = $this->blueprintsWithMaxRuns([self::ISHTAR_TYPE_ID => 20]);
        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findNamesByTypeIds')->willReturn([self::TRITANIUM_TYPE_ID => 'Tritanium']);
        $recipes = new InMemoryBlueprintCatalog(new Recipe(self::ISHTAR_TYPE_ID, ActivityKind::Manufacturing, new OutputPerRun(1), [new RecipeMaterial(self::TRITANIUM_TYPE_ID, new Quantity(3))], new Runs(20), 3_600));
        $overheads = new LaunchSplitOverheads($recipes, $this->launchedJobNeeds($recipes), $types);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog, new InMemoryFreeJobSlots(['Alpha' => 10]), $overheads)->actionsOf($project, $owner);

        self::assertEquals(
            new LaunchSplitOverhead(10, 1, [['typeId' => self::TRITANIUM_TYPE_ID, 'typeName' => 'Tritanium', 'extraQuantity' => 3, 'bomQuantity' => 27, 'coveredBySafetyMargin' => false]]),
            $actions[0]->splitOverhead,
        );
    }

    #[Group('issue-2214')]
    public function testLaunchInOneJobAnnouncesNoOverhead(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Ships', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 10, 10, 0)->setActivityType('manufacturing')->setMeLevel(10);
        $catalog = $this->blueprintsWithMaxRuns([self::ISHTAR_TYPE_ID => 20]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertNull($actions[0]->splitOverhead);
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

        self::assertEquals([new LaunchJobGroup('Alpha', 5, 2)], $actions[0]->jobs);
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

        self::assertEquals([new LaunchJobGroup('Alpha', 200, 3)], $actions[0]->jobs);
    }

    #[Group('issue-1737')]
    public function testRemainingRunsUnderTheMaxStayOneJob(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 120, 120, 0)->setActivityType('reaction');
        $catalog = $this->blueprintsWithMaxRuns([self::CRYSTALLITE_ALLOY_TYPE_ID => 544]);

        $actions = $this->launchJobActions($owner, [], null, null, $catalog)->actionsOf($project, $owner);

        self::assertEquals([new LaunchJobGroup(null, 120, 1)], $actions[0]->jobs);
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

    #[Group('issue-2018')]
    public function testEachLaunchActionCarriesTheActivityOfItsLine(): void
    {
        $owner = $this->pilot();
        $project = $this->workshopProject('Nomad batch', ProjectStatus::InProgress, $owner);
        $invention = $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'blueprint', 16, 16, 0)->setActivityType('invention');
        $manufacturing = $this->jobOf($project, self::DRAKE_TYPE_ID, 'Drake', 'final', 3, 3, 0)->setActivityType('manufacturing');

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        $activityByLineId = [];
        foreach ($actions as $action) {
            $activityByLineId[$action->bomLineId] = $action->activityType;
        }
        self::assertSame(
            [$invention->getId()->toRfc4122() => 'invention', $manufacturing->getId()->toRfc4122() => 'manufacturing'],
            $activityByLineId,
        );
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
                    [],
                    [],
                    'manufacturing',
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
        self::assertEquals([new ReservationHeldByOther('Mira Kessel', 3), new ReservationHeldByOther('Torin Vael', 4)], $actions[0]->reservedByOthers);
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
        $componentAction = new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $component->getId()->toRfc4122(), self::COMPONENT_TYPE_ID, 'Composant X', 5, $fortizarPlace, null, [], [], 'manufacturing');
        $ishtarAction = new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $ishtar->getId()->toRfc4122(), self::ISHTAR_TYPE_ID, 'Ishtar', 2, $unresolvedPlace, null, [], [], 'manufacturing');
        $drakeAction = static fn (StructureAccessStatus $access): PlacedAction => new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $drake->getId()->toRfc4122(), self::DRAKE_TYPE_ID, 'Drake', 3, $azbelPlace, $access, [], [], 'manufacturing');

        $grantedActions = $launchJobActions->actionsOf($project, $grantedPilot);
        $deniedActions = $launchJobActions->actionsOf($project, $deniedPilot);
        $undecidedActions = $launchJobActions->actionsOf($project, $undecidedPilot);

        self::assertEquals(
            [
                new PlacedAction($projectId, 'Ishtar batch', PlacedActionCode::LaunchJob, $ram->getId()->toRfc4122(), self::RAM_TYPE_ID, 'R.A.M.- Starship Tech', 9, $azbelPlace, StructureAccessStatus::Granted, [new ReservationHeldByOther('Mira Kessel', 4)], [], 'manufacturing'),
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

    #[Group('issue-1874')]
    public function testComponentToLaunchIsOfferedAndTheProductItBlocksIsNot(): void
    {
        $owner = $this->pilot();
        [$project] = $this->reactionChain($owner);

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::CRYSTALLITE_ALLOY_TYPE_ID, 2]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1874')]
    public function testProductWhoseComponentIsFullyRunningHasNoActionToLaunch(): void
    {
        $owner = $this->pilot();
        [$project, , $component] = $this->reactionChain($owner);
        $this->matchedRunsOn($component, 2);

        self::assertSame([], $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    #[Group('issue-1874')]
    public function testProductIsToLaunchOnceItsComponentIsDelivered(): void
    {
        $owner = $this->pilot();
        [$project, , $component] = $this->reactionChain($owner);
        $this->linkedRunsOn($component, 'delivered', 2);

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::TITANIUM_CARBIDE_TYPE_ID, 3]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1874')]
    public function testProductIsToLaunchWhenTheContainerCoversAllTheRunsOfItsComponent(): void
    {
        $owner = $this->pilot();
        [$project, , $component] = $this->reactionChain($owner);
        $containerFulfillment = $this->containerFulfillmentOfCoveredComponent($component, 400, []);

        $actions = $this->launchJobActions($owner, [], null, $containerFulfillment)->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::TITANIUM_CARBIDE_TYPE_ID, 3]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1874')]
    public function testPartlyCoveredComponentIsToLaunchForItsNetRunsAndStillBlocksTheProduct(): void
    {
        $owner = $this->pilot();
        [$project, , $component] = $this->reactionChain($owner);
        $containerFulfillment = $this->containerFulfillmentOfCoveredComponent($component, 200, [self::reactionJobOf(self::CRYSTALLITE_ALLOY_TYPE_ID, 1)]);

        $actions = $this->launchJobActions($owner, [], null, $containerFulfillment)->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::CRYSTALLITE_ALLOY_TYPE_ID, 1]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1874')]
    public function testProductMissingItsMaterialsHasNoActionToLaunch(): void
    {
        $owner = $this->pilot();
        [$project, , $component] = $this->reactionChain($owner, 0);
        $this->linkedRunsOn($component, 'delivered', 2);

        self::assertSame([], $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    #[Group('issue-1874')]
    public function testProductWithALinkedJobOfAnUnexpectedStatusHasNoActionToLaunch(): void
    {
        $owner = $this->pilot();
        [$project, $product, $component] = $this->reactionChain($owner);
        $this->linkedRunsOn($component, 'delivered', 2);
        $this->linkedRunsOn($product, 'unexpected_status', 1);

        self::assertSame([], $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    #[Group('issue-1874')]
    public function testPartlyDeliveredProductKeepsItsRemainingRunsToLaunch(): void
    {
        $owner = $this->pilot();
        [$project, $product, $component] = $this->reactionChain($owner);
        $this->linkedRunsOn($component, 'delivered', 2);
        $this->linkedRunsOn($product, 'delivered', 1);

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::TITANIUM_CARBIDE_TYPE_ID, 2]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    #[Group('issue-1874')]
    public function testNothingIsToLaunchWhenThePlanOfTheOwnerCannotBeComputed(): void
    {
        $owner = $this->pilot();
        [$project] = $this->reactionChain($owner);
        $this->planFails = true;

        self::assertSame([], $this->launchJobActions($owner, [])->actionsOf($project, $owner));
    }

    #[Group('issue-1874')]
    public function testALineWithoutRunCountStaysOfferedWhileTheOtherStepsAreStillFilteredByStatus(): void
    {
        $owner = $this->pilot();
        [$project] = $this->reactionChain($owner);
        $this->jobOf($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', null, 2, 0);

        $actions = $this->launchJobActions($owner, [])->actionsOf($project, $owner);

        self::assertSame([[PlacedActionCode::LaunchJob, self::CRYSTALLITE_ALLOY_TYPE_ID, 2], [PlacedActionCode::LaunchJob, self::ISHTAR_TYPE_ID, null]], $this->codesWithTypeIdsAndQuantities($actions));
    }

    private function pilot(): User&Stub
    {
        $pilot = $this->createStub(User::class);
        $pilot->method('getId')->willReturn(Uuid::v4());

        return $pilot;
    }

    private function workshopProject(?string $name, ProjectStatus $status, User $owner): IndustryProject
    {
        if (null === $owner->getId()) {
            (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::v4());
        }
        $project = (new IndustryProject($owner))->rename($name)->changeLifecycle(ProjectLifecycle::reaching($status));
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::v4());

        return $project;
    }

    private function reactionChain(User $owner, int $fulfilledCadmium = self::PRODUCT_CADMIUM_NEED): array
    {
        $project = $this->workshopProject('Reactions', ProjectStatus::InProgress, $owner);
        $product = $this->jobOf($project, self::TITANIUM_CARBIDE_TYPE_ID, 'Titanium Carbide', 'final', 3, 3, 0)->setActivityType('reaction');
        $component = $this->jobOf($project, self::CRYSTALLITE_ALLOY_TYPE_ID, 'Crystallite Alloy', 'component', 2, 400, 0)
            ->setActivityType('reaction')
            ->setParentTypeId(self::TITANIUM_CARBIDE_TYPE_ID);
        $this->materialOf($project, self::COBALT_TYPE_ID, 'Cobalt', self::COMPONENT_COBALT_NEED, self::COMPONENT_COBALT_NEED);
        $this->materialOf($project, self::CADMIUM_TYPE_ID, 'Cadmium', self::PRODUCT_CADMIUM_NEED, $fulfilledCadmium);
        $this->materialNeedsByTypeId = [
            self::CRYSTALLITE_ALLOY_TYPE_ID => [self::COBALT_TYPE_ID => self::COMPONENT_COBALT_NEED],
            self::TITANIUM_CARBIDE_TYPE_ID => [self::CADMIUM_TYPE_ID => self::PRODUCT_CADMIUM_NEED, self::CRYSTALLITE_ALLOY_TYPE_ID => self::PRODUCT_ALLOY_NEED],
        ];

        return [$project, $product, $component];
    }

    private function linkedRunsOn(IndustryProjectBomLine $line, string $status, int $runs): void
    {
        $line->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(1_874_000 + $line->getTypeId() + $runs)->setRuns($runs)->setStatus($status));
    }

    private function containerFulfillmentOfCoveredComponent(IndustryProjectBomLine $component, int $coveredQuantity, array $nettedJobs): ProjectContainerFulfillment
    {
        $typeId = $component->getTypeId();

        return $this->containerFulfillmentOf(
            new ProjectContainerStock(null, [$typeId => $coveredQuantity]),
            StockNettedLines::of(
                [$component],
                self::planOf([$typeId => self::intermediateOf(400, 0, 200, [self::reactionJobOf($typeId, 2)])], []),
                self::planOf([$typeId => self::intermediateOf(400, $coveredQuantity, 200, $nettedJobs)], []),
            ),
        );
    }

    private function projectServicePlanningTheJobLines(): IndustryProjectService
    {
        $projectService = $this->createStub(IndustryProjectService::class);
        $projectService->method('planOf')->willReturnCallback(function (IndustryProject $project): PlannedProduction {
            if ($this->planFails) {
                throw new \RuntimeException('No reaction found for product type ID '.self::TITANIUM_CARBIDE_TYPE_ID);
            }

            $jobs = [];
            $intermediates = [];
            foreach ($project->getBomItems() as $line) {
                if (!$line->isJob() || 'blueprint' === $line->getJobGroup() || null === $line->getRuns()) {
                    continue;
                }
                $job = new Job(
                    $line->getTypeId(),
                    'reaction' === $line->getActivityType() ? ActivityKind::Reaction : ActivityKind::Manufacturing,
                    new Runs($line->getRuns()),
                    new MaterialEfficiency($line->getMeLevel() ?? 0),
                    new TimeEfficiency(0),
                    array_map(static fn (int $quantity): Quantity => new Quantity($quantity), $this->materialNeedsByTypeId[$line->getTypeId()] ?? []),
                );
                $jobs[] = $job;
                if ('component' === $line->getJobGroup()) {
                    $intermediates[$line->getTypeId()] = self::intermediateOf($line->getRequiredQuantity(), 0, 200, [$job]);
                }
            }

            return new PlannedProduction(new Plan($jobs, [], $intermediates), []);
        });

        return $projectService;
    }

    private function chainLoaderOver(ProjectContainerFulfillment $containerFulfillment): ProjectChainLoader
    {
        $structureConfigs = $this->createStub(IndustryStructureConfigRepository::class);
        $structureConfigs->method('findByUser')->willReturn([]);
        $contributions = $this->createStub(IndustryProjectContributionRepository::class);
        $contributions->method('findApprovedByProject')->willReturn([]);
        $sales = $this->createStub(IndustryProjectSaleRepository::class);
        $sales->method('findByProjectForListing')->willReturn([]);

        return new ProjectChainLoader(
            $structureConfigs,
            $contributions,
            $sales,
            new ProjectChainBuilder(
                new PlannedCopyDurations(new InMemoryResearchBaseTimes([]), new InMemoryCharacterSkillLevels([]), new InMemoryUserProductionStructures([])),
                new InMemoryChainRecipeIngredients([]),
            ),
            new ProjectJobMaterialNeedsLoader($this->projectServicePlanningTheJobLines(), new ReadScopeMemory(), $this->launchedJobNeeds()),
            $containerFulfillment,
        );
    }

    private function launchJobActions(User $owner, array $ownerConfigs, ?MemberStructureAccess $memberAccess = null, ?ProjectContainerFulfillment $containerFulfillment = null, ?IndustryBlueprintRepository $blueprints = null, ?FreeJobSlots $freeSlots = null, ?LaunchSplitOverheads $splitOverheads = null): LaunchJobActions
    {
        $containerFulfillment ??= $this->containerFulfillmentOf(new ProjectContainerStock(ProjectContainerService::REASON_NO_CONTAINER_NAME), StockNettedLines::none());

        return new LaunchJobActions(
            $this->placeResolver($ownerConfigs),
            $memberAccess ?? $this->memberAccessHolding(),
            new ProjectLineReservations($this->reservations ?? $this->noReservations(), new ReadScopeMemory()),
            $containerFulfillment,
            new LaunchJobSplitter($blueprints ?? $this->blueprintsWithMaxRuns([]), $freeSlots ?? new NoFreeJobSlots()),
            $this->chainLoaderOver($containerFulfillment),
            $splitOverheads ?? new LaunchSplitOverheads(new InMemoryBlueprintCatalog(), $this->launchedJobNeeds(), $this->createStub(InvTypeRepository::class)),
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
