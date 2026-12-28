<?php

declare(strict_types=1);

namespace App\State\Provider\Intel;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Intel\IntelSolarSystem;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<IntelSolarSystem>
 */
final readonly class IntelSolarSystemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private MapSolarSystemRepository $solarSystemRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IntelSolarSystem
    {
        $this->authenticatedUser->require();

        $resource = new IntelSolarSystem();
        $resource->systems = $this->solarSystemRepository->findAllNames();

        return $resource;
    }
}
