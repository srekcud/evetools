<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryProjectNeedsResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\Stock\PlanetaryProjectNeed;
use App\Service\Planetary\Stock\PlanetaryProjectNeedsReader;

/**
 * @implements ProviderInterface<PlanetaryProjectNeedsResource>
 */
final readonly class PlanetaryProjectNeedsProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryProjectNeedsReader $reader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryProjectNeedsResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new PlanetaryProjectNeedsResource();
        $resource->products = array_map(
            static fn (PlanetaryProjectNeed $need): array => [
                'typeId' => $need->typeId,
                'typeName' => $need->typeName,
                'required' => $need->required,
                'stock' => $need->stock,
                'missing' => $need->missing,
                'projects' => $need->projects,
            ],
            $this->reader->read($user),
        );

        return $resource;
    }
}
