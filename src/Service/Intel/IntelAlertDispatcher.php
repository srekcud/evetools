<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\Notification\NotificationDispatcher;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

final readonly class IntelAlertDispatcher
{
    public const int DEBOUNCE_SECONDS = 60;

    private const string DEBOUNCE_KEY_FORMAT = 'intel_alert_%s_%d';
    private const string ALERTS_ROUTE = '/intel';

    public function __construct(
        private MapSolarSystemRepository $solarSystemRepository,
        private UserNotificationPreferenceRepository $preferenceRepository,
        private NotificationDispatcher $notificationDispatcher,
        #[Target] private CacheItemPoolInterface $intelAlertCache,
    ) {
    }

    public function alert(User $user, int $solarSystemId, ?int $hostileCount, string $channel): bool
    {
        $preference = $this->preferenceRepository->findByUserAndCategory($user, Notification::CATEGORY_INTEL);
        if (null === $preference || !$preference->isEnabled()) {
            return false;
        }

        $solarSystem = $this->solarSystemRepository->findBySolarSystemId($solarSystemId)
            ?? throw new UnprocessableEntityHttpException(\sprintf('Unknown solar system %d', $solarSystemId));

        $debounce = $this->intelAlertCache->getItem(\sprintf(self::DEBOUNCE_KEY_FORMAT, $user->getId()?->toRfc4122(), $solarSystemId));
        if ($debounce->isHit()) {
            return false;
        }

        $name = $solarSystem->getSolarSystemName();
        $this->notificationDispatcher->dispatch(
            $user,
            Notification::CATEGORY_INTEL,
            Notification::LEVEL_WARNING,
            \sprintf('Hostile in %s', $name),
            null === $hostileCount
                ? \sprintf('A hostile was reported in %s on %s.', $name, $channel)
                : \sprintf('%d hostile(s) reported in %s on %s.', $hostileCount, $name, $channel),
            ['solarSystemId' => $solarSystemId, 'channel' => $channel, 'hostileCount' => $hostileCount],
            self::ALERTS_ROUTE,
        );

        $this->intelAlertCache->save($debounce->set(true)->expiresAfter(self::DEBOUNCE_SECONDS));

        return true;
    }
}
