<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Industry\Application\TypeSkillRequirements;

final readonly class SdeTypeSkillRequirements implements TypeSkillRequirements
{
    private const array LEVEL_ATTRIBUTE_BY_SKILL_ATTRIBUTE = [
        182 => 277,
        183 => 278,
        184 => 279,
        1285 => 1286,
        1289 => 1287,
        1290 => 1288,
    ];

    public function __construct(private DogmaAttributeValues $dogmaAttributeValues)
    {
    }

    public function of(int $typeId): array
    {
        $attributeIds = [...array_keys(self::LEVEL_ATTRIBUTE_BY_SKILL_ATTRIBUTE), ...array_values(self::LEVEL_ATTRIBUTE_BY_SKILL_ATTRIBUTE)];
        $values = $this->dogmaAttributeValues->of($typeId, $attributeIds);

        $requirements = [];
        foreach (self::LEVEL_ATTRIBUTE_BY_SKILL_ATTRIBUTE as $skillAttributeId => $levelAttributeId) {
            if (!isset($values[$skillAttributeId])) {
                continue;
            }
            if (!isset($values[$levelAttributeId])) {
                throw new \UnexpectedValueException(\sprintf('Type %d requires skill %d through attribute %d but carries no attribute %d: the SDE is inconsistent.', $typeId, (int) $values[$skillAttributeId], $skillAttributeId, $levelAttributeId));
            }
            $requirements[] = ['skillId' => (int) $values[$skillAttributeId], 'level' => (int) $values[$levelAttributeId]];
        }

        return $requirements;
    }
}
