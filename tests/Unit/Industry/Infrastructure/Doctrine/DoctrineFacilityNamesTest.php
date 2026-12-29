<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Doctrine;

use App\Entity\CachedStructure;
use App\Entity\IndustryStructureConfig;
use App\Entity\Sde\StaStation;
use App\Industry\Infrastructure\Doctrine\DoctrineFacilityNames;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\StaStationRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DoctrineFacilityNames::class)]
final class DoctrineFacilityNamesTest extends TestCase
{
    private const int JITA_4_4_STATION = 60003760;
    private const int LAST_SDE_STATION_ID = 999_999_999;
    private const int FIRST_STRUCTURE_ID = 1_000_000_000;
    private const int RAITARU_STRUCTURE = 1_028_858_195_912;
    private const string JITA_4_4_NAME = 'Jita IV - Moon 4 - Caldari Navy Assembly Plant';
    private const string CACHED_STRUCTURE_NAME = 'Perimeter - Tranquility Trading Tower';
    private const string CONFIGURED_STRUCTURE_NAME = 'Raitaru of the Alliance';

    public function testStationOfTheSdeIsNamedByTheSde(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->stationsNamed(self::JITA_4_4_STATION, self::JITA_4_4_NAME),
            cachedStructures: $this->neverConsultedCachedStructures(),
            structureConfigs: $this->neverConsultedStructureConfigs(),
        );

        $this->assertSame(self::JITA_4_4_NAME, $facilityNames->nameOf(self::JITA_4_4_STATION));
    }

    public function testLastIdBelowOneBillionIsStillAStationOfTheSde(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->stationsNamed(self::LAST_SDE_STATION_ID, self::JITA_4_4_NAME),
            cachedStructures: $this->neverConsultedCachedStructures(),
            structureConfigs: $this->neverConsultedStructureConfigs(),
        );

        $this->assertSame(self::JITA_4_4_NAME, $facilityNames->nameOf(self::LAST_SDE_STATION_ID));
    }

    public function testStationUnknownToTheSdeHasNoNameWithoutLookingForAStructure(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->stationsNamed(self::JITA_4_4_STATION, self::JITA_4_4_NAME),
            cachedStructures: $this->neverConsultedCachedStructures(),
            structureConfigs: $this->neverConsultedStructureConfigs(),
        );

        $this->assertNull($facilityNames->nameOf(60000001));
    }

    public function testStructureInTheCacheIsNamedByTheCache(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->neverConsultedStations(),
            cachedStructures: $this->cachedStructuresNamed(self::RAITARU_STRUCTURE, self::CACHED_STRUCTURE_NAME),
            structureConfigs: $this->neverConsultedStructureConfigs(),
        );

        $this->assertSame(self::CACHED_STRUCTURE_NAME, $facilityNames->nameOf(self::RAITARU_STRUCTURE));
    }

    public function testFirstStructureIdIsLookedUpAsAStructure(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->neverConsultedStations(),
            cachedStructures: $this->cachedStructuresNamed(self::FIRST_STRUCTURE_ID, self::CACHED_STRUCTURE_NAME),
            structureConfigs: $this->neverConsultedStructureConfigs(),
        );

        $this->assertSame(self::CACHED_STRUCTURE_NAME, $facilityNames->nameOf(self::FIRST_STRUCTURE_ID));
    }

    public function testStructureAbsentFromTheCacheIsNamedByItsStructureConfiguration(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->neverConsultedStations(),
            cachedStructures: $this->createStub(CachedStructureRepository::class),
            structureConfigs: $this->structureConfigsNamed(self::RAITARU_STRUCTURE, self::CONFIGURED_STRUCTURE_NAME),
        );

        $this->assertSame(self::CONFIGURED_STRUCTURE_NAME, $facilityNames->nameOf(self::RAITARU_STRUCTURE));
    }

    public function testStructureKnownNowhereHasNoName(): void
    {
        $facilityNames = $this->facilityNames(
            stations: $this->neverConsultedStations(),
            cachedStructures: $this->createStub(CachedStructureRepository::class),
            structureConfigs: $this->createStub(IndustryStructureConfigRepository::class),
        );

        $this->assertNull($facilityNames->nameOf(self::RAITARU_STRUCTURE));
    }

    private function facilityNames(
        StaStationRepository $stations,
        CachedStructureRepository $cachedStructures,
        IndustryStructureConfigRepository $structureConfigs,
    ): DoctrineFacilityNames {
        return new DoctrineFacilityNames($stations, $cachedStructures, $structureConfigs);
    }

    private function stationsNamed(int $stationId, string $name): StaStationRepository
    {
        $station = (new StaStation())->setStationName($name);
        $stations = $this->createStub(StaStationRepository::class);
        $stations->method('findByStationId')->willReturnCallback(
            static fn (int $requestedId): ?StaStation => $requestedId === $stationId ? $station : null,
        );

        return $stations;
    }

    private function cachedStructuresNamed(int $structureId, string $name): CachedStructureRepository
    {
        $structure = (new CachedStructure())->setName($name);
        $cachedStructures = $this->createStub(CachedStructureRepository::class);
        $cachedStructures->method('findByStructureId')->willReturnCallback(
            static fn (int $requestedId): ?CachedStructure => $requestedId === $structureId ? $structure : null,
        );

        return $cachedStructures;
    }

    private function structureConfigsNamed(int $locationId, string $name): IndustryStructureConfigRepository
    {
        $structureConfig = (new IndustryStructureConfig())->setName($name);
        $structureConfigs = $this->createStub(IndustryStructureConfigRepository::class);
        $structureConfigs->method('findByLocationId')->willReturnCallback(
            static fn (int $requestedId): ?IndustryStructureConfig => $requestedId === $locationId ? $structureConfig : null,
        );

        return $structureConfigs;
    }

    private function neverConsultedStations(): StaStationRepository
    {
        $stations = $this->createMock(StaStationRepository::class);
        $stations->expects($this->never())->method('findByStationId');

        return $stations;
    }

    private function neverConsultedCachedStructures(): CachedStructureRepository
    {
        $cachedStructures = $this->createMock(CachedStructureRepository::class);
        $cachedStructures->expects($this->never())->method('findByStructureId');

        return $cachedStructures;
    }

    private function neverConsultedStructureConfigs(): IndustryStructureConfigRepository
    {
        $structureConfigs = $this->createMock(IndustryStructureConfigRepository::class);
        $structureConfigs->expects($this->never())->method('findByLocationId');

        return $structureConfigs;
    }
}
