<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

trait SimulatesPublicEsi
{
    private const string PRODUCTION_ESI_BASE_URL = 'https://esi.evetech.net/latest';
    private const string CONFIGURED_ESI_BASE_URL = 'https://esi.test/latest';

    /** @var list<string> */
    private array $requestedUrls = [];

    /**
     * @param array<string, list<MockResponse>> $esiResponsesByPath responses consumed in order, per path
     */
    private function esiClientAnswering(array $esiResponsesByPath, string $esiBaseUrl = self::PRODUCTION_ESI_BASE_URL): EsiClient
    {
        $callsByPath = [];
        $httpClient = new MockHttpClient(function (string $method, string $url) use ($esiResponsesByPath, $esiBaseUrl, &$callsByPath): MockResponse {
            $this->requestedUrls[] = $url;

            $urlWithoutQuery = (string) strtok($url, '?');
            if (!str_starts_with($urlWithoutQuery, $esiBaseUrl . '/')) {
                return new MockResponse('{"error":"Unknown host"}', ['http_code' => 404]);
            }
            $path = substr($urlWithoutQuery, strlen($esiBaseUrl));

            $callIndex = $callsByPath[$path] ?? 0;
            $callsByPath[$path] = $callIndex + 1;
            $response = $esiResponsesByPath[$path][$callIndex] ?? null;
            if ($response === null) {
                $this->fail(sprintf('Unexpected ESI request: %s %s', $method, $url));
            }

            return $response;
        });

        return new EsiClient(
            $httpClient,
            $this->createStub(CacheItemPoolInterface::class),
            $this->createStub(TokenManager::class),
            $esiBaseUrl,
            new NullLogger(),
        );
    }

    /**
     * @param array<int|string, mixed> $body
     */
    private function jsonResponse(array $body): MockResponse
    {
        return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), [
            'http_code' => 200,
            'response_headers' => ['Content-Type' => 'application/json'],
        ]);
    }
}
