<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Domain;

use App\Industry\Domain\InventionSkills;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventionSkills::class)]
#[Group('issue-1711')]
final class InventionSkillsTest extends TestCase
{
    public function testAnInventorWithoutSkillHasEverySkillAtLevelZero(): void
    {
        $skills = new InventionSkills();

        $this->assertSame(0, $skills->firstScience);
        $this->assertSame(0, $skills->secondScience);
        $this->assertSame(0, $skills->encryption);
    }
}
