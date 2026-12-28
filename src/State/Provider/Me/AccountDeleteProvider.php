<?php

declare(strict_types=1);

namespace App\State\Provider\Me;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Me\UserResource;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<UserResource>
 */
final class AccountDeleteProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UserResource
    {
        $user = $this->authenticatedUser->require();

        $userId = $user->getId();
        if ($userId === null) {
            throw new \LogicException('The authenticated user has no id.');
        }

        $resource = new UserResource();
        $resource->id = $userId->toRfc4122();

        return $resource;
    }
}
