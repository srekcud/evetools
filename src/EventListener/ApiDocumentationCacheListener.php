<?php

declare(strict_types=1);

namespace App\EventListener;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiDocumentationCacheListener
{
    private const array DOCUMENT_PATHS = ['/api/docs', '/api/docs.json', '/api/docs.jsonld'];
    private const array KNOWN_FORMAT_PARAMETERS = ['json', 'jsonld', 'html'];
    private const array KNOWN_ACCEPTED_TYPES = ['', '*/*', 'application/json', 'application/ld+json', 'text/html'];
    private const int BEFORE_ROUTING_AND_FIREWALL = 4096;
    private const int LIFETIME_SECONDS = 3600;
    private const string CACHE_KEY_PREFIX = 'api_documentation.';
    private const string CONTENT_FIELD = 'content';
    private const string CONTENT_TYPE_FIELD = 'contentType';

    public function __construct(
        #[Autowire(service: 'api_documentation.cache')]
        private readonly CacheItemPoolInterface $pool,
        #[Autowire(expression: "parameter('container.build_id')")]
        private readonly string $buildId,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST, priority: self::BEFORE_ROUTING_AND_FIREWALL)]
    public function serveFromCache(RequestEvent $event): void
    {
        $key = $this->cacheKey($event->getRequest());
        if (!$event->isMainRequest() || $key === null) {
            return;
        }

        $item = $this->pool->getItem($key);
        if (!$item->isHit()) {
            return;
        }

        $cached = $item->get();
        $event->setResponse(new Response($cached[self::CONTENT_FIELD], Response::HTTP_OK, ['Content-Type' => $cached[self::CONTENT_TYPE_FIELD]]));
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function store(ResponseEvent $event): void
    {
        $key = $this->cacheKey($event->getRequest());
        $response = $event->getResponse();
        $contentType = $response->headers->get('Content-Type');
        if (!$event->isMainRequest() || $key === null || $response->getStatusCode() !== Response::HTTP_OK || $contentType === null) {
            return;
        }

        $item = $this->pool->getItem($key);
        $item->set([self::CONTENT_FIELD => (string) $response->getContent(), self::CONTENT_TYPE_FIELD => $contentType]);
        $item->expiresAfter(self::LIFETIME_SECONDS);
        $this->pool->save($item);
    }

    private function cacheKey(Request $request): ?string
    {
        $path = $request->getPathInfo();
        $formatParameter = (string) $request->query->get('format', '');
        $acceptedType = $request->getAcceptableContentTypes()[0] ?? '';

        if (
            !$request->isMethod(Request::METHOD_GET)
            || !\in_array($path, self::DOCUMENT_PATHS, true)
            || ($formatParameter !== '' && !\in_array($formatParameter, self::KNOWN_FORMAT_PARAMETERS, true))
            || !\in_array($acceptedType, self::KNOWN_ACCEPTED_TYPES, true)
        ) {
            return null;
        }

        return self::CACHE_KEY_PREFIX . hash('xxh128', implode('|', [$this->buildId, $path, $formatParameter, $acceptedType]));
    }
}
