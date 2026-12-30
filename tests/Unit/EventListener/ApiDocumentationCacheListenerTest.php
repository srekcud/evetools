<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\ApiDocumentationCacheListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(ApiDocumentationCacheListener::class)]
#[Group('issue-2075')]
final class ApiDocumentationCacheListenerTest extends TestCase
{
    private const string DOCUMENT_BODY = '{"openapi":"3.2.0"}';
    private const string JSON_CONTENT_TYPE = 'application/json';

    private ArrayAdapter $pool;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
    }

    public function testADocumentIsServedFromTheCacheOnceItWasGenerated(): void
    {
        $listener = $this->listener('build-1');
        $this->generateDocument($listener, $this->documentRequest('/api/docs.json'));

        $served = $this->serve($listener, $this->documentRequest('/api/docs.json'));

        self::assertInstanceOf(Response::class, $served);
        self::assertSame(self::DOCUMENT_BODY, $served->getContent());
        self::assertSame(200, $served->getStatusCode());
        self::assertStringStartsWith(self::JSON_CONTENT_TYPE, (string) $served->headers->get('Content-Type'));
    }

    public function testNothingIsServedBeforeTheDocumentWasGenerated(): void
    {
        self::assertNull($this->serve($this->listener('build-1'), $this->documentRequest('/api/docs.json')));
    }

    public function testANewBuildDoesNotServeTheDocumentOfThePreviousBuild(): void
    {
        $this->generateDocument($this->listener('build-1'), $this->documentRequest('/api/docs.json'));

        self::assertNull($this->serve($this->listener('build-2'), $this->documentRequest('/api/docs.json')));
    }

    public function testEachDocumentFormatHasItsOwnEntry(): void
    {
        $listener = $this->listener('build-1');
        $this->generateDocument($listener, $this->documentRequest('/api/docs.json'));

        self::assertNull($this->serve($listener, $this->documentRequest('/api/docs.jsonld')));
    }

    public function testAnErrorResponseIsNeverCached(): void
    {
        $listener = $this->listener('build-1');
        $request = $this->documentRequest('/api/docs');
        $this->generateDocument($listener, $request, new Response('boom', 500, ['Content-Type' => self::JSON_CONTENT_TYPE]));

        self::assertNull($this->serve($listener, $this->documentRequest('/api/docs')));
    }

    public function testOtherApiRoutesAreNeverCached(): void
    {
        $listener = $this->listener('build-1');
        $this->generateDocument($listener, $this->documentRequest('/api/me'));

        self::assertNull($this->serve($listener, $this->documentRequest('/api/me')));
    }

    public function testOnlyReadsAreCached(): void
    {
        $listener = $this->listener('build-1');
        $this->generateDocument($listener, $this->documentRequest('/api/docs.json', Request::METHOD_POST));

        self::assertNull($this->serve($listener, $this->documentRequest('/api/docs.json')));
    }

    public function testAnUnexpectedFormatParameterBypassesTheCache(): void
    {
        $listener = $this->listener('build-1');
        $request = $this->documentRequest('/api/docs.json', query: ['format' => 'random-1']);
        $this->generateDocument($listener, $request);

        self::assertNull($this->serve($listener, $this->documentRequest('/api/docs.json', query: ['format' => 'random-1'])));
        self::assertSame([], iterator_to_array($this->pool->getValues()));
    }

    private function listener(string $buildId): ApiDocumentationCacheListener
    {
        return new ApiDocumentationCacheListener($this->pool, $buildId);
    }

    /** @param array<string, string> $query */
    private function documentRequest(string $path, string $method = Request::METHOD_GET, array $query = []): Request
    {
        return Request::create($path, $method, $query, server: ['HTTP_ACCEPT' => self::JSON_CONTENT_TYPE]);
    }

    private function serve(ApiDocumentationCacheListener $listener, Request $request): ?Response
    {
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $listener->serveFromCache($event);

        return $event->getResponse();
    }

    private function generateDocument(ApiDocumentationCacheListener $listener, Request $request, ?Response $response = null): void
    {
        $response ??= new Response(self::DOCUMENT_BODY, 200, ['Content-Type' => self::JSON_CONTENT_TYPE . '; charset=utf-8']);
        $listener->store(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));
    }
}
