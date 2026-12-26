<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Character;
use App\Industry\Application\InventionSkillLevels;
use App\Industry\Domain\InventionSkills;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\Project\InventorPlanningFallback;
use App\Service\Industry\Project\ProjectInventorSkills;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectInventorSkills::class)]
#[Group('issue-1711')]
final class ProjectInventorSkillsTest extends TestCase
{
    private const int PRODUCT_TYPE_ID = 22_456;
    private const int RELIC_TYPE_ID = 990_007;

    public function testWithoutInventorThePlanIgnoresTheSkillsAndSaysSo(): void
    {
        $inventorSkills = $this->createMock(InventorSkills::class);
        $inventorSkills->expects($this->never())->method('levelsFor');

        $planning = (new ProjectInventorSkills($inventorSkills))->planningOf(null, self::PRODUCT_TYPE_ID, null);

        $this->assertEquals(new InventionSkills(0, 0, 0), $planning->skills);
        $this->assertSame(InventorPlanningFallback::NoInventor, $planning->fallback);
    }

    public function testKnownLevelsOfTheInventorArePlannedWithoutFallback(): void
    {
        $inventor = new Character();
        $inventorSkills = $this->createMock(InventorSkills::class);
        $inventorSkills->expects($this->once())->method('levelsFor')->with(self::PRODUCT_TYPE_ID, $inventor, self::RELIC_TYPE_ID)->willReturn(new InventionSkillLevels(4, 4, 3));

        $planning = (new ProjectInventorSkills($inventorSkills))->planningOf($inventor, self::PRODUCT_TYPE_ID, self::RELIC_TYPE_ID);

        $this->assertEquals(new InventionSkills(4, 4, 3), $planning->skills);
        $this->assertSame(InventorPlanningFallback::None, $planning->fallback);
    }

    public function testUnknownLevelsFallBackToNoSkillAndAreNotMistakenForZero(): void
    {
        $inventorSkills = $this->createStub(InventorSkills::class);
        $inventorSkills->method('levelsFor')->willReturn(new InventionSkillLevels(4, null, 3));

        $planning = (new ProjectInventorSkills($inventorSkills))->planningOf(new Character(), self::PRODUCT_TYPE_ID, null);

        $this->assertEquals(new InventionSkills(0, 0, 0), $planning->skills);
        $this->assertSame(InventorPlanningFallback::UnknownSkills, $planning->fallback);
    }
}
