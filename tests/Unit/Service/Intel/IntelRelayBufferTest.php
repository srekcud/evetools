<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\IntelRelayBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(IntelRelayBuffer::class)]
#[Group('issue-1670')]
final class IntelRelayBufferTest extends TestCase
{
    private const int NOW_MS = 1_766_577_600_000;
    private const int MINUTE_MS = 60_000;
    private const int CORPORATION_ID = 98_167_001;
    private const int OTHER_CORPORATION_ID = 98_167_002;
    private const int MAX_REPORTS = 200;

    private ArrayAdapter $cache;
    private IntelRelayBuffer $buffer;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->buffer = new IntelRelayBuffer($this->cache);
    }

    public function testTheLifetimeOfARelayedReportIsThirtyMinutes(): void
    {
        self::assertSame(1800, IntelRelayBuffer::LIFETIME_SECONDS);
    }

    public function testRecentReturnsTheReportsOfTheCorporationMostRecentFirst(): void
    {
        $this->buffer->add(self::CORPORATION_ID, [
            $this->reportAt(self::NOW_MS - 5 * self::MINUTE_MS, 31_685_001),
            $this->reportAt(self::NOW_MS - 1 * self::MINUTE_MS, 31_685_002),
        ], self::NOW_MS);
        $this->buffer->add(self::CORPORATION_ID, [
            $this->reportAt(self::NOW_MS - 3 * self::MINUTE_MS, 31_685_003),
        ], self::NOW_MS);

        $recent = $this->buffer->recent(self::CORPORATION_ID, self::NOW_MS);

        self::assertSame([31_685_002, 31_685_003, 31_685_001], array_column($recent, 'solarSystemId'));
        self::assertSame([self::NOW_MS - self::MINUTE_MS, self::NOW_MS - 3 * self::MINUTE_MS, self::NOW_MS - 5 * self::MINUTE_MS], array_column($recent, 'at'));
    }

    public function testReportsOlderThanTheLifetimeAreDroppedOnReadAndTheOneAtTheLimitIsKept(): void
    {
        $this->buffer->add(self::CORPORATION_ID, [
            $this->reportAt(self::NOW_MS - 30 * self::MINUTE_MS, 31_685_001),
            $this->reportAt(self::NOW_MS - 10 * self::MINUTE_MS, 31_685_002),
        ], self::NOW_MS);

        self::assertSame(
            [31_685_002, 31_685_001],
            array_column($this->buffer->recent(self::CORPORATION_ID, self::NOW_MS), 'solarSystemId'),
        );
        self::assertSame(
            [31_685_002],
            array_column($this->buffer->recent(self::CORPORATION_ID, self::NOW_MS + self::MINUTE_MS), 'solarSystemId'),
        );
    }

    public function testReportsOlderThanTheLifetimeAreDroppedOnWrite(): void
    {
        $this->buffer->add(self::CORPORATION_ID, [$this->reportAt(self::NOW_MS - 31 * self::MINUTE_MS, 31_685_001)], self::NOW_MS - 25 * self::MINUTE_MS);

        $this->buffer->add(self::CORPORATION_ID, [$this->reportAt(self::NOW_MS - self::MINUTE_MS, 31_685_002)], self::NOW_MS);

        self::assertSame([31_685_002], array_column($this->buffer->recent(self::CORPORATION_ID, self::NOW_MS - 20 * self::MINUTE_MS), 'solarSystemId'));
    }

    public function testTheBufferKeepsTheTwoHundredMostRecentReports(): void
    {
        $reports = [];
        for ($index = 0; $index < self::MAX_REPORTS + 15; ++$index) {
            $reports[] = $this->reportAt(self::NOW_MS - 20 * self::MINUTE_MS + $index * 1000, 31_685_001);
        }

        $this->buffer->add(self::CORPORATION_ID, $reports, self::NOW_MS);

        $recent = $this->buffer->recent(self::CORPORATION_ID, self::NOW_MS);
        self::assertCount(self::MAX_REPORTS, $recent);
        self::assertSame(self::NOW_MS - 20 * self::MINUTE_MS + (self::MAX_REPORTS + 14) * 1000, $recent[0]['at']);
        self::assertSame(self::NOW_MS - 20 * self::MINUTE_MS + 15 * 1000, $recent[self::MAX_REPORTS - 1]['at']);
    }

    public function testACorporationNeverReadsTheReportsOfAnother(): void
    {
        $this->buffer->add(self::CORPORATION_ID, [$this->reportAt(self::NOW_MS - self::MINUTE_MS, 31_685_001)], self::NOW_MS);
        $this->buffer->add(self::OTHER_CORPORATION_ID, [$this->reportAt(self::NOW_MS - 2 * self::MINUTE_MS, 31_685_002)], self::NOW_MS);

        self::assertSame([31_685_001], array_column($this->buffer->recent(self::CORPORATION_ID, self::NOW_MS), 'solarSystemId'));
        self::assertSame([31_685_002], array_column($this->buffer->recent(self::OTHER_CORPORATION_ID, self::NOW_MS), 'solarSystemId'));
        self::assertSame([], $this->buffer->recent(98_167_003, self::NOW_MS));
        self::assertTrue($this->cache->hasItem('intel_relay_corp_'.self::CORPORATION_ID));
    }

    /**
     * @return array<string, mixed>
     */
    private function reportAt(int $atMs, int $solarSystemId): array
    {
        return [
            'solarSystemId' => $solarSystemId,
            'solarSystemName' => 'System '.$solarSystemId,
            'status' => 'hostile',
            'hostileCount' => 2,
            'pilots' => ['Dras Okoye'],
            'ships' => ['Loki'],
            'channel' => 'aldarin.intel',
            'at' => $atMs,
        ];
    }
}
