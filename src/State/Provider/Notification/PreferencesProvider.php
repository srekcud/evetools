<?php

declare(strict_types=1);

namespace App\State\Provider\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Notification\NotificationPreferencesResource;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\Account\AuthenticatedUser;

/**
 * @implements ProviderInterface<NotificationPreferencesResource>
 */
class PreferencesProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly UserNotificationPreferenceRepository $preferenceRepository,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): NotificationPreferencesResource
    {
        $user = $this->authenticatedUser->require();

        $preferences = $this->preferenceRepository->getOrCreateAll($user);

        $resource = new NotificationPreferencesResource();
        $resource->preferences = array_values(array_map(fn($p) => [
            'category' => $p->getCategory(),
            'enabled' => $p->isEnabled(),
            'thresholdMinutes' => $p->getThresholdMinutes(),
            'pushEnabled' => $p->isPushEnabled(),
        ], $preferences));

        return $resource;
    }
}
