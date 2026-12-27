<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\Sde\DgmTypeAttribute;
use App\Entity\Sde\InvCategory;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\InvTypeMaterial;

trait SeedsCompressedOres
{
    private const int MINERAL_GROUP_ID = 18;
    private const int MATERIAL_CATEGORY_ID = 4;
    private const int ORE_CATEGORY_ID = 25;
    private const int SKILL_CATEGORY_ID = 16;
    private const int OTHER_ORE_FIXTURE_CATEGORY_ID = 991_804_030;
    private const int ORE_FIXTURE_GROUP_ID = 991_804_025;
    private const int OTHER_FIXTURE_GROUP_ID = 991_804_030;
    private const int SKILL_FIXTURE_GROUP_ID = 991_804_016;
    private const int MOON_MATERIAL_FIXTURE_GROUP_ID = 991_804_427;
    private const int REPROCESSING_SKILL_ATTRIBUTE_ID = 790;

    private function seedMineral(int $typeId, string $name, ?float $volume): void
    {
        $this->persistType($typeId, $name, $this->fixtureGroup(self::MINERAL_GROUP_ID, self::MATERIAL_CATEGORY_ID, 'Mineral'), $volume, null);
    }

    private function seedNonMineralOutput(int $typeId, string $name): void
    {
        $this->persistType($typeId, $name, $this->fixtureGroup(self::MOON_MATERIAL_FIXTURE_GROUP_ID, self::MATERIAL_CATEGORY_ID, 'Moon Materials Fixture'), 0.5, null);
    }

    private function seedOreProcessingSkill(int $typeId, string $name): void
    {
        $this->persistType($typeId, $name, $this->fixtureGroup(self::SKILL_FIXTURE_GROUP_ID, self::SKILL_CATEGORY_ID, 'Skill Fixture'), null, null);
    }

    private function seedCompressedOre(
        int $typeId,
        string $name,
        int $lotSize,
        float $volume,
        int $oreProcessingSkillTypeId,
        array $mineralQuantitiesPerLot,
        bool $published = true,
        int $categoryId = self::ORE_CATEGORY_ID,
    ): void {
        $group = $this->fixtureGroup(
            self::ORE_CATEGORY_ID === $categoryId ? self::ORE_FIXTURE_GROUP_ID : self::OTHER_FIXTURE_GROUP_ID,
            $categoryId,
            'Ore Fixture',
        );
        $this->persistType($typeId, $name, $group, $volume, $lotSize, $published);
        $this->em->persist((new DgmTypeAttribute())->setTypeId($typeId)->setAttributeId(self::REPROCESSING_SKILL_ATTRIBUTE_ID)->setValueInt($oreProcessingSkillTypeId));
        foreach ($mineralQuantitiesPerLot as $outputTypeId => $quantity) {
            $this->em->persist((new InvTypeMaterial())->setTypeId($typeId)->setMaterialTypeId($outputTypeId)->setQuantity($quantity));
        }
    }

    private function fixtureGroup(int $groupId, int $categoryId, string $name): InvGroup
    {
        $group = $this->em->find(InvGroup::class, $groupId);
        if (null !== $group) {
            return $group;
        }

        $category = $this->em->find(InvCategory::class, $categoryId);
        if (null === $category) {
            $category = (new InvCategory())->setCategoryId($categoryId)->setCategoryName($name.' Category')->setPublished(true);
            $this->em->persist($category);
        }
        $group = (new InvGroup())->setGroupId($groupId)->setGroupName($name)->setCategory($category)->setPublished(true);
        $this->em->persist($group);

        return $group;
    }

    private function persistType(int $typeId, string $name, InvGroup $group, ?float $volume, ?int $lotSize, bool $published = true): void
    {
        $type = $this->em->find(InvType::class, $typeId) ?? new InvType();
        $type->setTypeId($typeId)->setTypeName($name)->setGroup($group)->setVolume($volume)->setPortionSize($lotSize)->setPublished($published);
        $this->em->persist($type);
    }
}
