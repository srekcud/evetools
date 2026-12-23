<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Memory;

use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReadScopeMemory::class)]
#[Group('issue-1542')]
#[Group('issue-1543')]
final class ReadScopeMemoryTest extends TestCase
{
    private const string CORPORATION_ASSETS = 'corporation-assets';
    private const string PROJECT_PLANS = 'project-plans';

    private int $computations = 0;

    public function testOutsideAScopeEveryCallComputesAndNothingIsRetained(): void
    {
        $memory = new ReadScopeMemory();

        $first = $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('first read'));
        $second = $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('second read'));

        self::assertSame(['first read', 'second read'], [$first, $second]);
        self::assertSame(2, $this->computations);
    }

    public function testInsideAScopeTheSameKeyIsComputedOnce(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('assets of the corporation')),
            $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('never computed')),
            $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('never computed either')),
        ]);

        self::assertSame(['assets of the corporation', 'assets of the corporation', 'assets of the corporation'], $answers);
        self::assertSame(1, $this->computations);
    }

    public function testInsideAScopeAnotherKeyOfTheSameNamespaceIsComputedApart(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('corporation 98154201')),
            $memory->remember(self::CORPORATION_ASSETS, 98_154_202, $this->computing('corporation 98154202')),
            $memory->remember(self::CORPORATION_ASSETS, 98_154_201, $this->computing('never computed')),
        ]);

        self::assertSame(['corporation 98154201', 'corporation 98154202', 'corporation 98154201'], $answers);
        self::assertSame(2, $this->computations);
    }

    public function testTheSameKeyInTwoNamespacesIsKeptApart(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::CORPORATION_ASSETS, 42, $this->computing('assets')),
            $memory->remember(self::PROJECT_PLANS, 42, $this->computing('plan')),
            $memory->remember(self::CORPORATION_ASSETS, 42, $this->computing('never computed')),
            $memory->remember(self::PROJECT_PLANS, 42, $this->computing('never computed either')),
        ]);

        self::assertSame(['assets', 'plan', 'assets', 'plan'], $answers);
        self::assertSame(2, $this->computations);
    }

    public function testNullIsRetainedInsideAScope(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(fn (): array => [
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing(null)),
            $memory->remember(self::PROJECT_PLANS, 7, $this->computing('a plan')),
        ]);

        self::assertSame([null, null], $answers);
        self::assertSame(1, $this->computations);
    }

    public function testExceptionIsNeverRetainedAndTheNextCallComputesAgain(): void
    {
        $memory = new ReadScopeMemory();

        $answer = $memory->within(function () use ($memory): string {
            try {
                $memory->remember(self::PROJECT_PLANS, 7, function (): never {
                    ++$this->computations;

                    throw new \RuntimeException('plan unavailable');
                });
            } catch (\RuntimeException) {
            }

            return $memory->remember(self::PROJECT_PLANS, 7, $this->computing('plan of the second attempt'));
        });

        self::assertSame('plan of the second attempt', $answer);
        self::assertSame(2, $this->computations);
    }

    public function testNestedScopesKeepTheMemoryUntilTheOutermostOneEnds(): void
    {
        $memory = new ReadScopeMemory();

        $memory->within(function () use ($memory): void {
            $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('assets'));
            $memory->within(function () use ($memory): void {
                $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('never computed'));
            });
            $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('never computed either'));
        });

        self::assertSame(1, $this->computations);
        $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('assets after the scope'));
        self::assertSame(2, $this->computations);
    }

    public function testMemoryIsEmptiedWhenTheOutermostScopeEnds(): void
    {
        $memory = new ReadScopeMemory();
        $memory->within(fn (): mixed => $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('first request')));

        $answer = $memory->within(fn (): mixed => $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('second request')));

        self::assertSame('second request', $answer);
        self::assertSame(2, $this->computations);
    }

    public function testMemoryIsEmptiedWhenTheScopeEndsOnAnException(): void
    {
        $memory = new ReadScopeMemory();

        try {
            $memory->within(function () use ($memory): void {
                $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('assets'));

                throw new \DomainException('request failed');
            });
            self::fail('The exception of the scope must go through.');
        } catch (\DomainException $failure) {
            self::assertSame('request failed', $failure->getMessage());
        }

        $memory->within(fn (): mixed => $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('assets of the next request')));
        self::assertSame(2, $this->computations);
    }

    public function testWithinReturnsWhatTheScopeReturns(): void
    {
        self::assertSame('answer', (new ReadScopeMemory())->within(static fn (): string => 'answer'));
    }

    public function testResetEmptiesTheMemoryAndBringsTheDepthBackToZeroSoLaterReadsAreNotRetained(): void
    {
        $memory = new ReadScopeMemory();

        $answers = $memory->within(function () use ($memory): array {
            $beforeReset = $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('before reset'));
            $memory->reset();

            return [
                $beforeReset,
                $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('first after reset')),
                $memory->remember(self::CORPORATION_ASSETS, 1, $this->computing('second after reset')),
            ];
        });

        self::assertSame(['before reset', 'first after reset', 'second after reset'], $answers);
        self::assertSame(3, $this->computations);
    }

    private function computing(mixed $value): \Closure
    {
        return function () use ($value): mixed {
            ++$this->computations;

            return $value;
        };
    }
}
