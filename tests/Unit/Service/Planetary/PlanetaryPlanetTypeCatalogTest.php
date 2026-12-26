<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Planetary;

use App\Exception\PlanetaryCommandCenterMissingFromSdeException;
use App\Exception\PlanetaryInstallationAttributeMissingException;
use App\Exception\PlanetaryInstallationNameUnrecognizedException;
use App\Exception\PlanetaryLinkMissingFromSdeException;
use App\Exception\PlanetaryPlanetTypeMissingFromSdeException;
use App\Service\Planetary\PlanetaryPlanetTypeCatalog;
use App\Tests\Unit\Support\StubsPlanetaryTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryPlanetTypeCatalog::class)]
#[Group('issue-1403')]
final class PlanetaryPlanetTypeCatalogTest extends TestCase
{
    use StubsPlanetaryTypes;

    public function testTheLinkIsReadFromItsGroupWithItsBaseLoadsLoadsPerKmAndLevelModifiers(): void
    {
        $link = $this->catalogOver(self::planetaryTypeTable())->build()['link'];

        $this->assertSame(
            ['typeId' => self::LINK, 'cpu' => 15, 'pg' => 10, 'cpuPerKm' => 0.2, 'pgPerKm' => 0.15, 'cpuLevelModifier' => 1.4, 'pgLevelModifier' => 1.2],
            $link,
        );
    }

    public function testASdeWithoutLinkRaisesAnErrorInsteadOfPlanningWithoutLinkLoads(): void
    {
        $table = self::planetaryTypeTable();
        unset($table['types'][self::LINK], $table['attributes'][self::LINK]);

        $this->expectException(PlanetaryLinkMissingFromSdeException::class);

        $this->catalogOver($table)->build();
    }

    public function testALinkWithoutALevelModifierRaisesAnErrorNamingTheAttribute(): void
    {
        $table = self::planetaryTypeTable();
        unset($table['attributes'][self::LINK][self::CPU_LOAD_LEVEL_MODIFIER]);

        $this->expectException(PlanetaryInstallationAttributeMissingException::class);
        $this->expectExceptionMessage('cpuLoadLevelModifier');

        $this->catalogOver($table)->build();
    }

    public function testPlanetsAreReadOnTheLaunchpadsAndSortedByNameWithTheLaunchpadLimits(): void
    {
        $planetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['planetTypes'];

        $this->assertSame(['Barren', 'Gas', 'Ice'], array_column($planetTypes, 'name'));
        $this->assertSame([
            ['cpu' => 3_600, 'pg' => 700, 'capacity' => 10_000.0],
            ['cpu' => 3_400, 'pg' => 650, 'capacity' => 8_000.0],
            ['cpu' => 3_200, 'pg' => 600, 'capacity' => 12_000.0],
        ], array_map($this->withoutTypeId(...), array_column($planetTypes, 'launchpad')));
    }

    public function testEachPlanetTypeExposesTheTypeIdOfItsPlanetAndOfItsLaunchpad(): void
    {
        $planetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['planetTypes'];

        $this->assertSame(['Barren', 'Gas', 'Ice'], array_column($planetTypes, 'name'));
        $this->assertSame([self::BARREN_PLANET, self::GAS_PLANET, self::ICE_PLANET], array_column($planetTypes, 'typeId'));
        $this->assertSame(
            [self::BARREN_LAUNCHPAD, self::GAS_LAUNCHPAD, self::ICE_LAUNCHPAD],
            array_column(array_column($planetTypes, 'launchpad'), 'typeId'),
        );
    }

    public function testWhenTwoPlanetTypesOfTheSdeShareANameTheSmallestTypeIdWins(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][self::BARREN_PLANET_WITH_THE_SAME_NAME] = ['name' => 'Planet (Barren)', 'group' => self::PLANETS_GROUP_ID, 'capacity' => null];

        $planetTypes = $this->catalogOver($table)->build()['planetTypes'];

