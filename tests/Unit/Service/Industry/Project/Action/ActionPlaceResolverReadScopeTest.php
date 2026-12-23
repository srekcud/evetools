<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Constant\EveConstants;
use App\Entity\IndustryProjectBomLine;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\Sde\StaStation;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\SourcingMarket;
use App\Repository\CachedStructureRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\Sde\StaStationRepository;
use App\Service\Industry\Project\Action\ActionPlace;
use App\Service\Industry\Project\Action\ActionPlaceResolver;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\State\Provider\Industry\Project\BuildsWorkshopProjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActionPlaceResolver::class)]
#[Group('issue-1543')]
final class ActionPlaceResolverReadScopeTest extends TestCase
{
    use BuildsActionPlaces;
    use BuildsWorkshopProjects;

    private const int SECOND_LOCATION_ID = 1_040_000_002_000;
    private const string SECOND_STRUCTURE_NAME = 'Keepstar';
    private const int UNKNOWN_SYSTEM_ID = 30_009_999;
    private const string SDE_JITA_SYSTEM_NAME = 'Jita of the station';
    private const string REPOSITORY_JITA_SYSTEM_NAME = 'Jita of the systems';

    private int $systemReads = 0;
    private int $stationReads = 0;

    public function testTwoOwnersOfTheSameScopeEachResolveTheStationOfTheirOwnStructureConfiguration(): void
    {
        $firstOwner = new User();
        $secondOwner = new User();
        $firstConfiguration = $this->azbelConfig();
        $secondConfiguration = $this->azbelConfig(self::SECOND_LOCATION_ID)->setName(self::SECOND_STRUCTURE_NAME);
        $configurations = $this->createStub(IndustryStructureConfigRepository::class);
        $configurations->method('findByUser')->willReturnCallback(
            fn (User $owner): array => [$firstOwner === $owner ? $firstConfiguration : $secondConfiguration],
        );
        $memory = new ReadScopeMemory();
        $resolver = $this->placeResolver(memory: $memory, configurations: $configurations);
        $firstLine = $this->lineWithPlannedStructure($firstConfiguration->getId()->toRfc4122());
        $secondLine = $this->lineWithPlannedStructure($secondConfiguration->getId()->toRfc4122());

        $places = $memory->within(fn (): array => [
            $resolver->ofStep($firstLine, $firstOwner),
            $resolver->ofStep($secondLine, $secondOwner),
            $resolver->ofStep($firstLine, $firstOwner),
            $resolver->ofStep($secondLine, $secondOwner),
        ]);

        self::assertSame(
            [
                ['station', self::AZBEL_LOCATION_ID, self::AZBEL_NAME],
                ['station', self::SECOND_LOCATION_ID, self::SECOND_STRUCTURE_NAME],
                ['station', self::AZBEL_LOCATION_ID, self::AZBEL_NAME],
                ['station', self::SECOND_LOCATION_ID, self::SECOND_STRUCTURE_NAME],
            ],
            array_map(static fn (ActionPlace $place): array => [$place->kind, $place->locationId, $place->name], $places),
        );
    }

    public function testOwnerConfigurationsAreReadOncePerOwnerInTheScope(): void
    {
        $firstOwner = new User();
        $secondOwner = new User();
        $firstConfiguration = $this->azbelConfig();
        $reads = 0;
        $configurations = $this->createStub(IndustryStructureConfigRepository::class);
        $configurations->method('findByUser')->willReturnCallback(function () use (&$reads, $firstConfiguration): array {
            ++$reads;

            return [$firstConfiguration];
        });
        $memory = new ReadScopeMemory();
        $resolver = $this->placeResolver(memory: $memory, configurations: $configurations);
        $line = $this->lineWithPlannedStructure($firstConfiguration->getId()->toRfc4122());

        $memory->within(function () use ($resolver, $line, $firstOwner, $secondOwner): void {
            $resolver->ofStep($line, $firstOwner);
            $resolver->ofStep($line, $secondOwner);
            $resolver->ofStep($line, $firstOwner);
            $resolver->ofStep($line, $secondOwner);
        });

        self::assertSame(2, $reads);
    }

    public function testTwoStructuresOfDifferentSolarSystemsKeepTheirOwnSolarSystemNameAndAreReadOncePerSolarSystem(): void
    {
        $owner = new User();
        $inPerimeter = $this->azbelConfig();
        $inJita = $this->azbelConfig(self::SECOND_LOCATION_ID)->setName(self::SECOND_STRUCTURE_NAME)->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID);
        $memory = new ReadScopeMemory();
        $resolver = $this->placeResolver([$inPerimeter, $inJita], memory: $memory);
        $perimeterLine = $this->lineWithPlannedStructure($inPerimeter->getId()->toRfc4122());
        $jitaLine = $this->lineWithPlannedStructure($inJita->getId()->toRfc4122());

        $places = $memory->within(fn (): array => [
            $resolver->ofStep($perimeterLine, $owner),
            $resolver->ofStep($jitaLine, $owner),
            $resolver->ofStep($perimeterLine, $owner),
            $resolver->ofStep($jitaLine, $owner),
        ]);

