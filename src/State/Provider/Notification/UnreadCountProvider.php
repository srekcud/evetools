<?php

declare(strict_types=1);

namespace App\State\Provider\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Notification\UnreadCountResource;
use App\Repository\NotificationRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<UnreadCountResource>
 */
class UnreadCountProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly NotificationRepository $notificationRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UnreadCountResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new UnreadCountResource();
        $resource->count = $this->notificationRepository->countUnread($user);

        return $resource;
    }
}
