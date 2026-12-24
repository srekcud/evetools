<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Service\Intel\PilotDangerScore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PilotDangerScore::class)]
#[Group('issue-1671')]
final class PilotDangerScoreTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int, string}>
     */
    public static function specExamples(): iterable
    {
        yield 'veteran hunter' => [412, 37, 12, 92, 'high'];
        yield 'mid pilot' => [96, 41, 5, 63, 'medium'];
        yield 'mostly victim' => [3, 19, 0, 12, 'low'];
        yield 'flawless and active' => [1000, 0, 10, 100, 'high'];
        yield 'one kill, never lost' => [1, 0, 0, 34, 'medium'];
        yield 'recent kills beyond ten stay capped' => [1000, 0, 50, 100, 'high'];
        yield 'destroyed beyond a thousand stay capped' => [10_000, 0, 0, 70, 'high'];
        yield 'never destroyed anything' => [0, 5, 0, 0, 'low'];
    }

    #[DataProvider('specExamples')]
    public function testScoreAndLevelMatchTheSpecExamples(int $shipsDestroyed, int $shipsLost, int $recentKills, int $expectedScore, string $expectedLevel): void
    {
        $score = PilotDangerScore::score($shipsDestroyed, $shipsLost, $recentKills);

        $this->assertSame($expectedScore, $score);
        $this->assertSame($expectedLevel, PilotDangerScore::levelOf($score));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function levelBoundaries(): iterable
    {
        yield 'just below medium' => [29, 'low'];
        yield 'medium starts' => [30, 'medium'];
        yield 'just below high' => [69, 'medium'];
        yield 'high starts' => [70, 'high'];
    }

    #[DataProvider('levelBoundaries')]
    public function testLevelChangesExactlyAtThirtyAndSeventy(int $score, string $expectedLevel): void
    {
        $this->assertSame($expectedLevel, PilotDangerScore::levelOf($score));
    }
}
