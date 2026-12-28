<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StockpileTargetResource;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\UuidOrNotFound;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<StockpileTargetResource>
 */
class StockpileTargetProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStockpileTargetRepository $targetRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StockpileTargetResource
    {
        $user = $this->authenticatedUser->require();

        $target = $this->targetRepository->find(UuidOrNotFound::of($uriVariables['id'], 'Stockpile target not found'));

        if ($target === null || $target->getUser() !== $user) {
            throw new NotFoundHttpException('Stockpile target not found');
        }

        $resource = new StockpileTargetResource();
        $resource->id = $target->getId()->toRfc4122();
        $resource->typeId = $target->getTypeId();
        $resource->typeName = $target->getTypeName();
        $resource->targetQuantity = $target->getTargetQuantity();
        $resource->stage = $target->getStage();
        $resource->sourceProductTypeId = $target->getSourceProductTypeId();
        $resource->createdAt = $target->getCreatedAt()->format(\DateTimeInterface::ATOM);
        $resource->updatedAt = $target->getUpdatedAt()?->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
