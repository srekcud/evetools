<?php

declare(strict_types=1);

namespace App\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\Project\LineRentalRatesResource;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<LineRentalRatesResource>
 */
class LineRentalRatesProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): LineRentalRatesResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new LineRentalRatesResource();
        $resource->id = 'default';
        $resource->rates = $user->getLineRentalRates();

        return $resource;
    }
}
