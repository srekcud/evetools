<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ESI;

use App\Service\ESI\Dto\EsiErrorBudgetFamilyCount;
use App\Service\ESI\Dto\EsiErrorBudgetHourCount;
use App\Service\ESI\EsiErrorBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(EsiErrorBudget::class)]
class EsiErrorBudgetTest extends TestCase
{
    private const START = '2026-11-11 10:30:00';
    private const FAMILY_ASSETS = '/characters/{id}/assets/';
    private const HOURS_IN_WINDOW = 24;

    private MockClock $clock;
    private ArrayAdapter $pool;

    protected function setUp(): void
    {
        $this->clock = new MockClock(self::START . ' UTC');
        $this->pool = new ArrayAdapter();
    }

    public function testSnapshotWithoutObservationIsUnknown(): void
    {
        $snapshot = $this->budget()->snapshot();

        $this->assertNull($snapshot->remain);
        $this->assertNull($snapshot->resetSeconds);
        $this->assertNull($snapshot->observedAt);
        $this->assertNull($snapshot->windowEndsAt);
        $this->assertSame('unknown', $snapshot->level);
        $this->assertSame(0, $snapshot->limited420);
        $this->assertSame(0, $snapshot->limited429);
        $this->assertSame([], $snapshot->byFamily);
        $this->assertCount(self::HOURS_IN_WINDOW, $snapshot->hourly);
    }

    public function testObservationIsKeptWithItsTimestampAndWindowEnd(): void
    {
        $this->budget()->observe(73, 40);

        $snapshot = $this->budget()->snapshot();

        $this->assertSame(73, $snapshot->remain);
        $this->assertSame(40, $snapshot->resetSeconds);
        $this->assertSame('2026-11-11T10:30:00+00:00', $snapshot->observedAt);
        $this->assertSame('2026-11-11T10:30:40+00:00', $snapshot->windowEndsAt);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function remainLevels(): iterable
    {
        yield 'full budget' => [100, 'ok'];
        yield 'twenty remain' => [20, 'ok'];
        yield 'nineteen remain' => [19, 'low'];
        yield 'five remain' => [5, 'low'];
        yield 'four remain' => [4, 'critical'];
        yield 'none remain' => [0, 'critical'];
    }

    #[DataProvider('remainLevels')]
    public function testLevelFollowsTheRemainingBudget(int $remain, string $expectedLevel): void
    {
        $this->budget()->observe($remain, 60);

        $this->assertSame($expectedLevel, $this->budget()->snapshot()->level);
    }

    public function testLevelIsUnknownOnceTheResetWindowHasElapsed(): void
    {
        $this->budget()->observe(3, 60);
        $this->clock->sleep(61);

        $snapshot = $this->budget()->snapshot();

        $this->assertSame('unknown', $snapshot->level);
        $this->assertSame(3, $snapshot->remain);
    }

    public function testObservationIsSharedBetweenProcessesUsingTheSamePool(): void
    {
        $this->budget()->observe(12, 60);

        $otherProcess = $this->budget();

        $this->assertSame(12, $otherProcess->snapshot()->remain);
    }

    public function testSameRemainWithinThirtySecondsIsNotWrittenAgain(): void
    {
        $budget = $this->budget();
        $budget->observe(50, 60);
        $this->clock->sleep(10);
        $budget->observe(50, 60);

        $this->assertSame('2026-11-11T10:30:00+00:00', $budget->snapshot()->observedAt);
    }

    public function testSameRemainAfterThirtySecondsIsWrittenAgain(): void
    {
        $budget = $this->budget();
        $budget->observe(50, 60);
        $this->clock->sleep(31);
        $budget->observe(50, 60);

        $this->assertSame('2026-11-11T10:30:31+00:00', $budget->snapshot()->observedAt);
    }

    public function testChangedRemainIsWrittenAtOnce(): void
    {
        $budget = $this->budget();
        $budget->observe(50, 60);
        $this->clock->sleep(1);
        $budget->observe(49, 59);

        $snapshot = $budget->snapshot();

        $this->assertSame(49, $snapshot->remain);
        $this->assertSame('2026-11-11T10:30:01+00:00', $snapshot->observedAt);
    }

    public function testLimitedResponsesAreCountedPerStatusAndEndpointFamily(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/characters/123/assets/?page=2');
        $budget->recordLimitedResponse(429, '/characters/456/assets/');
        $budget->recordLimitedResponse(420, '/characters/456/assets/');
        $budget->recordLimitedResponse(420, '/universe/types/34/');

        $snapshot = $budget->snapshot();

        $this->assertSame(3, $snapshot->limited420);
        $this->assertSame(1, $snapshot->limited429);
        $this->assertEquals(
            [
                new EsiErrorBudgetFamilyCount(self::FAMILY_ASSETS, 2, 1),
                new EsiErrorBudgetFamilyCount('/universe/types/{id}/', 1, 0),
            ],
            $snapshot->byFamily,
        );
    }

    public function testLimitedResponsesAreBucketedByUtcHour(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');
        $this->clock->sleep(3600);
        $budget->recordLimitedResponse(429, '/status/');

        $hourly = $budget->snapshot()->hourly;

        $this->assertCount(self::HOURS_IN_WINDOW, $hourly);
        $this->assertSame('2026-11-11T11:00:00+00:00', $hourly[self::HOURS_IN_WINDOW - 1]->hour);
        $this->assertSame(['limited420' => 0, 'limited429' => 1], $this->countsOf($hourly[self::HOURS_IN_WINDOW - 1]));
        $this->assertSame(['limited420' => 1, 'limited429' => 0], $this->countsOf($hourly[self::HOURS_IN_WINDOW - 2]));
        $this->assertSame('2026-11-10T12:00:00+00:00', $hourly[0]->hour);
    }

    public function testTheCountsOfOneFamilyAreSummedAcrossTheHours(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');
        $this->clock->sleep(3600);
        $budget->recordLimitedResponse(420, '/status/');
        $budget->recordLimitedResponse(429, '/status/');

        $families = $budget->snapshot()->byFamily;

        $this->assertEquals([new EsiErrorBudgetFamilyCount('/status/', 2, 1)], $families);
    }

    public function testFamiliesAreSortedByTheirTotalOfLimitedResponses(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/characters/1/skills/');
        $budget->recordLimitedResponse(420, '/characters/1/skills/');
        $budget->recordLimitedResponse(420, '/characters/1/skills/');
        $budget->recordLimitedResponse(420, '/universe/types/34/');
        $budget->recordLimitedResponse(429, '/universe/types/34/');
        $budget->recordLimitedResponse(429, '/universe/types/34/');
        $budget->recordLimitedResponse(429, '/universe/types/34/');
        $budget->recordLimitedResponse(429, '/universe/types/34/');

        $families = $budget->snapshot()->byFamily;

        $this->assertSame(['/universe/types/{id}/', '/characters/{id}/skills/'], array_map(static fn (EsiErrorBudgetFamilyCount $family): string => $family->family, $families));
    }

    public function testResponseLimitedTwentyThreeHoursAgoIsStillCounted(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');
        $this->clock->sleep(23 * 3600);

        $this->assertSame(1, $budget->snapshot()->limited420);
    }

    public function testResponseLimitedTwentyFiveHoursAgoIsOutsideTheWindow(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');
        $this->clock->sleep(25 * 3600);

        $snapshot = $budget->snapshot();

        $this->assertSame(0, $snapshot->limited420);
        $this->assertSame([], $snapshot->byFamily);
    }

    public function testCacheFailureNeverBreaksTheCaller(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $warnings = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                if ($level === 'warning') {
                    $this->warnings[] = (string) $message;
                }
            }
        };
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willThrowException(new \RuntimeException('redis down'));
        $budget = new EsiErrorBudget($pool, $logger, $this->clock);

