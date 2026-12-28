<?php

declare(strict_types=1);

namespace App\State\Provider\Market;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Market\MarketFavoriteResource;
use App\Repository\MarketFavoriteRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\TypeNameResolver;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<MarketFavoriteResource>
 */
class MarketFavoriteDeleteProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly MarketFavoriteRepository $favoriteRepository,
        private readonly TypeNameResolver $typeNameResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): MarketFavoriteResource
    {
        $user = $this->authenticatedUser->require();

        $typeId = (int) ($uriVariables['typeId'] ?? 0);
        $favorite = $this->favoriteRepository->findByUserAndType($user, $typeId);

        if ($favorite === null) {
            throw new NotFoundHttpException('Favorite not found');
        }

        $resource = new MarketFavoriteResource();
        $resource->typeId = $favorite->getTypeId();
        $resource->typeName = $this->typeNameResolver->findName($favorite->getTypeId());
        $resource->createdAt = $favorite->getCreatedAt()->format('c');

        return $resource;
    }
}
