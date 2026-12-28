<?php

declare(strict_types=1);

namespace App\State\Provider\Industry;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Industry\PersonalStockContainerResource;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Stock\PersonalStockReader;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<PersonalStockContainerResource>
 */
final readonly class PersonalStockContainerItemProvider implements ProviderInterface
{
    public function __construct(
        private AuthenticatedUser $authenticatedUser,
        private PersonalStockReader $personalStockReader,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PersonalStockContainerResource
    {
        $user = $this->authenticatedUser->require();

        $requestedId = (string) ($uriVariables['id'] ?? '');
        foreach ($this->personalStockReader->containersOf($user) as $reading) {
            if ($reading->id === $requestedId) {
                return PersonalStockContainerResourceMapper::of($reading);
            }
        }

        throw new NotFoundHttpException('Personal stock container not found');
    }
}
