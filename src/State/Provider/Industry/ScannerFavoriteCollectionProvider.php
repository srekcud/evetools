<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ScannerFavoriteResource;
use App\Entity\IndustryScannerFavorite;
use App\Repository\IndustryScannerFavoriteRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<ScannerFavoriteResource>
 */
class ScannerFavoriteCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryScannerFavoriteRepository $favoriteRepository,
    ) {
    }

    /**
     * @return list<ScannerFavoriteResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $entities = $this->favoriteRepository->findByUser($user);

        return array_values(array_map([$this, 'mapToResource'], $entities));
    }

    private function mapToResource(IndustryScannerFavorite $entity): ScannerFavoriteResource
    {
        $resource = new ScannerFavoriteResource();
        $resource->typeId = $entity->getTypeId();
        $resource->createdAt = $entity->getCreatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
