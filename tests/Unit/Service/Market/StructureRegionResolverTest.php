<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Market;

use App\Entity\CachedStructure;
use App\Entity\Sde\MapSolarSystem;
use App\Repository\CachedStructureRepository;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Market\StructureRegionResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-2155')]
#[CoversClass(StructureRegionResolver::class)]
final class StructureRegionResolverTest extends TestCase
{
    private const int STRUCTURE_ID = 1035466617946;
    private const int SOLAR_SYSTEM_ID = 30000142;
    private const int REGION_ID = 10000002;

    public function testRegionOfAStructureIsTheRegionOfItsSolarSystem(): void
    {
        $structure = $this->createStub(CachedStructure::class);
        $structure->method('getSolarSystemId')->willReturn(self::SOLAR_SYSTEM_ID);
        $solarSystem = $this->createStub(MapSolarSystem::class);
        $solarSystem->method('getRegionId')->willReturn(self::REGION_ID);

        $structures = $this->createStub(CachedStructureRepository::class);
        $structures->method('findByStructureId')->willReturnCallback(
            static fn (int $structureId): ?CachedStructure => self::STRUCTURE_ID === $structureId ? $structure : null,
        );
        $solarSystems = $this->createStub(MapSolarSystemRepository::class);
        $solarSystems->method('find')->willReturnCallback(
            static fn (int $solarSystemId): ?MapSolarSystem => self::SOLAR_SYSTEM_ID === $solarSystemId ? $solarSystem : null,
        );

        $this->assertSame(self::REGION_ID, (new StructureRegionResolver($structures, $solarSystems))->regionIdOf(self::STRUCTURE_ID));
    }

    public function testUnknownStructureHasNoRegion(): void
    {
        $structures = $this->createStub(CachedStructureRepository::class);
        $structures->method('findByStructureId')->willReturn(null);

        $this->assertNull((new StructureRegionResolver($structures, $this->createStub(MapSolarSystemRepository::class)))->regionIdOf(self::STRUCTURE_ID));
    }

    public function testStructureWithoutSolarSystemHasNoRegion(): void
    {
        $structure = $this->createStub(CachedStructure::class);
        $structure->method('getSolarSystemId')->willReturn(null);
        $structures = $this->createStub(CachedStructureRepository::class);
        $structures->method('findByStructureId')->willReturn($structure);

        $this->assertNull((new StructureRegionResolver($structures, $this->createStub(MapSolarSystemRepository::class)))->regionIdOf(self::STRUCTURE_ID));
    }
}
