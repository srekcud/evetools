<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Sde\IndustryActivityProduct;
use App\Enum\IndustryActivityType;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Decryptor;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\Project\BlueprintLineDemand;
use App\Service\Industry\Project\StationQuantityCalculator;
use App\Service\TypeNameResolver;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;

trait BuildsStationQuantityCalculator
{
    /**
     * @param array<int, InventionRecipe>       $inventionsByT2Product
     * @param array<int, list<InventionRecipe>> $relicsByT2Product
     * @param list<Decryptor>                   $decryptors
     * @param array<int, int>                   $blueprintTypeIdByProductTypeId
     * @param array<int, string>                $typeNameByTypeId
     */
    private function stationQuantityCalculator(
        array $inventionsByT2Product = [],
        array $relicsByT2Product = [],
        array $decryptors = [],
        array $blueprintTypeIdByProductTypeId = [],
        array $typeNameByTypeId = [],
    ): StationQuantityCalculator {
        $activityProductRepository = $this->createStub(IndustryActivityProductRepository::class);
        $activityProductRepository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $productTypeId, int $activityId = 1): ?IndustryActivityProduct => IndustryActivityType::Manufacturing->value === $activityId && \array_key_exists($productTypeId, $blueprintTypeIdByProductTypeId)
                ? (new IndustryActivityProduct())->setTypeId($blueprintTypeIdByProductTypeId[$productTypeId])->setActivityId($activityId)->setProductTypeId($productTypeId)->setQuantity(1)
                : null,
        );

        $typeNameResolver = $this->createStub(TypeNameResolver::class);
        $typeNameResolver->method('findName')->willReturnCallback(
            static fn (int $typeId): ?string => \array_key_exists($typeId, $typeNameByTypeId) ? $typeNameByTypeId[$typeId] : null,
        );
        $typeNameResolver->method('findNames')->willReturnCallback(
            static fn (array $typeIds): array => array_intersect_key($typeNameByTypeId, array_flip($typeIds)),
        );

        return new StationQuantityCalculator(
            new BlueprintLineDemand(
                new InMemoryInventionCatalog($inventionsByT2Product, $relicsByT2Product),
                new InMemoryDecryptors($decryptors),
                $activityProductRepository,
            ),
            $typeNameResolver,
        );
    }
}
