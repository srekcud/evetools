<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

use App\Constant\EveConstants;
use App\Industry\Application\MaterialToSource;
use App\Repository\Sde\InvTypeRepository;

final readonly class MineralMaterialsFilter
{
    public function __construct(private InvTypeRepository $invTypeRepository)
    {
    }

    /**
     * @param list<MaterialToSource> $materials
     *
     * @return list<MaterialToSource>
     */
    public function of(array $materials): array
    {
        if ([] === $materials) {
            return [];
        }

        $types = $this->invTypeRepository->findByTypeIds(array_map(static fn (MaterialToSource $material): int => $material->typeId, $materials));

        return array_values(array_filter(
            $materials,
            static fn (MaterialToSource $material): bool => isset($types[$material->typeId]) && EveConstants::MINERAL_GROUP_ID === $types[$material->typeId]->getGroup()->getGroupId(),
        ));
    }
}
