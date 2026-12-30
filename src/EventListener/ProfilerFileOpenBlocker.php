<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

final class ProfilerFileOpenBlocker
{
    private const string FILE_OPEN_ROUTE = '_profiler_open_file';
    private const int AFTER_ROUTING = 16;

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::AFTER_ROUTING)]
    public function __invoke(RequestEvent $event): void
    {
        if (self::FILE_OPEN_ROUTE === $event->getRequest()->attributes->get('_route')) {
            throw new NotFoundHttpException();
        }
    }
}
