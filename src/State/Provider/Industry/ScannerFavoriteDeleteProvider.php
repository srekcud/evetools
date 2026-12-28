<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\ScannerFavoriteResource;
use App\Repository\IndustryScannerFavoriteRepository;
use App\Service\Account\AuthenticatedUser;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<ScannerFavoriteResource>
 */
class ScannerFavoriteDeleteProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly IndustryScannerFavoriteRepository $favoriteRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ScannerFavoriteResource
    {
        $user = $this->authenticatedUser->require();

        $typeId = (int) $uriVariables['typeId'];
        $entity = $this->favoriteRepository->findByUserAndTypeId($user, $typeId);

        if ($entity === null) {
            throw new NotFoundHttpException('Scanner favorite not found');
        }

        $resource = new ScannerFavoriteResource();
        $resource->typeId = $entity->getTypeId();
        $resource->createdAt = $entity->getCreatedAt()->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
