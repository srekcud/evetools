<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Security\AdminChecker;
use App\Service\Profiler\ExpiringProfilerStorage;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Profiler\Profiler;

final class AdminProfilingSubscriber
{
    private const string PROFILED_PATH_PREFIX = '/api/';
    private const string PROFILE_PARAMETER = '_profile';
    private const string PROFILED_ATTRIBUTE = '_admin_profiled';
    private const int AFTER_FIREWALL = 0;
    private const int AFTER_PROFILE_SAVED = -1024;
    private const int RETENTION_SECONDS = 86_400;

    public function __construct(
        private readonly Profiler $profiler,
        private readonly ExpiringProfilerStorage $storage,
        private readonly Security $security,
        private readonly AdminChecker $adminChecker,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::AFTER_FIREWALL)]
    public function enableForAdminOnDemand(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), self::PROFILED_PATH_PREFIX)) {
            return;
        }

        if (!$request->query->getBoolean(self::PROFILE_PARAMETER)) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->adminChecker->isAdmin($user)) {
            return;
        }

        $this->profiler->enable();
        $request->attributes->set(self::PROFILED_ATTRIBUTE, true);
    }

    #[AsEventListener(event: KernelEvents::TERMINATE, priority: self::AFTER_PROFILE_SAVED)]
    public function purgeExpiredProfiles(TerminateEvent $event): void
    {
        if (true !== $event->getRequest()->attributes->get(self::PROFILED_ATTRIBUTE)) {
            return;
        }

        $this->storage->purgeOlderThan(self::RETENTION_SECONDS);
    }
}
