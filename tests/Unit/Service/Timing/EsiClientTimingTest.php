<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Timing;

use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Timing\RequestTiming;
use App\Service\Timing\TimedClock;
use App\Service\Timing\TimedHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(TimedHttpClient::class)]
#[CoversClass(TimedClock::class)]
#[Group('issue-1904')]
final class EsiClientTimingTest extends TestCase
{
    private const BODY_DELAY_MICROSECONDS = 20_000;

    private RequestTiming $timing;

    protected function setUp(): void
    {
        $this->timing = new RequestTiming();
    }

    public function testAFreshCacheAnswerCountsAsACacheHitAndNotAsACall(): void
    {
        $esiClient = $this->esiClient([
            $this->jsonResponse('{"name":"Jita"}'),
            $this->jsonResponse('{"name":"Amarr"}'),
        ]);

        $esiClient->getWithCache('/universe/systems/30000142/');
        $esiClient->getWithCache('/universe/systems/30000142/');
        $esiClient->getWithCache('/universe/systems/30000142/');
        $esiClient->get('/universe/systems/30002187/');

        self::assertSame(['calls' => 2, 'hits' => 2], $this->esiCounts());
    }

    public function testARetryAfterAnErrorLimitCountsTwoCallsAndThePauseIsEsiTime(): void
    {
        $esiClient = $this->esiClient([
            $this->jsonResponse('{"error":"error limited"}', 420),
            $this->jsonResponse('{"name":"Jita"}'),
        ]);

        $esiClient->get('/universe/systems/30000142/');

        self::assertSame(['calls' => 2, 'hits' => 0], $this->esiCounts());
        self::assertGreaterThanOrEqual(1000.0, $this->esiMilliseconds());
        self::assertLessThan(2000.0, $this->esiMilliseconds());
    }

    public function testABatchCountsEveryRequestAndItsBlockedTimeOnlyOnce(): void
    {
        $esiClient = $this->esiClient([
            $this->slowResponse('{"type_id":34}'),
            $this->slowResponse('{"type_id":35}'),
            $this->slowResponse('{"type_id":36}'),
        ]);

        $start = hrtime(true);
        $esiClient->getBatch(['/universe/types/34/', '/universe/types/35/', '/universe/types/36/']);
        $elapsedMilliseconds = (hrtime(true) - $start) / 1_000_000;

        self::assertSame(['calls' => 3, 'hits' => 0], $this->esiCounts());
        self::assertGreaterThanOrEqual(3 * self::BODY_DELAY_MICROSECONDS / 1000, $this->esiMilliseconds());
        self::assertLessThanOrEqual($elapsedMilliseconds + 0.1, $this->esiMilliseconds());
    }

    private function esiClient(array $responses): EsiClient
    {
        return new EsiClient(
            httpClient: new TimedHttpClient(new MockHttpClient($responses), $this->timing),
            esiCache: new TagAwareAdapter(new ArrayAdapter()),
            tokenManager: $this->createStub(TokenManager::class),
            baseUrl: 'https://esi.test/latest',
            logger: new NullLogger(),
            clock: new TimedClock(new MockClock(), $this->timing),
            timing: $this->timing,
        );
    }

    private function esiCounts(): array
    {
        $header = $this->timing->headerValue(5000.0);
        self::assertSame(1, preg_match('/desc="(\d+) calls", esi-cache;desc="(\d+) hits"/', $header, $matches), $header);

        return ['calls' => (int) $matches[1], 'hits' => (int) $matches[2]];
    }

    private function esiMilliseconds(): float
    {
        $header = $this->timing->headerValue(5000.0);
        self::assertSame(1, preg_match('/ esi;dur=(\d+\.\d);/', $header, $matches), $header);

        return (float) $matches[1];
    }

    private function slowResponse(string $body): MockResponse
    {
        $delayedBody = static function () use ($body): \Generator {
            usleep(self::BODY_DELAY_MICROSECONDS);
            yield $body;
        };

        return $this->jsonResponse($delayedBody());
    }

    private function jsonResponse(string|\Generator $body, int $statusCode = 200): MockResponse
    {
        return new MockResponse($body, [
            'http_code' => $statusCode,
            'response_headers' => [
                'Content-Type' => 'application/json',
                'X-Esi-Error-Limit-Remain' => '100',
                'X-Esi-Error-Limit-Reset' => '0',
                'Expires' => gmdate('D, d M Y H:i:s', time() + 300).' GMT',
            ],
        ]);
    }
}
