<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryHomeLocationResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryHomeLocationCatalog;

/**
 * @implements ProviderInterface<PlanetaryHomeLocationResource>
 */
final readonly class PlanetaryHomeLocationProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryHomeLocationCatalog $catalog,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryHomeLocationResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new PlanetaryHomeLocationResource();
        $resource->locations = $this->catalog->forUser($user);

        return $resource;
    }
}
