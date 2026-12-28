<?php

declare(strict_types=1);

namespace App\State\Provider\Notification;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Notification\NotificationResource;
use App\Repository\NotificationRepository;
use App\Service\Account\AuthenticatedUser;
use App\State\Mapper\Notification\NotificationResourceMapper;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @implements ProviderInterface<NotificationResource>
 */
class NotificationCollectionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly NotificationRepository $notificationRepository,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @return NotificationResource[]
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->authenticatedUser->require();

        $request = $this->requestStack->getCurrentRequest();
        $page = max(1, (int) ($request?->query->get('page', '1') ?? '1'));
        $category = $request?->query->get('category');
        $isReadParam = $request?->query->get('isRead');

        $isRead = null;
        if ($isReadParam !== null) {
            $isRead = filter_var($isReadParam, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        $notifications = $this->notificationRepository->findPaginated($user, $page, $category, $isRead);

        return array_map(fn($n) => NotificationResourceMapper::toResource($n), $notifications);
    }
}
