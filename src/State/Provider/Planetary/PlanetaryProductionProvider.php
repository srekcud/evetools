<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryProductionResource;
use App\Repository\PlanetaryColonyRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryProductionCalculator;

/**
 * @implements ProviderInterface<PlanetaryProductionResource>
 */
class PlanetaryProductionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PlanetaryColonyRepository $colonyRepository,
        private readonly PlanetaryProductionCalculator $productionCalculator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryProductionResource
    {
        $user = $this->authenticatedUser->require();

        $colonies = $this->colonyRepository->findByUser($user);
        $production = $this->productionCalculator->calculateProduction($colonies);

        $resource = new PlanetaryProductionResource();
        $resource->tiers = $production['tiers'];
        $resource->totalDailyIsk = $production['totalDailyIsk'];
        $resource->totalMonthlyIsk = $production['totalMonthlyIsk'];

        return $resource;
    }
}
