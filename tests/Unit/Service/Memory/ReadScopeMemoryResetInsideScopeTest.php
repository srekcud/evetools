<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Memory;

use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadScopeMemory::class)]
#[Group('issue-1543')]
final class ReadScopeMemoryResetInsideScopeTest extends TestCase
{
    private const string PROJECT_PLANS = 'project-plans';

    private int $computations = 0;

    public function testResetInsideAScopeEmptiesTheMemoryForTheScopeThatFollows(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(function () use ($memory): array {
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan before the reset'));
            $memory->reset();

            return $memory->within(fn (): array => [
                $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan after the reset')),
                $memory->remember(self::PROJECT_PLANS, 7, $this->computing('never computed')),
            ]);
        });

        self::assertSame(['plan after the reset', 'plan after the reset'], $answers);
        self::assertSame(2, $this->computations);
    }

    public function testScopeStartedAfterAResetInsideAScopeEmptiesItsMemoryWhenItEnds(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(function () use ($memory): array {
            $memory->reset();
            $memory->within(fn (): mixed => $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan of the first scope')));

            return $memory->within(fn (): array => [
                $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan of the second scope')),
                $memory->remember(self::PROJECT_PLANS, 7, $this->computing('never computed')),
            ]);
        });

        self::assertSame(['plan of the second scope', 'plan of the second scope'], $answers);
        self::assertSame(2, $this->computations);
    }

    public function testResetOutsideAnyScopeLeavesTheNextScopeRetainingItsReads(): void
    {
        $memory = new ReadScopeMemory();
        $memory->reset();

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan')),
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('never computed')),
        ]);

        self::assertSame(['plan', 'plan'], $answers);
        self::assertSame(1, $this->computations);
    }

    public function testScopeStartedAfterAResetInsideAnEndedScopeStillRetainsItsReads(): void
    {
        $memory = new ReadScopeMemory();
        $memory->within(function () use ($memory): void {
            $memory->reset();
        });

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan')),
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('never computed')),
        ]);

        self::assertSame(['plan', 'plan'], $answers);
        self::assertSame(1, $this->computations);
    }

    private function computing(mixed $value): \Closure
    {
        return function () use ($value): mixed {
            ++$this->computations;

            return $value;
        };
    }
}
