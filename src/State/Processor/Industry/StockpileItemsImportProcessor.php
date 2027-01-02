<?php

declare(strict_types=1);

namespace App\State\Processor\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\StockpileImportResource;
use App\ApiResource\Input\Industry\StockpileItemsImportInput;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\StockpileService;

/**
 * @implements ProcessorInterface<StockpileItemsImportInput, StockpileImportResource>
 */
final readonly class StockpileItemsImportProcessor implements ProcessorInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private StockpileItemsResolver $resolver,
        private StockpileService $stockpileService,
        private IndustryStockpileTargetRepository $targetRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StockpileImportResource
    {
        $user = $this->authenticatedUser->require();
        \assert($data instanceof StockpileItemsImportInput);

        $itemsToStock = $this->resolver->resolve($user, $data);
        $this->stockpileService->importItems($user, $itemsToStock, $data->mode);

        $resource = new StockpileImportResource();
        $resource->status = 'success';
        $resource->importedCount = \count($this->targetRepository->findByUser($user));
        $resource->unresolvedNames = $itemsToStock->unresolvedNames;

        return $resource;
    }
}
