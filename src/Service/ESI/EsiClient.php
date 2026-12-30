<?php

declare(strict_types=1);

namespace App\Service\ESI;

use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\Dto\EsiBatchRequest;
use App\Service\ESI\Dto\EsiPlannedRequest;
use App\Service\Timing\RequestTiming;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class EsiClient
{
    public const int MAX_CUMULATIVE_PAUSE_SECONDS = 120;

    private const int PAUSE_BUDGET_WINDOW_SECONDS = 600;
    private const int FULL_ERROR_LIMIT = 100;
    private const REQUEST_TIMEOUT = 30;
    private const MAX_RETRY_AFTER_SECONDS = 60;
    private const DEFAULT_CACHE_TTL_SECONDS = 300;
    private const REVALIDATION_TTL_SECONDS = 7 * 24 * 3600;
    private const VERSION_SEGMENT = '/latest';
    private const CURSOR_PAGE_LIMIT = 100;

    private int $errorLimitRemain = self::FULL_ERROR_LIMIT;
    private int $errorLimitReset = 0;
    private float $errorLimitObservedAt = 0.0;
    private float $pauseWindowStartedAt = 0.0;
    private float $pausedInWindow = 0.0;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheItemPoolInterface $esiCache,
        private readonly TokenManager $tokenManager,
        private readonly string $baseUrl,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock = new NativeClock(),
        private readonly EsiErrorBudget $errorBudget = new EsiErrorBudget(new ArrayAdapter()),
        private readonly EsiRateLimitBudget $rateLimitBudget = new EsiRateLimitBudget(new ArrayAdapter()),
        private readonly RequestTiming $timing = new RequestTiming(),
    ) {
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array<mixed>
     */
    public function get(string $endpoint, ?EveToken $token = null, array $extraHeaders = []): array
    {
        try {
            $response = $this->requestWithRetry('GET', $endpoint, $token, $extraHeaders);
            return $this->handleResponse($response, $endpoint, $token);
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    public function getWithExpiry(string $endpoint, ?EveToken $token = null): PaginatedEsiResponse
    {
        try {
            $response = $this->requestWithRetry('GET', $endpoint, $token);
            $items = $this->handleResponse($response, $endpoint, $token);

            return new PaginatedEsiResponse($items, $this->expiresAt($this->responseHeaders($response)));
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    /**
     * GETs an unversioned ESI route (e.g. corporation projects): served from the origin of the
     * configured base URL, without its version segment, and dated by X-Compatibility-Date.
     *
     * @return array<mixed>
     */
    public function getUnversioned(string $endpoint, ?EveToken $token, string $compatibilityDate): array
    {
        try {
            $response = $this->requestWithRetry(
                'GET',
                $endpoint,
                $token,
                ['X-Compatibility-Date' => $compatibilityDate],
                baseUrl: $this->unversionedBaseUrl(),
            );
            return $this->handleResponse($response, $endpoint, $token);
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getUnversionedCursorPaginated(string $endpoint, ?EveToken $token, string $compatibilityDate, string $recordsKey): array
    {
        $firstPageEndpoint = $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . 'limit=' . self::CURSOR_PAGE_LIMIT;
        $uniqueRecords = [];
        $seenIds = [];
        $pageEndpoint = $firstPageEndpoint;

        do {
            $page = $this->getUnversioned($pageEndpoint, $token, $compatibilityDate);
            if (!array_key_exists($recordsKey, $page)) {
                throw new \UnexpectedValueException("ESI cursor page {$pageEndpoint} has no '{$recordsKey}' list");
            }
            $records = $page[$recordsKey];

            foreach ($records as $record) {
                $recordId = $record['id'] ?? null;
                if ($recordId !== null) {
                    if (isset($seenIds[$recordId])) {
                        continue;
                    }
                    $seenIds[$recordId] = true;
                }
                $uniqueRecords[] = $record;
            }

            $before = $page['cursor']['before'] ?? null;
            $pageEndpoint = $firstPageEndpoint . '&before=' . $before;
        } while ($records !== [] && $before !== null);

        return $uniqueRecords;
    }

    /**
     * Get multiple scalar values concurrently, with the replay mechanism of getBatch().
     * Returns an array keyed by the request key, with null for failed requests.
     *
     * @template TKey of array-key
     * @param array<TKey, EsiBatchRequest> $requests
     * @return array<TKey, mixed>
     */
    public function getScalarBatch(array $requests, int $timeout = 10): array
    {
        return $this->fetchBatch(
            $requests,
            $timeout,
            static fn (ResponseInterface $response): mixed => json_decode($response->getContent(), false),
        );
    }

    /**
     * GETs several endpoints concurrently: every request is launched before any response is read.
     * Each result keeps its endpoint's key; a key whose request fails (4xx, 5xx, network error,
     * or a second consecutive 420/429) maps to null. 420/429 keys are replayed once, together,
     * after a single wait.
     *
     * @template TKey of array-key
     * @param array<TKey, string> $endpoints
     * @return array<TKey, array<mixed>|null>
     */
    public function getBatch(array $endpoints, ?EveToken $token = null): array
    {
        if ($endpoints === []) {
            return [];
        }

        $this->throttleIfNeeded();

        return $this->fetchBatch(
            array_map(static fn (string $endpoint): EsiBatchRequest => new EsiBatchRequest($endpoint, $token), $endpoints),
            self::REQUEST_TIMEOUT,
            static fn (ResponseInterface $response): array => $response->toArray(),
        );
    }

    /**
     * @param list<EsiBatchRequest> $requests
     */
    public function prefetch(array $requests): void
    {
        $missing = array_values(array_filter(
            $requests,
            fn (EsiBatchRequest $request): bool => !$this->esiCache->hasItem($this->getCacheKey($request->endpoint, $request->token)),
        ));
        if ($missing === []) {
            return;
        }

        $this->throttleIfNeeded();
        $this->waitForGroupBudget($this->delayBeforeBatchOf($missing));

        $launched = [];
        foreach ($missing as $request) {
            $endpoint = $request->endpoint;
            $token = $request->token;
            $cacheKey = $this->getCacheKey($endpoint, $token);
            $revalidationItem = $this->esiCache->getItem($this->getRevalidationCacheKey($cacheKey));
            /** @var array{data: array<mixed>, etag: string}|null $stale */
            $stale = $revalidationItem->isHit() ? $revalidationItem->get() : null;
            try {
                $response = $this->request('GET', $endpoint, $token, $stale === null ? [] : ['If-None-Match' => $stale['etag']], throttle: false);
                $launched[] = [$cacheKey, $endpoint, $token, $stale, $response];
            } catch (EveAuthRequiredException|EsiApiException|TransportExceptionInterface $e) {
                $this->logFailedPrefetch($endpoint, $e);
            }
        }

        foreach ($launched as [$cacheKey, $endpoint, $token, $stale, $response]) {
            try {
                $this->cachePrefetched($cacheKey, $endpoint, $token, $stale, $response);
            } catch (DecodingExceptionInterface|TransportExceptionInterface $e) {
                $this->logFailedPrefetch($endpoint, $e);
            }
        }
    }

    /**
     * Serves the cached copy until ESI's Expires, then revalidates it with the stored ETag.
     *
     * @return array<mixed>
     */
    public function getWithCache(string $endpoint, ?EveToken $token = null): array
    {
        $cacheKey = $this->getCacheKey($endpoint, $token);
        $cacheTags = $this->getCacheTags($token);
        $freshItem = $this->esiCache->getItem($cacheKey);
        if ($freshItem->isHit()) {
            $this->timing->recordEsiCacheHit();

            return $freshItem->get()['data'];
        }

        $revalidationItem = $this->esiCache->getItem($this->getRevalidationCacheKey($cacheKey));
        /** @var array{data: array<mixed>, etag: string}|null $stale */
        $stale = $revalidationItem->isHit() ? $revalidationItem->get() : null;

        if ($stale === null) {
            try {
                return $this->cacheResponse($cacheKey, $cacheTags, $this->requestWithRetry('GET', $endpoint, $token), $endpoint, $token);
            } catch (TransportExceptionInterface $e) {
                throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
            }
        }

        try {
            $response = $this->conditionalGet($endpoint, $token, $stale['etag']);
            if ($response->getStatusCode() !== 304) {
                return $this->cacheResponse($cacheKey, $cacheTags, $response, $endpoint, $token);
            }
        } catch (TransportExceptionInterface) {
            // ESI unreachable: the stale copy is better than no data.
            return $stale['data'];
        }

        $this->storeInCache($cacheKey, $cacheTags, $stale['data'], $stale['etag'], $this->responseHeaders($response));

        return $stale['data'];
    }

    /**
     * @return array<mixed>
     */
    public function getPaginated(string $endpoint, ?EveToken $token = null): array
    {
        return $this->getPaginatedWithExpiry($endpoint, $token)->items;
    }

    /**
     * Serves every page from the cached copy until the earliest Expires of the pages.
     *
     * @return array<mixed>
     */
    public function getPaginatedWithCache(string $endpoint, ?EveToken $token = null): array
    {
        $cacheKey = $this->getCacheKey($endpoint, $token);
        $freshItem = $this->esiCache->getItem($cacheKey);
        if ($freshItem->isHit()) {
            $this->timing->recordEsiCacheHit();

            return $freshItem->get()['data'];
        }

        $response = $this->getPaginatedWithExpiry($endpoint, $token);
        $this->storeFreshCopy($cacheKey, $this->getCacheTags($token), $response->items, $response->expiresAt);

        return $response->items;
    }

    public function getPaginatedWithExpiry(string $endpoint, ?EveToken $token = null): PaginatedEsiResponse
    {
        $allData = [];
        $pageExpirations = [];
        $page = 1;
        $pages = 1;

        do {
            $paginatedEndpoint = $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . "page={$page}";

            try {
                $response = $this->requestWithRetry('GET', $paginatedEndpoint, $token);
                $statusCode = $response->getStatusCode();

                // Get headers before consuming body
                $headers = $response->getHeaders(false);
                $pages = (int) ($headers['x-pages'][0] ?? 1);
                $this->processRateLimitHeaders($response, $paginatedEndpoint, $token);

                if ($statusCode >= 200 && $statusCode < 300) {
                    $data = $response->toArray();
                    $allData = array_merge($allData, $data);
                    $pageExpirations[] = $this->expiresAt($headers);
                } else {
                    // Consume body to prevent curl handle issues
                    $response->getContent(false);
                    $this->recordIfLimited($statusCode, $paginatedEndpoint);
                    throw EsiApiException::fromResponse($statusCode, 'ESI request failed', $paginatedEndpoint);
                }
            } catch (TransportExceptionInterface $e) {
                throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $paginatedEndpoint);
            }

            $page++;
        } while ($page <= $pages);

        return new PaginatedEsiResponse($allData, in_array(null, $pageExpirations, true) ? null : min($pageExpirations));
    }

    /**
     * POST without JSON body (for UI endpoints that take query params).
     */
    public function postEmpty(string $endpoint, ?EveToken $token): void
    {
        try {
            $response = $this->request('POST', $endpoint, $token);

            $statusCode = $response->getStatusCode();
            $this->processRateLimitHeaders($response, $endpoint, $token);

            // Consume response body to prevent curl handle issues
            $response->getContent(false);

            if ($statusCode < 200 || $statusCode >= 300) {
                $this->recordIfLimited($statusCode, $endpoint);
                $message = match ($statusCode) {
                    401 => 'Authentication failed',
                    403 => 'Access forbidden',
                    404 => 'Resource not found',
                    420 => 'Error limited',
                    429 => 'Rate limit exceeded',
                    500, 502, 503, 504 => 'ESI server error',
                    default => 'ESI request failed',
                };

                throw EsiApiException::fromResponse($statusCode, $message, $endpoint);
            }
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    /**
     * @param array<int|string, mixed> $body
     * @return array<mixed>
     */
    public function post(string $endpoint, array $body, ?EveToken $token = null): array
    {
        try {
            $response = $this->requestWithRetry('POST', $endpoint, $token, ['Content-Type' => 'application/json'], $body);

            return $this->handleResponse($response, $endpoint, $token);
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    public static function cacheTagForCharacter(Uuid $characterId): string
    {
        return 'esi_character_' . $characterId->toRfc4122();
    }

    /**
     * @param array{data: array<mixed>, etag: string}|null $stale
     */
    private function cachePrefetched(string $cacheKey, string $endpoint, ?EveToken $token, ?array $stale, ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();
        if ($statusCode === 420 || $statusCode === 429) {
            $this->retryDelaySeconds($response, $statusCode, $endpoint, $token);

            return;
        }

        $this->processRateLimitHeaders($response, $endpoint, $token);
        $headers = $this->responseHeaders($response);
        if ($statusCode >= 200 && $statusCode < 300) {
            $this->storeInCache($cacheKey, $this->getCacheTags($token), $response->toArray(), $headers['etag'][0] ?? null, $headers);

            return;
        }

        $response->getContent(false);
        if ($statusCode === 304 && $stale !== null) {
            $this->storeInCache($cacheKey, $this->getCacheTags($token), $stale['data'], $stale['etag'], $headers);
        }
    }

    private function logFailedPrefetch(string $endpoint, \Throwable $failure): void
    {
        $this->logger->warning('ESI prefetch of {endpoint} failed, left to the next read: {message}', [
            'endpoint' => $endpoint,
            'message' => $failure->getMessage(),
        ]);
    }

    /**
     * Launches every request before reading any response, then replays the 420/429 keys once,
     * together, after a single wait. A key whose request fails maps to null.
     *
     * @template TKey of array-key
     * @template TValue
     * @param array<TKey, EsiBatchRequest> $requests
     * @param \Closure(ResponseInterface): TValue $decode
     * @return array<TKey, TValue|null>
     */
    private function fetchBatch(array $requests, int $timeout, \Closure $decode): array
    {
        $this->waitForGroupBudget($this->delayBeforeBatchOf($requests));

        $results = $this->collectBatch($requests, $this->launchBatch($requests, $timeout), $decode, $retryDelays);

        if ($retryDelays !== []) {
            $sleepSeconds = max($retryDelays);
            $this->logger->warning('ESI 420/429 received on {count} batched requests, sleeping {seconds}s before retry', [
                'count' => count($retryDelays),
                'seconds' => $sleepSeconds,
            ]);
            $this->clock->sleep($sleepSeconds);

            // The error-limit window has just been waited out: the replay is not throttled again.
            $retryRequests = array_intersect_key($requests, $retryDelays);
            // A second consecutive 420/429 is not replayed again: that key stays null.
            $retryResults = $this->collectBatch($retryRequests, $this->launchBatch($retryRequests, $timeout), $decode, $unreplayedDelays);
            $results = array_replace($results, $retryResults);
        }

        return $results;
    }

    /**
     * @param iterable<EsiBatchRequest> $requests
     */
    private function delayBeforeBatchOf(iterable $requests): ?EsiRateLimitDelay
    {
        $planned = [];
        foreach ($requests as $request) {
            $planned[] = new EsiPlannedRequest($request->endpoint, EsiRateLimitBudget::scopeOf($request->token));
        }

        return $this->rateLimitBudget->delayBeforeBatch($planned);
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, EsiBatchRequest> $requests
     * @return array<TKey, ResponseInterface>
     */
    private function launchBatch(array $requests, int $timeout): array
    {
        $responses = [];
        foreach ($requests as $key => $request) {
            $responses[$key] = $this->request('GET', $request->endpoint, $request->token, timeout: $timeout, throttle: false);
        }

        return $responses;
    }

    /**
     * Reads every response of a batch. 420/429 keys map to null and their retry delay is
     * reported in $retryDelays. A 2xx with an unusable JSON body maps to null without replay.
     *
     * @template TKey of array-key
     * @template TValue
     * @param array<TKey, EsiBatchRequest> $requests
     * @param array<TKey, ResponseInterface> $responses
     * @param \Closure(ResponseInterface): TValue $decode
     * @param array<TKey, int>|null $retryDelays
     * @param-out array<TKey, int> $retryDelays
     * @return array<TKey, TValue|null>
     */
    private function collectBatch(array $requests, array $responses, \Closure $decode, ?array &$retryDelays): array
    {
        $retryDelays = [];
        $results = [];
        foreach ($responses as $key => $response) {
            $results[$key] = null;
            try {
                $statusCode = $response->getStatusCode();
                if ($statusCode === 420 || $statusCode === 429) {
                    $retryDelays[$key] = $this->retryDelaySeconds($response, $statusCode, $requests[$key]->endpoint, $requests[$key]->token);
                    continue;
                }

                $this->processRateLimitHeaders($response, $requests[$key]->endpoint, $requests[$key]->token);
                if ($statusCode >= 200 && $statusCode < 300) {
                    $results[$key] = $decode($response);
                } else {
                    // Consume response body to prevent curl handle issues
                    $response->getContent(false);
                }
            } catch (DecodingExceptionInterface $e) {
                $this->logger->warning('ESI batched response for {endpoint} has an unusable JSON body, key ignored: {message}', [
                    'endpoint' => $requests[$key]->endpoint,
                    'message' => $e->getMessage(),
                ]);
            } catch (TransportExceptionInterface) {
                // A network error leaves this key null; the other keys of the batch are unaffected.
            }
        }

        return $results;
    }

    /**
     * @param array<string, string> $extraHeaders
     * @param array<int|string, mixed>|null $jsonBody
     */
    private function request(
        string $method,
        string $endpoint,
        ?EveToken $token,
        array $extraHeaders = [],
        ?array $jsonBody = null,
        int $timeout = self::REQUEST_TIMEOUT,
        bool $throttle = true,
        ?string $baseUrl = null,
    ): ResponseInterface {
        if ($throttle) {
            $this->throttleIfNeeded();
            $this->waitForGroupBudget($this->rateLimitBudget->delayBeforeRequest($endpoint, EsiRateLimitBudget::scopeOf($token)));
        }

        $options = [
            'headers' => $this->buildHeaders($token, $extraHeaders),
            'timeout' => $timeout,
        ];
        if ($jsonBody !== null) {
            $options['json'] = $jsonBody;
        }

        return $this->httpClient->request($method, ($baseUrl ?? $this->baseUrl) . $endpoint, $options);
    }

    /**
     * Sends the request and replays it once, identically, after a 420 (error limited)
     * or 429 (rate limited) response. A second consecutive failure is returned as is.
     *
     * @param array<string, string> $extraHeaders
     * @param array<int|string, mixed>|null $jsonBody
     */
    private function requestWithRetry(
        string $method,
        string $endpoint,
        ?EveToken $token,
        array $extraHeaders = [],
        ?array $jsonBody = null,
        ?string $baseUrl = null,
        int $timeout = self::REQUEST_TIMEOUT,
    ): ResponseInterface {
        $response = $this->request($method, $endpoint, $token, $extraHeaders, $jsonBody, $timeout, baseUrl: $baseUrl);
        $statusCode = $response->getStatusCode();

        if ($statusCode !== 420 && $statusCode !== 429) {
            return $response;
        }

        $sleepSeconds = $this->retryDelaySeconds($response, $statusCode, $endpoint, $token);
        $this->logger->warning('ESI {status} received, sleeping {seconds}s before retry', [
            'status' => $statusCode,
            'seconds' => $sleepSeconds,
            'endpoint' => $endpoint,
        ]);
        $this->clock->sleep($sleepSeconds);

        // The error-limit window has just been waited out: throttling again would double the pause.
        return $this->request($method, $endpoint, $token, $extraHeaders, $jsonBody, $timeout, throttle: false, baseUrl: $baseUrl);
    }

    private function unversionedBaseUrl(): string
    {
        return str_ends_with($this->baseUrl, self::VERSION_SEGMENT)
            ? substr($this->baseUrl, 0, -strlen(self::VERSION_SEGMENT))
            : $this->baseUrl;
    }

    /**
     * Records the error-limit headers of a 420/429 response, releases its body and returns
     * how long to wait before replaying it: Retry-After for a 429, else the error-limit reset.
     */
    private function retryDelaySeconds(ResponseInterface $response, int $statusCode, string $endpoint, ?EveToken $token): int
    {
        $this->processRateLimitHeaders($response, $endpoint, $token);
        $this->errorBudget->recordLimitedResponse($statusCode, $endpoint);
        // Consume response body to prevent curl handle issues
        $response->getContent(false);

        return $statusCode === 429
            ? $this->retryAfterSeconds($response) ?? $this->errorLimitWaitSeconds()
            : $this->errorLimitWaitSeconds();
    }

    /**
     * Seconds requested by the Retry-After header, capped; null when absent or not a delay in seconds.
     */
    private function retryAfterSeconds(ResponseInterface $response): ?int
    {
        $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;
        if ($retryAfter === null || !ctype_digit($retryAfter)) {
            return null;
        }

        return min((int) $retryAfter, self::MAX_RETRY_AFTER_SECONDS);
    }

    private function errorLimitWaitSeconds(): int
    {
        $remainingWindow = $this->errorLimitReset - ($this->nowSeconds() - $this->errorLimitObservedAt);

        return max((int) ceil($remainingWindow), 1);
    }

    private function conditionalGet(string $endpoint, ?EveToken $token, string $etag): ResponseInterface
    {
        $response = $this->requestWithRetry('GET', $endpoint, $token, ['If-None-Match' => $etag]);

        $this->processRateLimitHeaders($response, $endpoint, $token);

        if ($response->getStatusCode() === 304) {
            $response->getContent(false);
        }

        return $response;
    }

    /**
     * @param array<string, string> $extra
     * @return array<string, string>
     */
    private function buildHeaders(?EveToken $token, array $extra = []): array
    {
        $headers = ['Accept' => 'application/json', ...$extra];

        if ($token !== null) {
            $accessToken = $this->tokenManager->getValidAccessToken($token);
            $headers['Authorization'] = "Bearer {$accessToken}";
        }

        return $headers;
    }

    /**
     * @return array<mixed>
     */
    private function handleResponse(ResponseInterface $response, string $endpoint, ?EveToken $token): array
    {
        try {
            $statusCode = $response->getStatusCode();
            $this->processRateLimitHeaders($response, $endpoint, $token);

            if ($statusCode >= 200 && $statusCode < 300) {
                return $response->toArray();
            }

            throw $this->failedResponseException($response, $statusCode, $endpoint);
        } catch (TransportExceptionInterface $e) {
            throw EsiApiException::fromResponse(0, 'Network error: ' . $e->getMessage(), $endpoint);
        }
    }

    /**
     * @throws TransportExceptionInterface
     */
    private function failedResponseException(ResponseInterface $response, int $statusCode, string $endpoint): EsiApiException
    {
        // Consume response body to prevent curl handle issues
        $response->getContent(false);
        $this->recordIfLimited($statusCode, $endpoint);

        $message = match ($statusCode) {
            401 => 'Authentication failed',
            403 => 'Access forbidden',
            404 => 'Resource not found',
            420 => 'Error limited',
            429 => 'Rate limit exceeded',
            500, 502, 503, 504 => 'ESI server error',
            default => 'ESI request failed',
        };

        return EsiApiException::fromResponse($statusCode, $message, $endpoint);
    }

    private function processRateLimitHeaders(ResponseInterface $response, string $endpoint, ?EveToken $token): void
    {
        try {
            $headers = $response->getHeaders(false);
            $statusCode = $response->getStatusCode();
        } catch (TransportExceptionInterface) {
            return;
        }

        if (isset($headers['x-esi-error-limit-remain'][0])) {
            $this->errorLimitRemain = (int) $headers['x-esi-error-limit-remain'][0];
            $this->errorLimitObservedAt = $this->nowSeconds();
        }
        if (isset($headers['x-esi-error-limit-reset'][0])) {
            $this->errorLimitReset = (int) $headers['x-esi-error-limit-reset'][0];
        }
        if (isset($headers['x-esi-error-limit-remain'][0], $headers['x-esi-error-limit-reset'][0])) {
            $this->errorBudget->observe($this->errorLimitRemain, $this->errorLimitReset);
        }

        $this->rateLimitBudget->record($endpoint, EsiRateLimitBudget::scopeOf($token), $statusCode, $headers);
    }

    private function recordIfLimited(int $statusCode, string $endpoint): void
    {
        if ($statusCode === 420 || $statusCode === 429) {
            $this->errorBudget->recordLimitedResponse($statusCode, $endpoint);
        }
    }

    private function throttleIfNeeded(): void
    {
        $this->forgetElapsedErrorLimitWindow();

        if ($this->errorLimitRemain < EsiErrorBudget::CRITICAL_BELOW) {
            $sleepSeconds = $this->errorLimitWaitSeconds();
            $this->logger->warning('ESI error limit critical ({remain} remaining), pausing {seconds}s', [
                'remain' => $this->errorLimitRemain,
                'seconds' => $sleepSeconds,
            ]);
            $this->clock->sleep($sleepSeconds);
        } elseif ($this->errorLimitRemain < EsiErrorBudget::LOW_BELOW) {
            $delayMs = (EsiErrorBudget::LOW_BELOW - $this->errorLimitRemain) * 100;
            $this->logger->info('ESI error limit low ({remain} remaining), throttling {delay}ms', [
                'remain' => $this->errorLimitRemain,
                'delay' => $delayMs,
            ]);
            $this->clock->sleep($delayMs / 1000);
        }
    }

    private function forgetElapsedErrorLimitWindow(): void
    {
        if ($this->errorLimitRemain >= self::FULL_ERROR_LIMIT || $this->errorLimitReset <= 0) {
            return;
        }

        if ($this->nowSeconds() - $this->errorLimitObservedAt >= $this->errorLimitReset) {
            $this->errorLimitRemain = self::FULL_ERROR_LIMIT;
            $this->errorLimitReset = 0;
        }
    }

    private function nowSeconds(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }

    private function waitForGroupBudget(?EsiRateLimitDelay $delay): void
    {
        if ($delay === null) {
            return;
        }

        $now = $this->nowSeconds();
        if ($now - $this->pauseWindowStartedAt >= self::PAUSE_BUDGET_WINDOW_SECONDS) {
            $this->pauseWindowStartedAt = $now;
            $this->pausedInWindow = 0.0;
        }
        $seconds = min($delay->seconds, self::MAX_CUMULATIVE_PAUSE_SECONDS - $this->pausedInWindow);
        if ($seconds <= 0.0) {
            $this->logger->warning('ESI group {group} pause budget of {cap}s exhausted, continuing without pause', [
                'group' => $delay->group,
                'cap' => self::MAX_CUMULATIVE_PAUSE_SECONDS,
            ]);

            return;
        }
        $this->pausedInWindow += $seconds;

        if ($delay->isPause) {
            $this->logger->warning('ESI group {group} budget critical (about {remaining} tokens left), pausing {seconds}s', [
                'group' => $delay->group,
                'remaining' => round($delay->estimatedRemaining, 1),
                'seconds' => round($seconds, 1),
            ]);
        } else {
            $this->logger->info('ESI group {group} budget low (about {remaining} tokens left), throttling {delay}ms', [
                'group' => $delay->group,
                'remaining' => round($delay->estimatedRemaining, 1),
                'delay' => (int) round($seconds * 1000),
            ]);
        }
        $this->clock->sleep($seconds);
    }

    /**
     * @param list<string> $cacheTags
     * @return array<mixed>
     */
    private function cacheResponse(string $cacheKey, array $cacheTags, ResponseInterface $response, string $endpoint, ?EveToken $token): array
    {
        $data = $this->handleResponse($response, $endpoint, $token);
        $headers = $this->responseHeaders($response);

        $this->storeInCache($cacheKey, $cacheTags, $data, $headers['etag'][0] ?? null, $headers);

        return $data;
    }

    /**
     * The fresh item expires with ESI's Expires; the revalidation item outlives it so the
     * ETag can still be sent once the data is stale.
     *
     * @param list<string> $cacheTags
     * @param array<mixed> $data
     * @param array<string, list<string>> $headers
     */
    private function storeInCache(string $cacheKey, array $cacheTags, array $data, ?string $etag, array $headers): void
    {
        $this->storeFreshCopy($cacheKey, $cacheTags, $data, $this->expiresAt($headers));

        $revalidationItem = $this->esiCache->getItem($this->getRevalidationCacheKey($cacheKey));
        if ($etag !== null) {
            $this->tagCacheItem($revalidationItem->set(['data' => $data, 'etag' => $etag]), $cacheTags);
            $revalidationItem->expiresAfter(self::REVALIDATION_TTL_SECONDS);
            $this->esiCache->save($revalidationItem);
        } else {
            $this->esiCache->deleteItem($revalidationItem->getKey());
        }
    }

    /**
     * @param list<string> $cacheTags
     * @param array<mixed> $data
     */
    private function storeFreshCopy(string $cacheKey, array $cacheTags, array $data, ?\DateTimeImmutable $expiresAt): void
    {
        $freshItem = $this->esiCache->getItem($cacheKey);
        $this->tagCacheItem($freshItem->set(['data' => $data]), $cacheTags);
        if ($expiresAt !== null) {
            $freshItem->expiresAt($expiresAt);
        } else {
            $freshItem->expiresAfter(self::DEFAULT_CACHE_TTL_SECONDS);
        }
        $this->esiCache->save($freshItem);
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private function expiresAt(array $headers): ?\DateTimeImmutable
    {
        $expires = $headers['expires'][0] ?? null;
        if ($expires === null) {
            return null;
        }

        try {
            return new \DateTimeImmutable($expires);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function responseHeaders(ResponseInterface $response): array
    {
        try {
            return $response->getHeaders(false);
        } catch (TransportExceptionInterface) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private function getCacheTags(?EveToken $token): array
    {
        $characterId = $token?->getCharacter()?->getId();

        return $characterId === null ? [] : [self::cacheTagForCharacter($characterId)];
    }

    /**
     * @param list<string> $cacheTags
     */
    private function tagCacheItem(CacheItemInterface $item, array $cacheTags): void
    {
        if ($cacheTags === []) {
            return;
        }

        if (!$item instanceof ItemInterface) {
            throw new \LogicException('The ESI cache pool must be tag-aware to cache authenticated responses.');
        }

        $item->tag($cacheTags);
    }

    private function getCacheKey(string $endpoint, ?EveToken $token): string
    {
        $key = 'esi_' . md5($endpoint);

        if ($token !== null) {
            $key .= '_' . $token->getCharacter()?->getId()?->toRfc4122();
        }

        return $key;
    }

    private function getRevalidationCacheKey(string $cacheKey): string
    {
        return $cacheKey . '_etag';
    }
}
