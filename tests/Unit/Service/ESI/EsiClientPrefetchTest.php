<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Entity\EveToken;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Service\ESI\Dto\EsiBatchRequest;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EsiClient::class)]
#[Group('issue-1865')]
final class EsiClientPrefetchTest extends TestCase
{
    private const string BASE_URL = 'https://esi.test/latest';
    private const array PATHS = [
        '/characters/2112186501/location/',
        '/characters/2112186501/online/',
        '/characters/2112186502/location/',
        '/characters/2112186502/online/',
    ];

    /** @var list<string> */
    private array $esiEvents = [];

    /** @var list<array<string, list<string>>> */
    private array $sentHeaders = [];

    public function testEveryMissingCopyIsRequestedBeforeTheFirstAnswerIsReadThenServedFromTheCache(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::PATHS[0] => [$this->answer(self::PATHS[0], ['solar_system_id' => 30_000_142])],
            self::PATHS[1] => [$this->answer(self::PATHS[1], ['online' => true])],
            self::PATHS[2] => [$this->answer(self::PATHS[2], ['solar_system_id' => 30_000_144])],
            self::PATHS[3] => [$this->answer(self::PATHS[3], ['online' => false])],
        ]);

        $esiClient->prefetch($this->publicRequests(self::PATHS));

        self::assertSame(
            array_map(static fn (string $path): string => 'request '.$path, self::PATHS),
            array_slice($this->esiEvents, 0, 4),
        );
        self::assertSame(
            [['solar_system_id' => 30_000_142], ['online' => true], ['solar_system_id' => 30_000_144], ['online' => false]],
            array_map($esiClient->getWithCache(...), self::PATHS),
        );
        self::assertCount(4, $this->sentHeaders);
    }

    public function testAFreshCopySendsNothing(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::PATHS[0] => [$this->answer(self::PATHS[0], ['solar_system_id' => 30_000_142])],
        ]);
        $esiClient->getWithCache(self::PATHS[0]);

        $esiClient->prefetch($this->publicRequests([self::PATHS[0]]));

        self::assertCount(1, $this->sentHeaders);
    }

    public function testAStaleCopyIsRevalidatedWithItsEtagAndBecomesFreshAgainOn304(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::PATHS[0] => [
                $this->answer(self::PATHS[0], ['solar_system_id' => 30_000_142], '-1 minute', 'etag-location'),
                new MockResponse('', ['http_code' => 304, 'response_headers' => ['Expires' => $this->httpDate('+5 minutes')]]),
            ],
        ]);
        $esiClient->getWithCache(self::PATHS[0]);

        $esiClient->prefetch($this->publicRequests([self::PATHS[0]]));

        self::assertSame(['If-None-Match: etag-location'], $this->sentHeaders[1]['if-none-match'] ?? []);
        self::assertSame(['solar_system_id' => 30_000_142], $esiClient->getWithCache(self::PATHS[0]));
        self::assertCount(2, $this->sentHeaders);
    }

    public function testAFailedAnswerThrowsNothingAndLeavesOnlyItsOwnUrlUncached(): void
    {
        $esiClient = $this->esiClientAnswering([
            self::PATHS[0] => [new MockResponse('{"error":"boom"}', ['http_code' => 500]), new MockResponse('{"error":"boom"}', ['http_code' => 500])],
            self::PATHS[1] => [new MockResponse('', ['error' => 'connection reset']), $this->answer(self::PATHS[1], ['online' => true])],
            self::PATHS[2] => [new MockResponse('not json', ['http_code' => 200]), $this->answer(self::PATHS[2], ['solar_system_id' => 30_000_144])],
            self::PATHS[3] => [$this->answer(self::PATHS[3], ['online' => false])],
        ]);

        $esiClient->prefetch($this->publicRequests(self::PATHS));

        self::assertCount(4, $this->sentHeaders);
        self::assertSame(['online' => false], $esiClient->getWithCache(self::PATHS[3]));
        self::assertSame(['online' => true], $esiClient->getWithCache(self::PATHS[1]));
        self::assertSame(['solar_system_id' => 30_000_144], $esiClient->getWithCache(self::PATHS[2]));
        try {
            $esiClient->getWithCache(self::PATHS[0]);
            self::fail('The failed URL must be requested again and fail.');
        } catch (EsiApiException $exception) {
            self::assertSame(500, $exception->statusCode);
        }
        self::assertCount(7, $this->sentHeaders);
    }

    public function testATokenToReconnectThrowsNothingFromThePrefetch(): void
    {
        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willThrowException(new EveAuthRequiredException('Reconnect the character'));
        $esiClient = $this->esiClientAnswering([], $tokenManager);

        $esiClient->prefetch([new EsiBatchRequest(self::PATHS[0], new EveToken())]);

        self::assertSame([], $this->sentHeaders);
        $this->expectException(EveAuthRequiredException::class);
        $esiClient->getWithCache(self::PATHS[0], new EveToken());
    }

    /**
     * @param list<string> $paths
     *
     * @return list<EsiBatchRequest>
     */
    private function publicRequests(array $paths): array
    {
        return array_map(static fn (string $path): EsiBatchRequest => new EsiBatchRequest($path, null), $paths);
    }

    /**
     * @param array<string, list<MockResponse>> $answersByPath
     */
    private function esiClientAnswering(array $answersByPath, ?TokenManager $tokenManager = null): EsiClient
    {
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$answersByPath): MockResponse {
            $path = substr($url, strlen(self::BASE_URL));
            $this->esiEvents[] = 'request '.$path;
            $this->sentHeaders[] = $options['normalized_headers'];
            $answer = isset($answersByPath[$path]) ? array_shift($answersByPath[$path]) : null;

            return $answer ?? self::fail('Unexpected request: '.$url);
        });

        return new EsiClient(
            $httpClient,
            new TagAwareAdapter(new ArrayAdapter()),
            $tokenManager ?? $this->createStub(TokenManager::class),
            self::BASE_URL,
            new NullLogger(),
            new MockClock(),
        );
    }

    /**
     * @param array<mixed> $body
     */
    private function answer(string $path, array $body, string $expiresIn = '+5 minutes', ?string $etag = null): MockResponse
    {
        $chunks = (function () use ($path, $body): \Generator {
            $this->esiEvents[] = 'read '.$path;
            yield json_encode($body, JSON_THROW_ON_ERROR);
        })();
        $headers = ['Content-Type' => 'application/json', 'Expires' => $this->httpDate($expiresIn)];
        if (null !== $etag) {
            $headers['ETag'] = $etag;
        }

        return new MockResponse($chunks, ['http_code' => 200, 'response_headers' => $headers]);
    }

    private function httpDate(string $relative): string
    {
        return (new \DateTimeImmutable($relative, new \DateTimeZone('UTC')))->format('D, d M Y H:i:s \G\M\T');
    }
}
