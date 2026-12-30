<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryStructureConfig;
use App\Service\Industry\Project\ProjectContainerStation;
use App\Service\Industry\Project\StationQuantitiesSource;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationsAwaitingContainer;
use App\Service\Industry\Project\TypeStationQuantities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StationsAwaitingContainer::class)]
#[Group('issue-2068')]
final class StationsAwaitingContainerTest extends TestCase
{
    use BuildsProjectContainerStations;

    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int NEEDED_QUANTITY = 1_000;

    private IndustryProject $project;
    private IndustryStructureConfig $stationA;
    private IndustryStructureConfig $stationB;

    protected function setUp(): void
    {
        $this->project = $this->ownerWithProject('Nomad');
        $this->stationA = $this->structure('A', self::STATION_A_LOCATION_ID, self::JITA_SOLAR_SYSTEM_ID);
        $this->stationB = $this->structure('B', self::STATION_B_LOCATION_ID, self::AMARR_SOLAR_SYSTEM_ID);
    }

    public function testStationWithoutContainerAndSomethingToBringAwaitsOne(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, 0)]);

        self::assertSame(['A'], $this->namesOf($awaiting));
    }

    public function testStationWithAContainerDoesNotAwaitOne(): void
    {
        $this->project->placeContainerAt('Nomad A', self::STATION_A_LOCATION_ID);

        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, 0)]);

        self::assertSame([], $awaiting);
    }

    public function testStationWhoseJobsAreAllDoneDoesNotAwaitOne(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, self::NEEDED_QUANTITY, 0)]);

        self::assertSame([], $awaiting);
    }

    public function testStationWhoseNeedsAreAllInTransitDoesNotAwaitOne(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, self::NEEDED_QUANTITY)]);

        self::assertSame([], $awaiting);
    }

    public function testStationWhoseNeedsAreOnlyPartlyInTransitAwaitsOne(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, self::NEEDED_QUANTITY - 1)]);

        self::assertSame(['A'], $this->namesOf($awaiting));
    }

    public function testStationWithAnUnreadableTransitAwaitsOne(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, null)]);

        self::assertSame(['A'], $this->namesOf($awaiting));
    }

    public function testOneTypeStillToBringIsEnoughWhenAnotherIsAlreadyCovered(): void
    {
        $awaiting = $this->awaitingOf([
            $this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, self::NEEDED_QUANTITY, 0),
            $this->quantitiesAt(self::STATION_A_LOCATION_ID, 10, 0, 0, self::PYERITE_TYPE_ID),
        ]);

        self::assertSame(['A'], $this->namesOf($awaiting));
    }

    public function testQuantitiesAtAnotherStationDoNotMakeThisOneAwaitAContainer(): void
    {
        $awaiting = $this->awaitingOf([$this->quantitiesAt(self::STATION_B_LOCATION_ID, self::NEEDED_QUANTITY, 0, 0)]);

        self::assertSame(['B'], $this->namesOf($awaiting));
    }

    public function testStationWithoutAnyNeedDoesNotAwaitOne(): void
    {
        self::assertSame([], $this->awaitingOf([]));
    }

    public function testUnreadableQuantitiesGiveNoAnswer(): void
    {
        $awaiting = $this->awaitingOf([new TypeStationQuantities(self::TRITANIUM_TYPE_ID, 'Tritanium', [], null, 'plan_unavailable')]);

        self::assertNull($awaiting);
    }

    public function testStationWithoutLocationCannotHoldAContainer(): void
    {
        $unlocatedStation = $this->structure('C', null, self::JITA_SOLAR_SYSTEM_ID);
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations(['final_products' => $this->workStation($unlocatedStation)]));

        $quantities = [$this->quantitiesAt(self::STATION_A_LOCATION_ID, self::NEEDED_QUANTITY, 0, 0)];
        $awaiting = $this->awaitingWith([$unlocatedStation], $quantities);

        self::assertSame([], $awaiting);
    }

    /**
     * @param list<TypeStationQuantities> $quantities
     *
     * @return list<ProjectContainerStation>|null
     */
    private function awaitingOf(array $quantities): ?array
    {
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([
            'final_products' => $this->workStation($this->stationA),
            'components' => $this->workStation($this->stationB),
        ]));

        return $this->awaitingWith([$this->stationA, $this->stationB], $quantities);
    }

    /**
     * @param list<IndustryStructureConfig> $ownerStructures
     * @param list<TypeStationQuantities> $quantities
     *
     * @return list<ProjectContainerStation>|null
     */
    private function awaitingWith(array $ownerStructures, array $quantities): ?array
    {
        $source = new class($quantities) implements StationQuantitiesSource {
            public function __construct(private readonly array $quantities)
            {
            }

            public function of(IndustryProject $project): array
            {
                return $this->quantities;
            }
        };

        return new StationsAwaitingContainer($this->stationsOf($ownerStructures), $source)->of($this->project);
    }

    private function quantitiesAt(int $locationId, int $needed, int $consumed, ?int $inTransit, int $typeId = self::TRITANIUM_TYPE_ID): TypeStationQuantities
    {
        $station = new StationQuantity($locationId, 'station', $needed, $consumed, 0, null, null, null, $inTransit, 'no_container_at_station');

        return new TypeStationQuantities($typeId, 'type '.$typeId, [], [$station], null);
    }

    /**
     * @param list<ProjectContainerStation>|null $stations
     *
     * @return list<string>
     */
    private function namesOf(?array $stations): array
    {
        self::assertNotNull($stations);

        return array_map(static fn (ProjectContainerStation $station): string => $station->structureName, $stations);
    }
}
