<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EsiClient::class)]
final class EsiClientErrorLimitWindowTest extends TestCase
{
    private const int CRITICAL_REMAIN = 5;
    private const int WINDOW_SECONDS = 30;
    private const int AFTER_WINDOW_SECONDS = 31;
    private const int INSIDE_WINDOW_SECONDS = 10;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-28 12:00:00');
    }

    public function testACriticalBudgetObservedEarlierDoesNotPauseOnceItsWindowHasElapsed(): void
    {
        $esiClient = $this->esiClient([$this->response(self::CRITICAL_REMAIN, self::WINDOW_SECONDS), $this->response(100, 0)]);
        $esiClient->get('/status/');
        $this->clock->sleep(self::AFTER_WINDOW_SECONDS);
        $before = $this->clock->now();

        $esiClient->get('/status/');

        self::assertEquals($before, $this->clock->now());
    }

    public function testACriticalBudgetStillInsideItsWindowPausesTheNextCall(): void
    {
        $esiClient = $this->esiClient([$this->response(self::CRITICAL_REMAIN, self::WINDOW_SECONDS), $this->response(100, 0)]);
        $esiClient->get('/status/');
        $this->clock->sleep(self::INSIDE_WINDOW_SECONDS);
        $before = $this->clock->now();

        $esiClient->get('/status/');

        self::assertGreaterThan($before, $this->clock->now());
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function esiClient(array $responses): EsiClient
    {
        return new EsiClient(
            httpClient: new MockHttpClient($responses),
            esiCache: new ArrayAdapter(),
            tokenManager: $this->createStub(TokenManager::class),
            baseUrl: 'https://esi.test/latest',
            logger: new NullLogger(),
            clock: $this->clock,
        );
    }

    private function response(int $remain, int $reset): MockResponse
    {
        return new MockResponse('{}', [
            'http_code' => 200,
            'response_headers' => [
                'Content-Type' => 'application/json',
                'X-Esi-Error-Limit-Remain' => (string) $remain,
                'X-Esi-Error-Limit-Reset' => (string) $reset,
            ],
        ]);
    }
}
