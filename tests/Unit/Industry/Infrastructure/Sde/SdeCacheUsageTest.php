<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Admin\SdeCacheUsageResource;
use App\Entity\Character;
use App\Entity\User;
use App\Industry\Infrastructure\Sde\PooledSdeReadCache;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Repository\SdeBuildStateRepository;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use App\State\Provider\Admin\SdeCacheUsageProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(SdeCacheUsage::class)]
#[Group('issue-1867')]
final class SdeCacheUsageTest extends TestCase
{
    private const int ADMIN_EVE_CHARACTER_ID = 90_000_001;
    private const int BUILD = 3_100_000;

    private ArrayAdapter $pool;
    private InMemoryApcuAccess $apcu;
    private string $containerFile;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
        $this->apcu = new InMemoryApcuAccess();
        $this->containerFile = tempnam(sys_get_temp_dir(), 'container');
    }

    protected function tearDown(): void
    {
        @unlink($this->containerFile);
    }

    public function testThreeFirstReadsAreMissesAndTheSameReadsAgainAreHits(): void
    {
        $usage = new SdeCacheUsage($this->apcu);
        $cache = $this->cache($usage, self::BUILD);

        $values = [];
        foreach ([1, 2] as $pass) {
            foreach (['volume.34' => 0.01, 'volume.35' => 0.02, 'volume.36' => 0.03] as $key => $volume) {
                $values[] = $cache->remember($key, static fn (): float => $volume * $pass);
            }
        }
        self::assertTrue($this->apcu->hasNoCounter());
        $usage->flush();

        $resource = $this->readUsage($this->apcu);
        self::assertSame([0.01, 0.02, 0.03, 0.01, 0.02, 0.03], $values);
        self::assertTrue($resource->apcuEnabled);
        self::assertSame(3, $resource->hits);
        self::assertSame(3, $resource->misses);
        self::assertSame(InMemoryApcuAccess::USED_MEMORY_BYTES, $resource->usedMemoryBytes);
        self::assertSame(InMemoryApcuAccess::TOTAL_MEMORY_BYTES, $resource->totalMemoryBytes);
        self::assertSame('2027-01-15T08:00:00+00:00', $resource->since);
    }

    public function testHitsOfTwoSuccessiveRequestsAddUp(): void
    {
        $this->cache(new SdeCacheUsage($this->apcu), self::BUILD)->remember('volume.34', static fn (): float => 0.01);

        foreach ([1, 2] as $request) {
            $usage = new SdeCacheUsage($this->apcu);
            $cache = $this->cache($usage, self::BUILD);
            $cache->remember('volume.34', static fn (): float => 0.01);
            $cache->remember('volume.34', static fn (): float => 0.01);
            $usage->flush();
        }

        self::assertSame(4, $this->readUsage($this->apcu)->hits);
    }

    public function testFlushingAgainWithoutNewReadCountsNothingTwice(): void
    {
        $usage = new SdeCacheUsage($this->apcu);
        $cache = $this->cache($usage, self::BUILD);
        $cache->remember('volume.34', static fn (): float => 0.01);
        $cache->remember('volume.34', static fn (): float => 0.01);
        $cache->remember('volume.34', static fn (): float => 0.01);

        $usage->flush();
        $usage->flush();

        $resource = $this->readUsage($this->apcu);
        self::assertSame(2, $resource->hits);
        self::assertSame(1, $resource->misses);
    }

    public function testReadsWithoutImportedBuildAreNotCounted(): void
    {
        $usage = new SdeCacheUsage($this->apcu);
        $cache = $this->cache($usage, null);
        foreach (range(1, 5) as $read) {
            $cache->remember('volume.34', static fn (): float => 0.01);
        }
        $usage->flush();

        $resource = $this->readUsage($this->apcu);
        self::assertSame(0, $resource->hits);
        self::assertSame(0, $resource->misses);
    }

    public function testEveryFigureIsUnknownWhenApcuIsDisabled(): void
    {
        $resource = $this->readUsage(new InMemoryApcuAccess(enabled: false));

        self::assertFalse($resource->apcuEnabled);
        self::assertNull($resource->usedMemoryBytes);
        self::assertNull($resource->totalMemoryBytes);
        self::assertNull($resource->hits);
        self::assertNull($resource->misses);
        self::assertNull($resource->since);
    }

    private function cache(SdeCacheUsage $usage, ?int $importedBuild): PooledSdeReadCache
    {
        $state = $this->createStub(SdeBuildStateRepository::class);
        $state->method('importedBuildNumber')->willReturn($importedBuild);

        return new PooledSdeReadCache($this->pool, $state, $this->containerFile, $usage);
    }

    private function readUsage(InMemoryApcuAccess $apcu): SdeCacheUsageResource
    {
        $user = $this->createStub(User::class);
        $user->method('getMainCharacter')->willReturn((new Character())->setEveCharacterId(self::ADMIN_EVE_CHARACTER_ID)->setName('Pilot'));
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($user);
        $provider = new SdeCacheUsageProvider(
            new AuthenticatedUser($security),
            new AdminChecker((string) self::ADMIN_EVE_CHARACTER_ID),
            $apcu,
            new SdeCacheUsage($apcu));

        return $provider->provide(new Get());
    }
}
