<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\StockpileImportPreviewResource;
use App\ApiResource\Input\Industry\StockpileItemsImportInput;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\StockpileService;

/**
 * @implements ProcessorInterface<StockpileItemsImportInput, StockpileImportPreviewResource>
 */
final readonly class StockpileItemsImportPreviewProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StockpileItemsResolver $resolver,
        private StockpileService $stockpileService,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StockpileImportPreviewResource
    {
        $user = $this->authenticatedUser->require();
        \assert($data instanceof StockpileItemsImportInput);

        $itemsToStock = $this->resolver->resolve($user, $data);
        $preview = $this->stockpileService->previewItems($itemsToStock);

        $resource = new StockpileImportPreviewResource();
        $resource->stages = $preview['stages'];
        $resource->totalItems = $preview['totalItems'];
        $resource->estimatedCost = $preview['estimatedCost'];
        $resource->missingPriceTypeIds = $preview['missingPriceTypeIds'];
        $resource->priceSources = $preview['priceSources'];
        $resource->unresolvedNames = $itemsToStock->unresolvedNames;

        return $resource;
    }
}
