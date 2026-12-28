<?php

declare(strict_types=1);

namespace App\State\Provider\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Notification\PushSubscriptionResource;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<PushSubscriptionResource>
 */
class PushSubscriptionDeleteProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PushSubscriptionResource
    {
        $user = $this->authenticatedUser->require();

        return new PushSubscriptionResource();
    }
}
