<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Entity\Sde\DgmTypeAttribute;
use App\Industry\Infrastructure\Sde\DogmaAttributeValues;
use App\Industry\Infrastructure\Sde\SdeTypeSkillRequirements;
use App\Repository\Sde\DgmTypeAttributeRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(SdeTypeSkillRequirements::class)]
#[Group('issue-2219')]
final class SdeTypeSkillRequirementsTest extends TestCase
{
    private const int HEAVY_MISSILE_LAUNCHER = 2410;
    private const int ARMOR_REPAIRER = 3540;
    private const int DAMAGE_CONTROL = 2046;
    private const int SHIELD_EXTENDER = 380;
    private const int TYPE_WITH_A_SKILL_WITHOUT_LEVEL = 9100;
    private const int TYPE_WITHOUT_REQUIREMENT = 9200;

    private const int REQUIRED_SKILL_1 = 182;
    private const int REQUIRED_SKILL_2 = 183;
    private const int REQUIRED_SKILL_3 = 184;
    private const int REQUIRED_SKILL_4 = 1285;
    private const int REQUIRED_SKILL_5 = 1289;
    private const int REQUIRED_SKILL_6 = 1290;
    private const int REQUIRED_SKILL_1_LEVEL = 277;
    private const int REQUIRED_SKILL_2_LEVEL = 278;
    private const int REQUIRED_SKILL_3_LEVEL = 279;
    private const int REQUIRED_SKILL_4_LEVEL = 1286;
    private const int REQUIRED_SKILL_5_LEVEL = 1287;
    private const int REQUIRED_SKILL_6_LEVEL = 1288;

    private const int MISSILE_LAUNCHER_OPERATION = 3319;
    private const int HEAVY_MISSILES = 25719;
    private const int SPACESHIP_COMMAND = 3327;
    private const int MECHANICS = 3392;
    private const int ENGINEERING = 3413;
    private const int SHIELD_OPERATION = 3416;

    public function testEachRequiredSkillSlotIsPairedWithItsOwnLevelSlot(): void
    {
        $requirements = $this->requirements()->of(self::HEAVY_MISSILE_LAUNCHER);

        self::assertSame(
            [
                ['skillId' => self::MISSILE_LAUNCHER_OPERATION, 'level' => 1],
                ['skillId' => self::HEAVY_MISSILES, 'level' => 2],
                ['skillId' => self::SPACESHIP_COMMAND, 'level' => 3],
                ['skillId' => self::MECHANICS, 'level' => 4],
                ['skillId' => self::ENGINEERING, 'level' => 5],
                ['skillId' => self::SHIELD_OPERATION, 'level' => 3],
            ],
            $requirements,
        );
    }

    public function testATypeWithOneRequiredSkillGivesOnlyThatSkillAndNeverTheRequirementsOfAnotherType(): void
    {
        self::assertSame([['skillId' => self::MECHANICS, 'level' => 2]], $this->requirements()->of(self::ARMOR_REPAIRER));
        self::assertSame([['skillId' => self::ENGINEERING, 'level' => 1]], $this->requirements()->of(self::DAMAGE_CONTROL));
    }

    public function testATypeWithoutRequiredSkillAsksForNothing(): void
    {
        self::assertSame([], $this->requirements()->of(self::TYPE_WITHOUT_REQUIREMENT));
        self::assertSame([], $this->requirements()->of(self::SHIELD_EXTENDER));
    }

    public function testRequiredSkillWithoutItsLevelIsAnInconsistentSdeAndNotADefaultLevel(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        $this->requirements()->of(self::TYPE_WITH_A_SKILL_WITHOUT_LEVEL);
    }

    private function requirements(): SdeTypeSkillRequirements
    {
        $valuesByType = [
            self::HEAVY_MISSILE_LAUNCHER => [
                self::REQUIRED_SKILL_1 => self::MISSILE_LAUNCHER_OPERATION, self::REQUIRED_SKILL_1_LEVEL => 1,
                self::REQUIRED_SKILL_2 => self::HEAVY_MISSILES, self::REQUIRED_SKILL_2_LEVEL => 2,
                self::REQUIRED_SKILL_3 => self::SPACESHIP_COMMAND, self::REQUIRED_SKILL_3_LEVEL => 3,
                self::REQUIRED_SKILL_4 => self::MECHANICS, self::REQUIRED_SKILL_4_LEVEL => 4,
                self::REQUIRED_SKILL_5 => self::ENGINEERING, self::REQUIRED_SKILL_5_LEVEL => 5,
                self::REQUIRED_SKILL_6 => self::SHIELD_OPERATION, self::REQUIRED_SKILL_6_LEVEL => 3,
            ],
            self::ARMOR_REPAIRER => [self::REQUIRED_SKILL_1 => self::MECHANICS, self::REQUIRED_SKILL_1_LEVEL => 2],
            self::DAMAGE_CONTROL => [self::REQUIRED_SKILL_1 => self::ENGINEERING, self::REQUIRED_SKILL_1_LEVEL => 1],
            self::TYPE_WITH_A_SKILL_WITHOUT_LEVEL => [self::REQUIRED_SKILL_2 => self::MECHANICS],
            self::TYPE_WITHOUT_REQUIREMENT => [],
            self::SHIELD_EXTENDER => [],
        ];

        $attributes = $this->createStub(DgmTypeAttributeRepository::class);
        $attributes->method('findBy')->willReturnCallback(
            static function (array $criteria) use ($valuesByType): array {
                $rows = [];
                foreach ($valuesByType[$criteria['typeId']] ?? [] as $attributeId => $value) {
                    if (\in_array($attributeId, $criteria['attributeId'], true)) {
                        $rows[] = (new DgmTypeAttribute())->setTypeId($criteria['typeId'])->setAttributeId($attributeId)->setValueInt($value);
                    }
                }

                return $rows;
            },
        );

        return new SdeTypeSkillRequirements(new DogmaAttributeValues($attributes));
    }
}
