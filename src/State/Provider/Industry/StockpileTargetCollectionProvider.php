<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\StockpileTargetResource;
use App\Entity\IndustryStockpileTarget;
use App\Repository\IndustryStockpileTargetRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<StockpileTargetResource>
 */
class StockpileTargetCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryStockpileTargetRepository $targetRepository,
    ) {
    }

    /**
     * @return list<StockpileTargetResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $targets = $this->targetRepository->findByUser($user);

        return array_values(array_map([$this, 'mapToResource'], $targets));
    }

    private function mapToResource(IndustryStockpileTarget $target): StockpileTargetResource
    {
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
