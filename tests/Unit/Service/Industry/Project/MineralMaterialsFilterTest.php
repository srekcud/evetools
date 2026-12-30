<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Constant\EveConstants;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Industry\Application\MaterialToSource;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Quantity;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\MineralMaterialsFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(MineralMaterialsFilter::class)]
#[Group('issue-2066')]
final class MineralMaterialsFilterTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int CADMIUM = 16_647;
    private const int UNKNOWN_TYPE = 999_999;
    private const int MOON_GOO_GROUP_ID = 427;

    public function testKeepsOnlyTheMaterialsWhoseTypeIsInTheMineralGroup(): void
    {
        $types = $this->createMock(InvTypeRepository::class);
        $types->expects(self::once())->method('findByTypeIds')->with([self::TRITANIUM, self::CADMIUM])->willReturn([
            self::TRITANIUM => $this->typeInGroup(self::TRITANIUM, EveConstants::MINERAL_GROUP_ID),
            self::CADMIUM => $this->typeInGroup(self::CADMIUM, self::MOON_GOO_GROUP_ID),
        ]);
        $tritanium = new MaterialToSource(self::TRITANIUM, new Quantity(100), ActivityKind::Manufacturing);
        $cadmium = new MaterialToSource(self::CADMIUM, new Quantity(50), ActivityKind::Manufacturing);

        self::assertSame([$tritanium], (new MineralMaterialsFilter($types))->of([$tritanium, $cadmium]));
    }

    public function testMaterialWhoseTypeIsUnknownToTheSdeIsNotAMineral(): void
    {
        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findByTypeIds')->willReturn([]);

        self::assertSame([], (new MineralMaterialsFilter($types))->of([new MaterialToSource(self::UNKNOWN_TYPE, new Quantity(1), ActivityKind::Manufacturing)]));
    }

    public function testNoMaterialReadsNoType(): void
    {
        $types = $this->createMock(InvTypeRepository::class);
        $types->expects(self::never())->method('findByTypeIds');

        self::assertSame([], (new MineralMaterialsFilter($types))->of([]));
    }

    private function typeInGroup(int $typeId, int $groupId): InvType
    {
        return (new InvType())->setTypeId($typeId)->setTypeName('Type '.$typeId)->setGroup((new InvGroup())->setGroupId($groupId));
    }
}
