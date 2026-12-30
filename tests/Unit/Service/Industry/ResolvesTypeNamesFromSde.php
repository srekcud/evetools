<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Entity\Sde\InvType;
use App\Repository\Sde\InvTypeRepository;

trait ResolvesTypeNamesFromSde
{
    private const int NITROGEN_FUEL_BLOCK_TYPE_ID = 4051;
    private const string NITROGEN_FUEL_BLOCK_NAME = 'Nitrogen Fuel Block';
    private const int HYDROGEN_FUEL_BLOCK_TYPE_ID = 4246;
    private const string HYDROGEN_FUEL_BLOCK_NAME = 'Hydrogen Fuel Block';
    private const int ROBOTICS_TYPE_ID = 9848;

    private function sdeTypeRepositoryKnowingOnlyNitrogenFuelBlock(): InvTypeRepository
    {
        return $this->sdeTypeRepositoryKnowing([self::NITROGEN_FUEL_BLOCK_TYPE_ID => self::NITROGEN_FUEL_BLOCK_NAME]);
    }

    private function sdeTypeRepositoryKnowing(array $typeNamesByTypeId): InvTypeRepository
    {
        $knownTypes = [];
        foreach ($typeNamesByTypeId as $typeId => $typeName) {
            $knownTypes[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName($typeName);
        }

        $invTypeRepository = $this->createStub(InvTypeRepository::class);
        $invTypeRepository->method('find')->willReturnCallback(
            static fn (mixed $typeId): ?InvType => is_int($typeId) ? ($knownTypes[$typeId] ?? null) : null,
        );
        $invTypeRepository->method('findNamesByTypeIds')->willReturnCallback(
            static fn (array $typeIds): array => array_map(
                static fn (InvType $type): string => $type->getTypeName(),
                array_intersect_key($knownTypes, array_flip($typeIds)),
            ),
        );
        $invTypeRepository->method('findByTypeIds')->willReturnCallback(
            static fn (array $typeIds): array => array_intersect_key($knownTypes, array_flip($typeIds)),
        );

        return $invTypeRepository;
    }
}
