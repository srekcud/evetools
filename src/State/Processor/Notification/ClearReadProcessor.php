<?php

declare(strict_types=1);

namespace App\State\Processor\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\EmptyInput;
use App\ApiResource\Notification\NotificationResource;
use App\Repository\NotificationRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProcessorInterface<EmptyInput, NotificationResource>
 */
class ClearReadProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly NotificationRepository $notificationRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): NotificationResource
    {
        $user = $this->authenticatedUser->require();

        $deleted = $this->notificationRepository->deleteReadForUser($user);

        $resource = new NotificationResource();
        $resource->id = 'clear-read';
        $resource->category = '';
        $resource->level = 'info';
        $resource->title = 'Read notifications cleared';
        $resource->message = sprintf('%d read notifications deleted', $deleted);
        $resource->isRead = true;
        $resource->createdAt = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);

        return $resource;
    }
}
