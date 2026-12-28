<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryPlannerMarketResource;
use App\Constant\EveConstants;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryMarketStatsReader;
use App\Service\Planetary\PlanetaryProductTypeResolver;

/**
 * @implements ProviderInterface<PlanetaryPlannerMarketResource>
 */
final readonly class PlanetaryPlannerMarketProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryProductTypeResolver $typeResolver,
        private PlanetaryMarketStatsReader $statsReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryPlannerMarketResource
    {
        $this->authenticatedUser->require();

        $resource = new PlanetaryPlannerMarketResource();
        $resource->regionId = EveConstants::THE_FORGE_REGION_ID;
        $resource->products = $this->statsReader->statsFor($this->typeResolver->factoryOutputTypeIds(), EveConstants::THE_FORGE_REGION_ID);

        return $resource;
    }
}
