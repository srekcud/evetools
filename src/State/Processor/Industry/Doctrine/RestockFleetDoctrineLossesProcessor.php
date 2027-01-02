<?php

declare(strict_types=1);

namespace App\State\Processor\Industry\Doctrine;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Industry\Doctrine\FleetDoctrineRestockResource;
use App\ApiResource\Input\Industry\Doctrine\RestockFleetDoctrineLossesInput;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Doctrine\FleetDoctrineLossesReader;
use App\Service\Industry\StockpileService;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<RestockFleetDoctrineLossesInput, FleetDoctrineRestockResource>
 */
final readonly class RestockFleetDoctrineLossesProcessor implements ProcessorInterface
{
    private const string MERGE_MODE = 'merge';

    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private FleetDoctrineLossesReader $lossesReader,
        private StockpileService $stockpileService,
        private IndustryStockpileTargetRepository $targetRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): FleetDoctrineRestockResource
    {
        $user = $this->authenticatedUser->require();
        \assert($data instanceof RestockFleetDoctrineLossesInput);

        $report = $this->lossesReader->read($user, $data->days);
        $items = $report->restockItems();
        if ([] === $items->items) {
            throw new UnprocessableEntityHttpException('No loss of a doctrine hull in the period.');
        }

        $this->stockpileService->importItems($user, $items, self::MERGE_MODE);

        $resource = new FleetDoctrineRestockResource();
        $resource->days = $report->days;
        foreach ($items->items as $item) {
            $target = $this->targetRepository->findByUserAndTypeId($user, $item['typeId']);
            $resource->targets[] = [
                'typeId' => $item['typeId'],
                'typeName' => $item['typeName'],
                'addedQuantity' => $item['quantity'],
                'targetQuantity' => $target?->getTargetQuantity() ?? throw new \LogicException(\sprintf('The stockpile target of type %d was not stored.', $item['typeId'])),
            ];
        }

        return $resource;
    }
}
