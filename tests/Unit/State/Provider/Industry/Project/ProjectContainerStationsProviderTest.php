<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\Industry\Project\ProjectContainerStationResource;
use App\Entity\IndustryProject;
use App\Entity\IndustryStructureConfig;
use App\Entity\User;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\StationQuantitiesSource;
use App\Service\Industry\Project\StationQuantity;
use App\Service\Industry\Project\StationsAwaitingContainer;
use App\Service\Industry\Project\TypeStationQuantities;
use App\State\Provider\Industry\Project\ProjectContainerStationsProvider;
use App\Tests\Unit\Service\Industry\Project\BuildsProjectContainerStations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectContainerStationsProvider::class)]
#[CoversClass(ProjectContainerStationResource::class)]
#[Group('issue-2068')]
final class ProjectContainerStationsProviderTest extends TestCase
{
    use BuildsProjectContainerStations;

    private const int TRITANIUM_TYPE_ID = 34;
    private const int NEEDED_QUANTITY = 1_000;

    private User $owner;
    private IndustryProject $project;
    private IndustryStructureConfig $stationA;
    private IndustryStructureConfig $stationB;

    /** @var list<TypeStationQuantities> */
    private array $quantities = [];

    protected function setUp(): void
    {
        $this->owner = new User();
        $this->project = (new IndustryProject($this->owner))->rename('Nomad');
        $this->stationA = $this->structure('A', self::STATION_A_LOCATION_ID, self::JITA_SOLAR_SYSTEM_ID);
        $this->stationB = $this->structure('B', self::STATION_B_LOCATION_ID, self::AMARR_SOLAR_SYSTEM_ID);
        $this->project->changeProductionSettings($this->project->getProductionSettings()->withWorkStations([
            'final_products' => $this->workStation($this->stationA),
            'components' => $this->workStation($this->stationB),
        ]));
    }

    public function testStationWithoutContainerAndSomethingToBringAwaitsOneWhileTheOtherDoesNot(): void
    {
        $this->quantities = [$this->quantitiesAt(self::STATION_A_LOCATION_ID, 0), $this->quantitiesAt(self::STATION_B_LOCATION_ID, self::NEEDED_QUANTITY)];

        self::assertSame(['A' => true, 'B' => false], $this->awaitsContainerByStationName());
    }

    public function testStationWithAContainerDoesNotAwaitOne(): void
    {
        $this->project->placeContainerAt('Nomad A', self::STATION_A_LOCATION_ID);
        $this->quantities = [$this->quantitiesAt(self::STATION_A_LOCATION_ID, 0)];

        self::assertSame(['A' => false, 'B' => false], $this->awaitsContainerByStationName());
    }

    public function testUnreadableQuantitiesFlagNoStation(): void
    {
        $this->quantities = [new TypeStationQuantities(self::TRITANIUM_TYPE_ID, 'Tritanium', [], null, 'plan_unavailable')];

        self::assertSame(['A' => false, 'B' => false], $this->awaitsContainerByStationName());
    }

    /**
     * @return array<string, bool>
     */
    private function awaitsContainerByStationName(): array
    {
        $source = new class(fn (): array => $this->quantities) implements StationQuantitiesSource {
            public function __construct(private readonly \Closure $quantities)
            {
            }

            public function of(IndustryProject $project): array
            {
                return ($this->quantities)();
            }
        };

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->owner);
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn($this->project);
        $stations = $this->stationsOf([$this->stationA, $this->stationB]);

        $provider = new ProjectContainerStationsProvider(
            new AuthenticatedUser($security),
            $projectRepository,
            new ProjectAccessChecker($this->createStub(IndustryProjectParticipantRepository::class)),
            $stations,
            new StationsAwaitingContainer($stations, $source),
        );

        $resources = $provider->provide(new GetCollection(), ['projectId' => Uuid::v4()->toString()]);

        $awaitsContainerByStationName = [];
        foreach ($resources as $resource) {
            $awaitsContainerByStationName[$resource->structureName] = $resource->awaitsContainer;
        }

        return $awaitsContainerByStationName;
    }

    private function quantitiesAt(int $locationId, int $consumed): TypeStationQuantities
    {
        $station = new StationQuantity($locationId, 'station', self::NEEDED_QUANTITY, $consumed, 0, null, null, null, 0, 'no_container_at_station');

        return new TypeStationQuantities(self::TRITANIUM_TYPE_ID + $locationId, 'type '.$locationId, [], [$station], null);
    }
}
