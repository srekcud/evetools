<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\BpcPriceResource;
use App\Entity\IndustryBpcPrice;
use App\Repository\IndustryBpcPriceRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<BpcPriceResource>
 */
class BpcPriceCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryBpcPriceRepository $bpcPriceRepository,
    ) {
    }

    /**
     * @return list<BpcPriceResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $entities = $this->bpcPriceRepository->findByUser($user);

        return array_values(array_map([$this, 'mapToResource'], $entities));
    }

    private function mapToResource(IndustryBpcPrice $entity): BpcPriceResource
    {
        $resource = new BpcPriceResource();
        $resource->blueprintTypeId = $entity->getBlueprintTypeId();
        $resource->pricePerRun = $entity->getPricePerRun();
        $resource->updatedAt = $entity->getUpdatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
