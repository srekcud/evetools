<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedStructure;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Application\CourierHub;
use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureType;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\SecurityClass;
use App\Repository\CachedStructureRepository;
use App\Service\Industry\Project\ProjectProductionPlanning;
use App\Service\Industry\Project\ProjectSellTransport;
use App\Service\Industry\Project\SellStructure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectSellTransport::class)]
#[Group('issue-2159')]
final class ProjectSellTransportTest extends TestCase
{
    private const int HUB_SYSTEM_ID = 30000772;
    private const int FAVORITE_MANUFACTURING_SYSTEM_ID = 30002187;
    private const int CHOSEN_STATION_SYSTEM_ID = 30000142;
    private const int SELL_STRUCTURE_ID = 1_040_000_000_001;
    private const int SELL_STRUCTURE_SYSTEM_ID = 30000999;
    private const string CHOSEN_STATION_ID = 'station-a';
    private const float CUBIC_METERS = 1_000.0;
    private const float EXPORT_RATE = 600.0;

    private ProjectProductionPlanning&Stub $planning;
    private CachedStructureRepository&Stub $cachedStructures;

    protected function setUp(): void
    {
        $this->planning = $this->createStub(ProjectProductionPlanning::class);
        $this->planning->method('favoriteSystemsOf')->willReturn(new FavoriteSystems(self::FAVORITE_MANUFACTURING_SYSTEM_ID, null, new CourierHub(self::HUB_SYSTEM_ID, self::EXPORT_RATE, 0.0)));
        $this->planning->method('structuresOf')->willReturn([$this->structure(self::CHOSEN_STATION_ID, self::CHOSEN_STATION_SYSTEM_ID), $this->structure('station-without-system', null)]);
        $this->cachedStructures = $this->createStub(CachedStructureRepository::class);
    }

    public function testProductsWithoutChosenStationAreAtTheFavoriteManufacturingSystem(): void
    {
        $route = $this->transport()->routeOf(new IndustryProject(new User()), null);

        self::assertSame(self::CUBIC_METERS * self::EXPORT_RATE, $route->toJita(self::CUBIC_METERS)->amount()->amount);
    }

    public function testProductsAreAtTheSystemOfTheChosenFinalProductsStation(): void
    {
        $route = $this->transport()->routeOf($this->projectBuildingAt(self::CHOSEN_STATION_ID), null);

        self::assertSame(0.0, $route->toJita(self::CUBIC_METERS)->amount()->amount);
    }

    public function testChosenStationWithoutKnownSystemLeavesTheLocationUnknownInsteadOfFallingBackOnTheFavoriteSystem(): void
    {
        $route = $this->transport()->routeOf($this->projectBuildingAt('station-without-system'), null);

        self::assertFalse($route->toJita(self::CUBIC_METERS)->isKnown());
    }

    public function testChosenStationThatIsNoLongerConfiguredLeavesTheLocationUnknown(): void
    {
        $route = $this->transport()->routeOf($this->projectBuildingAt('deleted-station'), null);

        self::assertFalse($route->toJita(self::CUBIC_METERS)->isKnown());
    }

    public function testSellStructureSystemComesFromTheCachedStructure(): void
    {
        $this->cachedStructures->method('findByStructureId')->willReturnCallback(
            static fn (int $structureId): ?CachedStructure => self::SELL_STRUCTURE_ID === $structureId ? (new CachedStructure())->setSolarSystemId(self::SELL_STRUCTURE_SYSTEM_ID) : null,
        );

        $route = $this->transport()->routeOf($this->projectBuildingAt(self::CHOSEN_STATION_ID), new SellStructure(self::SELL_STRUCTURE_ID, 'Ishtar Citadel'));

        self::assertTrue($route->toSellStructure(self::CUBIC_METERS)->isKnown());
    }

    public function testSellStructureAbsentFromTheStructureCacheHasAnUnknownTransport(): void
    {
        $this->cachedStructures->method('findByStructureId')->willReturn(null);

        $route = $this->transport()->routeOf($this->projectBuildingAt(self::CHOSEN_STATION_ID), new SellStructure(self::SELL_STRUCTURE_ID, 'Ishtar Citadel'));

        self::assertFalse($route->toSellStructure(self::CUBIC_METERS)->isKnown());
    }

    private function transport(): ProjectSellTransport
    {
        return new ProjectSellTransport($this->planning, $this->cachedStructures);
    }

    private function projectBuildingAt(string $structureId): IndustryProject
    {
        $project = new IndustryProject(new User());

        return $project->changeProductionSettings($project->getProductionSettings()->withWorkStations(['final_products' => ['structureId' => $structureId, 'recommendedStructureId' => null]]));
    }

    private function structure(string $id, ?int $solarSystemId): ProductionStructure
    {
        return new ProductionStructure($id, StructureType::EngineeringComplex, SecurityClass::HighSec, $solarSystemId, new \DateTimeImmutable('2026-11-01'), new Multiplier(1.0), [], new Multiplier(1.0), null);
    }
}
