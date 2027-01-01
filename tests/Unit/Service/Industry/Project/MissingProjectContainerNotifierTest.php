<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainerAlert;
use App\Entity\IndustryStructureConfig;
use App\Entity\Notification;
use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectContainerAlertRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\MissingProjectContainerNotifier;
use App\Service\Industry\Project\StationQuantitiesSource;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationsAwaitingContainer;
use App\Service\Industry\Project\TypeStationQuantities;
use App\Service\Notification\NotificationDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(MissingProjectContainerNotifier::class)]
#[Group('issue-2068')]
#[AllowMockObjectsWithoutExpectations]
final class MissingProjectContainerNotifierTest extends TestCase
{
    use BuildsProjectContainerStations;

    private const int CORPORATION_ID = 98_000_123;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int NEEDED_QUANTITY = 1_000;

    private IndustryProject $project;
    private IndustryStructureConfig $stationA;
    private IndustryStructureConfig $stationB;

    /** @var list<TypeStationQuantities>|null */
    private ?array $quantities = [];

    /** @var list<IndustryProjectContainerAlert> */
    private array $alerts = [];

    /** @var list<array{category: string, level: string, title: string, message: string, data: array<string, mixed>|null, route: string|null}> */
    private array $notifications = [];

    private int $flushCount = 0;

    private MissingProjectContainerNotifier $notifier;

