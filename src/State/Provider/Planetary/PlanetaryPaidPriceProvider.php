<?php

declare(strict_types=1);

namespace App\State\Provider\Planetary;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Planetary\PlanetaryPaidPriceResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Planetary\PlanetaryPaidPriceCalculator;

/**
 * @implements ProviderInterface<PlanetaryPaidPriceResource>
 */
final readonly class PlanetaryPaidPriceProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PlanetaryPaidPriceCalculator $calculator,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PlanetaryPaidPriceResource
    {
        $user = $this->authenticatedUser->require();

        $report = $this->calculator->calculate($user, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        $resource = new PlanetaryPaidPriceResource();
        $resource->days = $report['days'];
        $resource->since = $report['since'];
        $resource->prices = $report['prices'];
        $resource->unsyncedWallets = $report['unsyncedWallets'];

        return $resource;
    }
}
