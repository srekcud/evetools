<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use App\Security\AdminChecker;
use App\Service\Timing\CachePoolTimings;
use App\Service\Timing\GarbageCollectionSnapshot;
use App\Service\Timing\RequestTiming;
use App\Service\Timing\Stopwatch;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ServerTimingSubscriber
{
    private const string TIMED_PATH_PREFIX = '/api/';
    private const string STARTED_AT_ATTRIBUTE = '_server_timing_started_at';
    private const string GARBAGE_COLLECTION_AT_START_ATTRIBUTE = '_server_timing_gc_at_start';
    private const int BEFORE_ROUTING_AND_FIREWALL = 4096;
    private const int AFTER_OTHER_RESPONSE_LISTENERS = -1024;

    public function __construct(
        private readonly RequestTiming $timing,
        private readonly CachePoolTimings $cachePools,
        private readonly Security $security,
        private readonly AdminChecker $adminChecker,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::BEFORE_ROUTING_AND_FIREWALL)]
    public function start(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !str_starts_with($event->getRequest()->getPathInfo(), self::TIMED_PATH_PREFIX)) {
            return;
        }

        $this->timing->reset();
        $this->cachePools->discard();
        memory_reset_peak_usage();
        $event->getRequest()->attributes->set(self::GARBAGE_COLLECTION_AT_START_ATTRIBUTE, GarbageCollectionSnapshot::now());
        $event->getRequest()->attributes->set(self::STARTED_AT_ATTRIBUTE, hrtime(true));
    }

    #[AsEventListener(event: KernelEvents::RESPONSE, priority: self::AFTER_OTHER_RESPONSE_LISTENERS)]
    public function addHeader(ResponseEvent $event): void
    {
        $startedAt = $event->getRequest()->attributes->get(self::STARTED_AT_ATTRIBUTE);
        $garbageCollectionAtStart = $event->getRequest()->attributes->get(self::GARBAGE_COLLECTION_AT_START_ATTRIBUTE);
        if (!$event->isMainRequest() || $startedAt === null || !$garbageCollectionAtStart instanceof GarbageCollectionSnapshot) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->adminChecker->isAdmin($user)) {
            return;
        }

        $this->cachePools->flush();
        $garbageCollectionAtStart->recordSinceInto($this->timing);
        $this->timing->recordPeakMemory(memory_get_peak_usage(true));
        $event->getResponse()->headers->set('Server-Timing', $this->timing->headerValue(Stopwatch::millisecondsSince($startedAt)));
    }
}