    protected function setUp(): void
    {
        $this->project = $this->ownerWithProject('Nomad');
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->stationA = $this->structure('A', self::STATION_A_LOCATION_ID, self::JITA_SOLAR_SYSTEM_ID);
        $this->stationB = $this->structure('B', self::STATION_B_LOCATION_ID, self::AMARR_SOLAR_SYSTEM_ID);
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([
            'final_products' => $this->workStation($this->stationA),
            'components' => $this->workStation($this->stationB),
        ]));
        $this->quantities = [$this->quantitiesAt(self::STATION_A_LOCATION_ID), $this->quantitiesAt(self::STATION_B_LOCATION_ID)];
        $this->notifier = $this->buildNotifier();
    }

    public function testEachStationWithoutContainerIsNotifiedOnceToTheOwner(): void
    {
        $notified = $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(2, $notified);
        self::assertCount(2, $this->notifications);
        self::assertSame(Notification::CATEGORY_INDUSTRY, $this->notifications[0]['category']);
        self::assertSame(Notification::LEVEL_WARNING, $this->notifications[0]['level']);
        self::assertSame('No project container at A', $this->notifications[0]['title']);
        self::assertSame('The project "Nomad" plans work at A but has no project container there. Create "Nomad A" so that its deliveries can be tracked.', $this->notifications[0]['message']);
        self::assertSame(['projectId' => $this->project->getId()->toRfc4122(), 'locationId' => self::STATION_A_LOCATION_ID], $this->notifications[0]['data']);
        self::assertSame('/industry/projects/'.$this->project->getId()->toRfc4122(), $this->notifications[0]['route']);
        self::assertSame('No project container at B', $this->notifications[1]['title']);
        self::assertSame([self::STATION_A_LOCATION_ID, self::STATION_B_LOCATION_ID], $this->alertedLocationIds());
    }

    #[Group('issue-2243')]
    public function testTheMessageListsTheContainerNamesOfTheProject(): void
    {
        $this->project->declareContainers(['1_Srek', '1_Srek_bis']);

        $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame('The project "Nomad" plans work at A but has no project container there. Create "1_Srek, 1_Srek_bis" so that its deliveries can be tracked.', $this->notifications[0]['message']);
    }

    public function testASecondSyncWhileNothingChangedNotifiesNothing(): void
    {
        $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);
        $this->notifications = [];

        $notified = $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(0, $notified);
        self::assertSame([], $this->notifications);
        self::assertSame([self::STATION_A_LOCATION_ID, self::STATION_B_LOCATION_ID], $this->alertedLocationIds());
    }

    public function testStationGettingItsContainerIsForgottenAndNotifiedAgainWhenTheContainerDisappears(): void
    {
        $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);
        $this->notifications = [];

        $this->project->placeContainerAt('Nomad A', self::STATION_A_LOCATION_ID);
        self::assertSame(0, $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID));
        self::assertSame([self::STATION_B_LOCATION_ID], $this->alertedLocationIds());

        $this->project->getContainers()->clear();
        self::assertSame(1, $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID));
        self::assertSame('No project container at A', $this->notifications[0]['title']);
        self::assertSame([self::STATION_B_LOCATION_ID, self::STATION_A_LOCATION_ID], $this->alertedLocationIds());
    }

    public function testStationWithNothingLeftToBringIsNotNotified(): void
    {
        $this->quantities = [$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY), $this->quantitiesAt(self::STATION_B_LOCATION_ID)];
        $notifier = $this->buildNotifier();

        $notified = $notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(1, $notified);
        self::assertSame('No project container at B', $this->notifications[0]['title']);
        self::assertSame([self::STATION_B_LOCATION_ID], $this->alertedLocationIds());
    }

    public function testUnreadableQuantitiesNotifyNothingAndKeepTheAlerts(): void
    {
        $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);
        $this->notifications = [];

        $this->quantities = [new TypeStationQuantities(self::TRITANIUM_TYPE_ID, 'Tritanium', [], null, 'plan_unavailable')];
        $notified = $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(0, $notified);
        self::assertSame([], $this->notifications);
        self::assertSame([self::STATION_A_LOCATION_ID, self::STATION_B_LOCATION_ID], $this->alertedLocationIds());
    }

    #[DataProvider('closedStatuses')]
    public function testProjectNoLongerInProductionIsNotNotified(ProjectStatus $status): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching($status));

        $notified = $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(0, $notified);
        self::assertSame([], $this->notifications);
        self::assertSame([], $this->alerts);
    }

    /**
     * @return iterable<string, array{ProjectStatus}>
     */
    public static function closedStatuses(): iterable
    {
        yield 'selling' => [ProjectStatus::Selling];
        yield 'completed' => [ProjectStatus::Completed];
    }

    public function testAlertsAreFlushedOncePerProject(): void
    {
        $this->notifier->notifyOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(1, $this->flushCount);
    }

    private function buildNotifier(): MissingProjectContainerNotifier
    {
        $quantities = fn (): array => $this->quantities ?? [];
        $source = new class($quantities) implements StationQuantitiesSource {
            public function __construct(private readonly \Closure $quantities)
            {
            }

            public function of(IndustryProject $project): array
            {
                return ($this->quantities)();
            }
        };

        $project = $this->project;
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOwnedByCorporation')->willReturnCallback(static fn (): array => [$project]);

        $alerts = &$this->alerts;
        $alertRepository = new class($alerts) extends IndustryProjectContainerAlertRepository {
            public function __construct(private array &$alerts)
            {
            }

            public function findByProject(IndustryProject $project): array
            {
                return array_values($this->alerts);
            }
        };

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            if ($entity instanceof IndustryProjectContainerAlert) {
                $this->alerts[] = $entity;
            }
        });
        $entityManager->method('remove')->willReturnCallback(function (object $entity): void {
            $this->alerts = array_values(array_filter($this->alerts, static fn (IndustryProjectContainerAlert $alert): bool => $alert !== $entity));
        });
        $entityManager->method('flush')->willReturnCallback(function (): void {
            ++$this->flushCount;
        });

        $dispatcher = $this->createMock(NotificationDispatcher::class);
        $dispatcher->method('dispatch')->willReturnCallback(function ($user, string $category, string $level, string $title, string $message, ?array $data, ?string $route): void {
            $this->notifications[] = ['category' => $category, 'level' => $level, 'title' => $title, 'message' => $message, 'data' => $data, 'route' => $route];
        });

        return new MissingProjectContainerNotifier(
            $projectRepository,
            new StationsAwaitingContainer($this->stationsOf([$this->stationA, $this->stationB]), $source),
            $alertRepository,
            $dispatcher,
            $entityManager,
            new NullLogger(),
        );
    }

    private function quantitiesAt(int $locationId, int $consumed = 0): TypeStationQuantities
    {
        $station = new StationQuantity($locationId, 'station', self::NEEDED_QUANTITY, $consumed, 0, null, null, null, 0, 'no_container_at_station');

        return new TypeStationQuantities(self::TRITANIUM_TYPE_ID + $locationId, 'type '.$locationId, [], [$station], null);
    }

    /**
     * @return list<int>
     */
    private function alertedLocationIds(): array
    {
        return array_map(static fn (IndustryProjectContainerAlert $alert): int => $alert->getLocationId(), $this->alerts);
    }
}
