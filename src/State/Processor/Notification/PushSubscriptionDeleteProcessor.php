<?php

declare(strict_types=1);

namespace App\State\Processor\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Repository\PushSubscriptionRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProcessorInterface<mixed, void>
 */
class PushSubscriptionDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly PushSubscriptionRepository $pushSubscriptionRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->authenticatedUser->require();

        $this->pushSubscriptionRepository->deleteByUser($user);
    }
}