        self::assertSame(
            [
                [self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME],
                [EveConstants::JITA_SOLAR_SYSTEM_ID, self::JITA_SYSTEM_NAME],
                [self::PERIMETER_SYSTEM_ID, self::PERIMETER_SYSTEM_NAME],
                [EveConstants::JITA_SOLAR_SYSTEM_ID, self::JITA_SYSTEM_NAME],
            ],
            array_map(static fn (ActionPlace $place): array => [$place->solarSystemId, $place->solarSystemName], $places),
        );
        self::assertSame(2, $this->placeReads['solarSystems']);
    }

    public function testSolarSystemUnknownToTheSystemsIsAnUnnamedSolarSystemReadOnceInTheScope(): void
    {
        $owner = new User();
        $unknownSystem = $this->azbelConfig()->setSolarSystemId(self::UNKNOWN_SYSTEM_ID);
        $memory = new ReadScopeMemory();
        $resolver = $this->placeResolver([$unknownSystem], memory: $memory);
        $line = $this->lineWithPlannedStructure($unknownSystem->getId()->toRfc4122());

        $places = $memory->within(fn (): array => [$resolver->ofStep($line, $owner), $resolver->ofStep($line, $owner)]);

        self::assertSame(
            [[self::UNKNOWN_SYSTEM_ID, null], [self::UNKNOWN_SYSTEM_ID, null]],
            array_map(static fn (ActionPlace $place): array => [$place->solarSystemId, $place->solarSystemName], $places),
        );
        self::assertSame(1, $this->placeReads['solarSystems']);
    }

    public function testJitaStationMissingFromTheSdeTakesItsSolarSystemNameFromTheSolarSystems(): void
    {
        $resolver = $this->resolverOverJita(null, $this->jitaSystemNamed(self::REPOSITORY_JITA_SYSTEM_NAME));

        $place = $resolver->ofMarket(SourcingMarket::Jita, new User());

        self::assertEquals(
            ActionPlace::station(EveConstants::JITA_STATION_ID, null, EveConstants::JITA_SOLAR_SYSTEM_ID, self::REPOSITORY_JITA_SYSTEM_NAME),
            $place,
        );
        self::assertSame(1, $this->systemReads);
    }

    public function testJitaStationOfTheSdeKeepsItsOwnSolarSystemNameWithoutReadingTheSolarSystems(): void
    {
        $station = (new StaStation())
            ->setStationId(EveConstants::JITA_STATION_ID)
            ->setStationName(self::JITA_STATION_NAME)
            ->setSolarSystem($this->jitaSystemNamed(self::SDE_JITA_SYSTEM_NAME));
        $resolver = $this->resolverOverJita($station, $this->jitaSystemNamed(self::REPOSITORY_JITA_SYSTEM_NAME));

        $place = $resolver->ofMarket(SourcingMarket::Jita, new User());

        self::assertEquals(
            ActionPlace::station(EveConstants::JITA_STATION_ID, self::JITA_STATION_NAME, EveConstants::JITA_SOLAR_SYSTEM_ID, self::SDE_JITA_SYSTEM_NAME),
            $place,
        );
        self::assertSame(0, $this->systemReads);
    }

    public function testJitaStationMissingFromTheSdeAndFromTheSolarSystemsHasNoNameAndIsReadOnceInTheScope(): void
    {
        $memory = new ReadScopeMemory();
        $resolver = $this->resolverOverJita(null, null, $memory);

        $places = $memory->within(fn (): array => [
            $resolver->ofMarket(SourcingMarket::Jita, new User()),
            $resolver->ofMarket(SourcingMarket::Jita, new User()),
        ]);

        self::assertEquals(ActionPlace::station(EveConstants::JITA_STATION_ID, null, EveConstants::JITA_SOLAR_SYSTEM_ID, null), $places[0]);
        self::assertEquals($places[0], $places[1]);
        self::assertSame(1, $this->stationReads);
        self::assertSame(1, $this->systemReads);
    }

    private function resolverOverJita(?StaStation $jitaStation, ?MapSolarSystem $jitaSystem, ?ReadScopeMemory $memory = null): ActionPlaceResolver
    {
        $stations = $this->createStub(StaStationRepository::class);
        $stations->method('findByStationId')->willReturnCallback(function () use ($jitaStation): ?StaStation {
            ++$this->stationReads;

            return $jitaStation;
        });
        $systems = $this->createStub(MapSolarSystemRepository::class);
        $systems->method('findBySolarSystemId')->willReturnCallback(function () use ($jitaSystem): ?MapSolarSystem {
            ++$this->systemReads;

            return $jitaSystem;
        });

        return new ActionPlaceResolver(
            $stations,
            $this->createStub(CachedStructureRepository::class),
            $this->createStub(IndustryStructureConfigRepository::class),
            $systems,
            $memory ?? new ReadScopeMemory(),
        );
    }

    private function jitaSystemNamed(string $name): MapSolarSystem
    {
        return (new MapSolarSystem())->setSolarSystemId(EveConstants::JITA_SOLAR_SYSTEM_ID)->setSolarSystemName($name);
    }

    private function lineWithPlannedStructure(string $plannedStructureId): IndustryProjectBomLine
    {
        $project = $this->workshopProject('Batch', ProjectStatus::InProgress, new User());

        return $this->jobOf($project, 12_005, 'Ishtar', 'final', 4, 4, 0)->setPlannedStructureId($plannedStructureId);
    }
}