        $this->assertSame(self::BARREN_PLANET, $planetTypes[0]['typeId']);
        $this->assertSame(self::GAS_PLANET, $planetTypes[1]['typeId']);
    }

    public function testThePlanetTypeIsFoundByNameAmongThePlanetsGroupOnly(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][self::BARREN_PLANET] = ['name' => 'Planet (Barren)', 'group' => self::COMMAND_CENTERS_GROUP_ID, 'capacity' => null];

        $this->expectException(PlanetaryPlanetTypeMissingFromSdeException::class);
        $this->expectExceptionMessage('Barren');

        $this->catalogOver($table)->build();
    }

    public function testALaunchpadPlanetWithoutPlanetTypeInTheSdeRaisesAnErrorNamingThePlanet(): void
    {
        $table = self::planetaryTypeTable();
        unset($table['types'][self::ICE_PLANET]);

        $this->expectException(PlanetaryPlanetTypeMissingFromSdeException::class);
        $this->expectExceptionMessage('Ice');

        $this->catalogOver($table)->build();
    }

    public function testTheCommandCenterOfAPlanetIsTheOneWithTheHighestCpuOutput(): void
    {
        $planetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['planetTypes'];

        $this->assertSame([
            ['cpu' => 25_415, 'pg' => 19_000],
            ['cpu' => 22_750, 'pg' => 17_250],
            ['cpu' => 20_500, 'pg' => 15_000],
        ], array_column($planetTypes, 'commandCenter'));
    }

    public function testTheCommandCenterWithTheHighestCpuWinsEvenWhenAWeakerOneHasASmallerAndALargerTypeId(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][91_600] = $table['types'][self::ELITE_GAS_COMMAND_CENTER];
        $table['attributes'][91_600] = $table['attributes'][self::ELITE_GAS_COMMAND_CENTER];
        unset($table['types'][self::ELITE_GAS_COMMAND_CENTER], $table['attributes'][self::ELITE_GAS_COMMAND_CENTER]);
        $table['types'][91_700] = ['name' => 'Limited Gas Command Center', 'group' => self::COMMAND_CENTERS_GROUP_ID, 'capacity' => null];
        $table['attributes'][91_700] = [self::CPU_OUTPUT => 6_000, self::POWER_OUTPUT => 7_000];

        $planetTypes = $this->catalogOver($table)->build()['planetTypes'];

        $this->assertSame(['cpu' => 22_750, 'pg' => 17_250], $planetTypes[1]['commandCenter']);
    }

    public function testACommandCenterWithMorePowerGridButLessCpuDoesNotWin(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][91_800] = ['name' => 'Overcharged Gas Command Center', 'group' => self::COMMAND_CENTERS_GROUP_ID, 'capacity' => null];
        $table['attributes'][91_800] = [self::CPU_OUTPUT => 10_000, self::POWER_OUTPUT => 30_000];

        $planetTypes = $this->catalogOver($table)->build()['planetTypes'];

        $this->assertSame(['cpu' => 22_750, 'pg' => 17_250], $planetTypes[1]['commandCenter']);
    }

    public function testPlanetsAreSortedByNameWhateverTheOrderOfTheLaunchpadsInTheSde(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][91_999] = $table['types'][self::BARREN_LAUNCHPAD];
        $table['attributes'][91_999] = $table['attributes'][self::BARREN_LAUNCHPAD];
        unset($table['types'][self::BARREN_LAUNCHPAD], $table['attributes'][self::BARREN_LAUNCHPAD]);

        $planetTypes = $this->catalogOver($table)->build()['planetTypes'];

        $this->assertSame(['Barren', 'Gas', 'Ice'], array_column($planetTypes, 'name'));
        $this->assertSame(['cpu' => 3_600, 'pg' => 700, 'capacity' => 10_000.0], $this->withoutTypeId($planetTypes[0]['launchpad']));
        $this->assertSame(91_999, $planetTypes[0]['launchpad']['typeId']);
    }

    public function testExtractionPlanetTypesAreSortedByResourceAndPlanetWhateverTheOrderOfTheExtractorsInTheSde(): void
    {
        $table = self::planetaryTypeTable();
        foreach ([91_542 => 91_499, 91_545 => 91_500] as $previousTypeId => $earlierTypeId) {
            $table['types'][$earlierTypeId] = $table['types'][$previousTypeId];
            $table['attributes'][$earlierTypeId] = $table['attributes'][$previousTypeId];
            unset($table['types'][$previousTypeId], $table['attributes'][$previousTypeId]);
        }

        $extractionPlanetTypes = $this->catalogOver($table)->build()['extractionPlanetTypes'];

        $this->assertSame([
            ['typeId' => self::AQUEOUS_LIQUIDS_P0, 'planetTypes' => ['Barren', 'Gas']],
            ['typeId' => self::BASE_METALS_P0, 'planetTypes' => ['Barren', 'Ice']],
        ], $extractionPlanetTypes);
    }

    public function testFacilitiesAreMatchedBySuffixAndAMissingOneStaysNull(): void
    {
        $planetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['planetTypes'];

        $this->assertSame([
            ['basic' => ['cpu' => 200, 'pg' => 800], 'advanced' => ['cpu' => 500, 'pg' => 700], 'highTech' => ['cpu' => 1_100, 'pg' => 400]],
            ['basic' => ['cpu' => 250, 'pg' => 750], 'advanced' => ['cpu' => 550, 'pg' => 650], 'highTech' => null],
            ['basic' => null, 'advanced' => ['cpu' => 450, 'pg' => 600], 'highTech' => null],
        ], array_map(
            fn (array $facilities): array => array_map(fn (?array $facility): ?array => $facility === null ? null : $this->withoutTypeId($facility), $facilities),
            array_column($planetTypes, 'facilities'),
        ));
    }

    public function testEachFacilityExposesItsTypeIdAndAMissingOneStaysNullWithoutTypeId(): void
    {
        $planetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['planetTypes'];

        $this->assertSame(self::BARREN_BASIC_FACILITY, $planetTypes[0]['facilities']['basic']['typeId']);
        $this->assertSame(self::BARREN_ADVANCED_FACILITY, $planetTypes[0]['facilities']['advanced']['typeId']);
        $this->assertSame(self::BARREN_HIGH_TECH_PLANT, $planetTypes[0]['facilities']['highTech']['typeId']);
        $this->assertSame(self::GAS_BASIC_FACILITY, $planetTypes[1]['facilities']['basic']['typeId']);
        $this->assertSame(self::GAS_ADVANCED_FACILITY, $planetTypes[1]['facilities']['advanced']['typeId']);
        $this->assertArrayHasKey('highTech', $planetTypes[1]['facilities']);
        $this->assertNull($planetTypes[1]['facilities']['highTech']);
        $this->assertArrayHasKey('basic', $planetTypes[2]['facilities']);
        $this->assertNull($planetTypes[2]['facilities']['basic']);
        $this->assertSame(self::ICE_ADVANCED_FACILITY, $planetTypes[2]['facilities']['advanced']['typeId']);
        $this->assertNull($planetTypes[2]['facilities']['highTech']);
    }

    public function testEachRawResourceListsTheSortedPlanetTypesOfItsExtractorsWithoutDuplicateAndAResourceWithoutExtractorIsAbsent(): void
    {
        $extractionPlanetTypes = $this->catalogOver(self::planetaryTypeTable())->build()['extractionPlanetTypes'];

        $this->assertSame([
            ['typeId' => self::AQUEOUS_LIQUIDS_P0, 'planetTypes' => ['Barren', 'Gas']],
            ['typeId' => self::BASE_METALS_P0, 'planetTypes' => ['Barren', 'Ice']],
        ], $extractionPlanetTypes);
    }

    public function testWithoutAnyLaunchpadBothListsAreEmptyInsteadOfFailing(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'] = array_filter($table['types'], static fn (array $definition): bool => $definition['group'] !== self::SPACEPORTS_GROUP_ID);

        $this->assertSame(['planetTypes' => [], 'extractionPlanetTypes' => [], 'link' => null], $this->catalogOver($table)->build());
    }

    public function testALaunchpadPlanetWithoutCommandCenterRaisesAnErrorNamingThePlanet(): void
    {
        $table = self::planetaryTypeTable();
        foreach ([91_522, 91_523] as $iceCommandCenter) {
            unset($table['types'][$iceCommandCenter], $table['attributes'][$iceCommandCenter]);
        }

        $this->expectException(PlanetaryCommandCenterMissingFromSdeException::class);
        $this->expectExceptionMessage('Ice');

        $this->catalogOver($table)->build();
    }

    public static function missingAttributes(): iterable
    {
        yield 'command center cpu output absent' => [self::ELITE_BARREN_COMMAND_CENTER, 'cpuOutput', self::CPU_OUTPUT, false];
        yield 'command center power output absent' => [self::ELITE_BARREN_COMMAND_CENTER, 'powerOutput', self::POWER_OUTPUT, false];
        yield 'launchpad cpu load absent' => [self::BARREN_LAUNCHPAD, 'cpuLoad', self::CPU_LOAD, false];
        yield 'launchpad power load absent' => [self::BARREN_LAUNCHPAD, 'powerLoad', self::POWER_LOAD, false];
        yield 'installation cpu load absent' => [self::BARREN_ADVANCED_FACILITY, 'cpuLoad', self::CPU_LOAD, false];
        yield 'installation power load absent' => [self::BARREN_ADVANCED_FACILITY, 'powerLoad', self::POWER_LOAD, false];
        yield 'extractor harvester type absent' => [self::BARREN_AQUEOUS_EXTRACTOR, 'harvesterType', self::HARVESTER_TYPE, false];
        yield 'command center cpu output null' => [self::ELITE_BARREN_COMMAND_CENTER, 'cpuOutput', self::CPU_OUTPUT, true];
        yield 'extractor harvester type null' => [self::BARREN_AQUEOUS_EXTRACTOR, 'harvesterType', self::HARVESTER_TYPE, true];
    }

    #[DataProvider('missingAttributes')]
    public function testAnAbsentOrNullAttributeRaisesAnErrorNamingTheTypeAndTheAttribute(int $typeId, string $attributeName, int $attributeId, bool $isNull): void
    {
        $table = self::planetaryTypeTable(withLowerCommandCenters: false);
        if ($isNull) {
            $table['attributes'][$typeId][$attributeId] = null;
        } else {
            unset($table['attributes'][$typeId][$attributeId]);
        }

        $this->expectException(PlanetaryInstallationAttributeMissingException::class);
        $this->expectExceptionMessage(sprintf('Attribute %s of planetary installation type %d', $attributeName, $typeId));

        $this->catalogOver($table)->build();
    }

    public function testALaunchpadWithoutCapacityRaisesAnErrorNamingTheTypeAndTheCapacity(): void
    {
        $table = self::planetaryTypeTable(withLowerCommandCenters: false);
        $table['types'][self::BARREN_LAUNCHPAD]['capacity'] = null;

        $this->expectException(PlanetaryInstallationAttributeMissingException::class);
        $this->expectExceptionMessage(sprintf('Attribute capacity of planetary installation type %d', self::BARREN_LAUNCHPAD));

        $this->catalogOver($table)->build();
    }

    public function testASpaceportThatIsNotNamedLikeALaunchpadRaisesAnErrorNamingIt(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][91_599] = ['name' => 'Barren Spaceport', 'group' => self::SPACEPORTS_GROUP_ID, 'capacity' => 10_000.0];
        $table['attributes'][91_599] = [self::CPU_LOAD => 3_600, self::POWER_LOAD => 700];

        $this->expectException(PlanetaryInstallationNameUnrecognizedException::class);
        $this->expectExceptionMessage('Barren Spaceport');

        $this->catalogOver($table)->build();
    }

    public function testAnExtractorWhosePlanetIsNotOneOfTheLaunchpadsRaisesAnErrorNamingIt(): void
    {
        $table = self::planetaryTypeTable();
        $table['types'][91_598] = ['name' => 'Zeta Heavy Metals Extractor', 'group' => self::EXTRACTORS_GROUP_ID, 'capacity' => null];
        $table['attributes'][91_598] = [self::HARVESTER_TYPE => 91_003];

        $this->expectException(PlanetaryInstallationNameUnrecognizedException::class);
        $this->expectExceptionMessage('Zeta Heavy Metals Extractor');

        $this->catalogOver($table)->build();
    }

    private function withoutTypeId(array $installation): array
    {
        unset($installation['typeId']);

        return $installation;
    }

    private function catalogOver(array $table): PlanetaryPlanetTypeCatalog
    {
        [$invTypeRepository, $attributeRepository] = $this->planetaryTypeRepositories($table);

        return new PlanetaryPlanetTypeCatalog($invTypeRepository, $attributeRepository);
    }
}
