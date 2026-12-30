<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Profiler;

use App\Service\Profiler\ExpiringProfilerStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Profiler\Profile;

#[CoversClass(ExpiringProfilerStorage::class)]
#[Group('issue-2059')]
final class ExpiringProfilerStorageTest extends TestCase
{
    private const int ONE_DAY = 86_400;
    private const int ONE_HOUR = 3_600;

    private string $folder;
    private ExpiringProfilerStorage $storage;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/profiler-storage-'.bin2hex(random_bytes(4));
        $this->storage = new ExpiringProfilerStorage('file:'.$this->folder);
    }

    protected function tearDown(): void
    {
        $this->storage->purge();
        @unlink($this->folder.'/index.csv');
        @unlink($this->folder.'/index.csv.offset');
        @rmdir($this->folder);
    }

    public function testAProfileOlderThanTheRetentionIsDeleted(): void
    {
        $this->store('aaaa01', time() - self::ONE_DAY - self::ONE_HOUR);

        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertNull($this->storage->read('aaaa01'));
    }

    public function testAProfileWithinTheRetentionIsKept(): void
    {
        $this->store('bbbb02', time() - self::ONE_HOUR);

        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertInstanceOf(Profile::class, $this->storage->read('bbbb02'));
    }

    public function testAProfileThatExpiresAfterAFirstPurgeIsDeletedByTheNextOne(): void
    {
        $this->store('cccc03', time() - self::ONE_DAY - self::ONE_HOUR);
        $this->storage->purgeOlderThan(self::ONE_DAY);
        $this->store('dddd04', time() - self::ONE_DAY - self::ONE_HOUR);

        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertNull($this->storage->read('cccc03'));
        self::assertNull($this->storage->read('dddd04'));
    }

    public function testAProfileFollowingAnExpiredOneIsKeptWhenItIsRecent(): void
    {
        $this->store('eeee05', time() - self::ONE_DAY - self::ONE_HOUR);
        $this->store('ffff06', time() - self::ONE_HOUR);

        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertNull($this->storage->read('eeee05'));
        self::assertInstanceOf(Profile::class, $this->storage->read('ffff06'));
    }

    public function testAStaleOffsetBeyondTheIndexIsIgnored(): void
    {
        $this->store('aaab07', time() - self::ONE_DAY - self::ONE_HOUR);
        file_put_contents($this->folder.'/index.csv.offset', '999999');

        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertNull($this->storage->read('aaab07'));
    }

    public function testPurgingAnEmptyStorageDoesNothing(): void
    {
        $this->storage->purgeOlderThan(self::ONE_DAY);

        self::assertSame([], $this->storage->find(null, null, 10, null));
    }

    private function store(string $token, int $time): void
    {
        $profile = new Profile($token);
        $profile->setTime($time);
        $profile->setUrl('http://localhost/api/me');
        $profile->setMethod('GET');
        $profile->setStatusCode(200);
        $profile->setIp('127.0.0.1');

        $this->storage->write($profile);
    }
}
