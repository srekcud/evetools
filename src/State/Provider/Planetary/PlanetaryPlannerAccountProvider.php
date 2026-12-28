<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryPlannerAccountResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryPlannerAccountReader;

/**
 * @implements ProviderInterface<PlanetaryPlannerAccountResource>
 */
final readonly class PlanetaryPlannerAccountProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryPlannerAccountReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryPlannerAccountResource
    {
        $user = $this->authenticatedUser->require();

        $account = $this->reader->read($user);

        $resource = new PlanetaryPlannerAccountResource();
        $resource->usedPlanets = $account['usedPlanets'];
        $resource->characters = $account['characters'];
        $resource->extractionYields = $account['extractionYields'];
        $resource->factories = $account['factories'];

        return $resource;
    }
}
