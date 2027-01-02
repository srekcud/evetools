<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\MaterialOverhead;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(MaterialOverhead::class)]
#[Group('issue-2214')]
final class MaterialOverheadTest extends TestCase
{
    private const int POWER_CORE = 101;
    private const int CONDUITS = 102;
    private const int NEXUS = 103;
    private const int HULL_PLATE = 104;

    public function testAMaterialNeedingMoreUnitsWhenSplitIsListedWithItsExtraAndItsBomQuantity(): void
    {
        $overheads = MaterialOverhead::between([self::POWER_CORE => 27], [self::POWER_CORE => 30]);

        self::assertEquals([new MaterialOverhead(self::POWER_CORE, 3, 27)], $overheads);
    }

    public function testMaterialsAreSortedByDecreasingRelativeOverhead(): void
    {
        $overheads = MaterialOverhead::between(
            [self::NEXUS => 126, self::POWER_CORE => 54, self::CONDUITS => 90],
            [self::NEXUS => 127, self::POWER_CORE => 60, self::CONDUITS => 93],
        );

        self::assertEquals(
            [new MaterialOverhead(self::POWER_CORE, 6, 54), new MaterialOverhead(self::CONDUITS, 3, 90), new MaterialOverhead(self::NEXUS, 1, 126)],
            $overheads,
        );
    }

    public function testMaterialsWithoutExtraUnitAreLeftOut(): void
    {
        $overheads = MaterialOverhead::between(
            [self::POWER_CORE => 27, self::HULL_PLATE => 10],
            [self::POWER_CORE => 30, self::HULL_PLATE => 10],
        );

        self::assertEquals([new MaterialOverhead(self::POWER_CORE, 3, 27)], $overheads);
    }

    public function testNoOverheadWhenBothQuantitiesAreTheSame(): void
    {
        self::assertSame([], MaterialOverhead::between([self::HULL_PLATE => 10], [self::HULL_PLATE => 10]));
    }

    public function testTheRelativeOverheadDecidesTheOrderNotTheAbsoluteQuantities(): void
    {
        $overheads = MaterialOverhead::between(
            [self::HULL_PLATE => 100, self::NEXUS => 10],
            [self::HULL_PLATE => 102, self::NEXUS => 11],
        );

        self::assertEquals([new MaterialOverhead(self::NEXUS, 1, 10), new MaterialOverhead(self::HULL_PLATE, 2, 100)], $overheads);
    }

    public function testMaterialsWithTheSameRelativeOverheadAreSortedByTypeId(): void
    {
        $overheads = MaterialOverhead::between(
            [self::HULL_PLATE => 20, self::CONDUITS => 10],
            [self::HULL_PLATE => 22, self::CONDUITS => 11],
        );

        self::assertEquals([new MaterialOverhead(self::CONDUITS, 1, 10), new MaterialOverhead(self::HULL_PLATE, 2, 20)], $overheads);
    }

    public function testAMaterialOfTheSplitMissingFromTheBomJobsIsAnError(): void
    {
        $this->expectException(\LogicException::class);

        MaterialOverhead::between([self::POWER_CORE => 27], [self::POWER_CORE => 30, self::NEXUS => 5]);
    }
}
