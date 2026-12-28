<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\PersonalStockContainerResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\PersonalStockReader;

/**
 * @implements ProviderInterface<PersonalStockContainerResource>
 */
final readonly class PersonalStockContainerCollectionProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PersonalStockReader $personalStockReader,
    ) {
    }

    /**
     * @return list<PersonalStockContainerResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        return array_map(PersonalStockContainerResourceMapper::of(...), $this->personalStockReader->containersOf($user));
    }
}
