<?php

declare(strict_types=1);

namespace App\State\Provider\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Notification\DiscordWebhookResource;
use App\Repository\UserDiscordWebhookRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<DiscordWebhookResource>
 */
class DiscordWebhookProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly UserDiscordWebhookRepository $repository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): DiscordWebhookResource
    {
        $user = $this->authenticatedUser->require();

        $resource = new DiscordWebhookResource();
        $resource->configured = $this->repository->findByUser($user) !== null;

        return $resource;
    }
}