        $budget->observe(10, 60);
        $budget->recordLimitedResponse(420, '/status/');

        $this->assertCount(2, $logger->warnings);
    }

    public function testReadableHoursReportNoHourNotRead(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');

        $snapshot = $budget->snapshot();

        $this->assertSame(0, $snapshot->hoursNotRead);
        $this->assertSame(1, $snapshot->limited420);
    }

    public function testUnreadableHourIsUnknownInsteadOfZeroAndTheOtherHoursAreKept(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(420, '/status/');
        $this->clock->sleep(3600);
        $pool = $this->poolFailingOnHour('2026111110');
        $partial = new EsiErrorBudget($pool, clock: $this->clock);

        $snapshot = $partial->snapshot();

        $this->assertSame(1, $snapshot->hoursNotRead);
        $this->assertSame(0, $snapshot->limited420);
        $this->assertSame(0, $snapshot->limited429);
        $unreadable = $snapshot->hourly[self::HOURS_IN_WINDOW - 2];
        $this->assertSame('2026-11-11T10:00:00+00:00', $unreadable->hour);
        $this->assertNull($unreadable->limited420);
        $this->assertNull($unreadable->limited429);
        $this->assertSame(0, $snapshot->hourly[self::HOURS_IN_WINDOW - 1]->limited420);
    }

    public function testReadableHoursStillCountWhenAnotherHourIsUnreadable(): void
    {
        $budget = $this->budget();
        $budget->recordLimitedResponse(429, '/status/');
        $this->clock->sleep(3600);
        $budget->recordLimitedResponse(420, '/universe/types/34/');
        $partial = new EsiErrorBudget($this->poolFailingOnHour('2026111110'), clock: $this->clock);

        $snapshot = $partial->snapshot();

        $this->assertSame(1, $snapshot->hoursNotRead);
        $this->assertSame(1, $snapshot->limited420);
        $this->assertSame(0, $snapshot->limited429);
        $this->assertSame('/universe/types/{id}/', $snapshot->byFamily[0]->family);
    }

    public function testEveryHourUnreadableGivesNullTotals(): void
    {
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willThrowException(new \RuntimeException('redis down'));
        $budget = new EsiErrorBudget($pool, clock: $this->clock);

        $snapshot = $budget->snapshot();

        $this->assertSame(self::HOURS_IN_WINDOW, $snapshot->hoursNotRead);
        $this->assertNull($snapshot->limited420);
        $this->assertNull($snapshot->limited429);
        $this->assertSame([], $snapshot->byFamily);
        $this->assertNull($snapshot->hourly[0]->limited420);
        $this->assertSame('unknown', $snapshot->level);
    }

    private function poolFailingOnHour(string $hourKeySuffix): CacheItemPoolInterface
    {
        $pool = $this->createStub(CacheItemPoolInterface::class);
        $pool->method('getItem')->willReturnCallback(
            fn (string $key) => $key === 'esi_limited_' . $hourKeySuffix
                ? throw new \RuntimeException('redis down')
                : $this->pool->getItem($key),
        );

        return $pool;
    }

    private function budget(): EsiErrorBudget
    {
        return new EsiErrorBudget($this->pool, clock: $this->clock);
    }

    /**
     * @return array{limited420: int, limited429: int}
     */
    private function countsOf(EsiErrorBudgetHourCount $hour): array
    {
        return ['limited420' => $hour->limited420, 'limited429' => $hour->limited429];
    }
}
