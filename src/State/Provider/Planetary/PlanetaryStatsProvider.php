<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryStatsResource;
use App\Repository\PlanetaryColonyRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryExpiryThresholdResolver;
use App\Service\Planetary\PlanetaryProductionCalculator;

/**
 * @implements ProviderInterface<PlanetaryStatsResource>
 */
class PlanetaryStatsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PlanetaryColonyRepository $colonyRepository,
        private readonly PlanetaryProductionCalculator $productionCalculator,
        private readonly PlanetaryExpiryThresholdResolver $expiryThresholdResolver,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryStatsResource
    {
        $user = $this->authenticatedUser->require();

        $colonies = $this->colonyRepository->findByUser($user);
        $now = new \DateTimeImmutable();
        $thresholdMinutes = $this->expiryThresholdResolver->minutesFor($user);

        $resource = new PlanetaryStatsResource();
        $resource->expiryThresholdMinutes = $thresholdMinutes;
        $resource->totalColonies = count($colonies);

        $nearestExpiry = null;

        foreach ($colonies as $colony) {
            foreach ($colony->getPins() as $pin) {
                if ($pin->isExtractor()) {
                    $resource->totalExtractors++;
                    $expiry = $pin->getExpiryTime();

                    if ($expiry === null) {
                        continue;
                    }

                    if ($expiry < $now) {
                        $resource->expiredExtractors++;
                    } elseif ($pin->isExpiringWithinMinutes($thresholdMinutes)) {
                        $resource->expiringExtractors++;
                        $resource->activeExtractors++;
                        if ($nearestExpiry === null || $expiry < $nearestExpiry) {
                            $nearestExpiry = $expiry;
                        }
                    } else {
                        $resource->activeExtractors++;
                        if ($nearestExpiry === null || $expiry < $nearestExpiry) {
                            $nearestExpiry = $expiry;
                        }
                    }
                } elseif ($pin->isFactory()) {
                    $resource->totalFactories++;
                }
            }
        }

        $resource->nearestExpiry = $nearestExpiry?->format('c');
        $resource->estimatedDailyIsk = $this->productionCalculator->calculateTotalDailyIsk($colonies);

        return $resource;
    }
}
