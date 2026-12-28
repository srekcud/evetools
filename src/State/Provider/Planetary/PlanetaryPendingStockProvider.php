<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryPendingStockResource;
use App\Repository\PlanetaryColonyRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryCustomsOfficeStockReader;
use App\Service\Planetary\PlanetaryPendingStockCalculator;

/**
 * @implements ProviderInterface<PlanetaryPendingStockResource>
 */
class PlanetaryPendingStockProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PlanetaryColonyRepository $colonyRepository,
        private readonly PlanetaryPendingStockCalculator $pendingStockCalculator,
        private readonly PlanetaryCustomsOfficeStockReader $customsOfficeStockReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryPendingStockResource
    {
        $user = $this->authenticatedUser->require();

        $colonies = $this->colonyRepository->findByUser($user);
        $pending = $this->pendingStockCalculator->calculate($colonies);

        $resource = new PlanetaryPendingStockResource();
        $resource->storages = $pending['storages'];
        $resource->pendingOutputs = $pending['pendingOutputs'];
        $resource->customsOfficeStocks = $this->customsOfficeStockReader->read($user, $colonies);
        $resource->complete = $pending['complete'];

        return $resource;
    }
}
