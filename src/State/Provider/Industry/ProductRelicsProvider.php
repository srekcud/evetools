<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ProductRelicsResource;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Service\TypeNameResolver;

/**
 * @implements ProviderInterface<ProductRelicsResource>
 */
final readonly class ProductRelicsProvider implements ProviderInterface
{
    public function __construct(
        private InventionCatalog $inventions,
        private TypeNameResolver $typeNameResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ProductRelicsResource
    {
        $resource = new ProductRelicsResource();
        $resource->typeId = (int) $uriVariables['typeId'];
        $resource->relics = array_map(
            fn (InventionRecipe $relic): array => [
                'typeId' => $relic->t1BlueprintTypeId,
                'name' => $this->typeNameResolver->findName($relic->t1BlueprintTypeId),
                'baseProbability' => $relic->baseProbability,
                'runs' => $relic->baseRuns->value,
            ],
            $this->inventions->relicsOf($resource->typeId),
        );

        return $resource;
    }
}
