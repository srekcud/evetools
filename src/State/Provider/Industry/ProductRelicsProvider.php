<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ProductRelicsResource;
use App\Industry\Application\InventionCatalog;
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

        return $resource;
    }
}
