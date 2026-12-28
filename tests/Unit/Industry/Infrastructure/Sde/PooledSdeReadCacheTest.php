<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Infrastructure\Sde\PooledSdeReadCache;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Industry\Infrastructure\Sde\SdeReadCache;
use App\Repository\SdeBuildStateRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(PooledSdeReadCache::class)]
#[Group('issue-1729')]
final class PooledSdeReadCacheTest extends TestCase
{
    private const int BUILD = 3_100_000;
    private const int NEXT_BUILD = 3_100_001;

    private ArrayAdapter $pool;
    private string $containerFile;
    private int $loads = 0;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
        $this->containerFile = tempnam(sys_get_temp_dir(), 'container');
        touch($this->containerFile, 1_000_000);
    }

    protected function tearDown(): void
    {
        @unlink($this->containerFile);
    }

    public function testSecondRequestReadsTheValueFromThePoolInsteadOfTheLoader(): void
    {
        $firstRequest = $this->cache(self::BUILD);
        $secondRequest = $this->cache(self::BUILD);

        $first = $firstRequest->remember('recipe.1', $this->loader(['tritanium' => 1500]));
        $second = $secondRequest->remember('recipe.1', $this->loader(['tritanium' => 9999]));

        self::assertSame(['tritanium' => 1500], $first);
        self::assertSame(['tritanium' => 1500], $second);
        self::assertSame(1, $this->loads);
    }

    public function testNullIsCachedLikeAnyOtherValue(): void
    {
        $this->cache(self::BUILD)->remember('volume.1', $this->loader(null));
        $value = $this->cache(self::BUILD)->remember('volume.1', $this->loader(5.0));

        self::assertNull($value);
        self::assertSame(1, $this->loads);
    }

    public function testDistinctKeysAreLoadedSeparately(): void
    {
        $cache = $this->cache(self::BUILD);

        $cache->remember('volume.1', $this->loader(1.0));
        $cache->remember('volume.2', $this->loader(2.0));

        self::assertSame(2, $this->loads);
    }

    public function testNewImportedBuildNeverReadsTheValuesOfTheOldOne(): void
    {
        $this->cache(self::BUILD)->remember('volume.1', $this->loader(1.0));

        $value = $this->cache(self::NEXT_BUILD)->remember('volume.1', $this->loader(2.0));

        self::assertSame(2.0, $value);
        self::assertSame(2, $this->loads);
    }

    public function testNewCodeVersionNeverReadsTheValuesOfTheOldOne(): void
    {
        $this->cache(self::BUILD)->remember('volume.1', $this->loader(1.0));
        touch($this->containerFile, 2_000_000);

        $value = $this->cache(self::BUILD)->remember('volume.1', $this->loader(2.0));

        self::assertSame(2.0, $value);
    }

    public function testWithoutImportedBuildEveryReadGoesToTheLoaderAndNothingIsStored(): void
    {
        $cache = $this->cache(null);

        $cache->remember('volume.1', $this->loader(1.0));
        $cache->remember('volume.1', $this->loader(1.0));

        self::assertSame(2, $this->loads);
        self::assertSame(0, $this->poolSize());
    }

    public function testWithoutReadableContainerFileEveryReadGoesToTheLoader(): void
    {
        $cache = new PooledSdeReadCache($this->pool, $this->buildState(self::BUILD), $this->containerFile.'.missing', $this->usage());

        $cache->remember('volume.1', $this->loader(1.0));
        $cache->remember('volume.1', $this->loader(1.0));

        self::assertSame(2, $this->loads);
    }

    public function testFailureOfTheLoaderReachesTheCallerAndIsNotCached(): void
    {
        $cache = $this->cache(self::BUILD);

        try {
            $cache->remember('volume.1', static fn (): never => throw new \RuntimeException('SDE unavailable'));
            self::fail('The failure of the loader must reach the caller.');
        } catch (\RuntimeException $failure) {
            self::assertSame('SDE unavailable', $failure->getMessage());
        }

        self::assertSame(1.0, $cache->remember('volume.1', $this->loader(1.0)));
    }

    public function testResetReadsTheImportedBuildAgain(): void
    {
        $build = self::BUILD;
        $state = $this->createStub(SdeBuildStateRepository::class);
        $state->method('importedBuildNumber')->willReturnCallback(static function () use (&$build): int {
            return $build;
        });
        $cache = new PooledSdeReadCache($this->pool, $state, $this->containerFile, $this->usage());
        $cache->remember('volume.1', $this->loader(1.0));

        $build = self::NEXT_BUILD;
        $cache->reset();
        $value = $cache->remember('volume.1', $this->loader(2.0));

        self::assertInstanceOf(ResetInterface::class, $cache);
        self::assertInstanceOf(SdeReadCache::class, $cache);
        self::assertSame(2.0, $value);
    }

    private function cache(?int $importedBuild): PooledSdeReadCache
    {
        return new PooledSdeReadCache($this->pool, $this->buildState($importedBuild), $this->containerFile, $this->usage());
    }

    private function usage(): SdeCacheUsage
    {
        return new SdeCacheUsage(new InMemoryApcuAccess());
    }

    private function buildState(?int $importedBuild): SdeBuildStateRepository
    {
        $state = $this->createStub(SdeBuildStateRepository::class);
        $state->method('importedBuildNumber')->willReturn($importedBuild);

        return $state;
    }

    private function loader(mixed $value): \Closure
    {
        return function () use ($value): mixed {
            ++$this->loads;

            return $value;
        };
    }

    private function poolSize(): int
    {
        return \count($this->pool->getValues());
    }
}
