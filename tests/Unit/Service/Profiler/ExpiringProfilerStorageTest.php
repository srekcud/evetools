<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Profiler;

use App\Service\Profiler\ExpiringProfilerStorage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Profiler\Profile;

#[CoversClass(ExpiringProfilerStorage::class)]
#[Group('issue-2059')]
final class ExpiringProfilerStorageTest extends TestCase
{
    private const int ONE_DAY = 86_400;
    private const int ONE_HOUR = 3_600;
    private const string NOW = '2026-12-30 12:00:00';

    private string $folder;
    private MockClock $clock;
    private ExpiringProfilerStorage $storage;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir().'/profiler-storage-'.bin2hex(random_bytes(4));
        $this->clock = new MockClock(self::NOW);
        $this->storage = new ExpiringProfilerStorage('file:'.$this->folder, $this->clock);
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
        $this->store('aaaa01', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));

        $this->purge();

        self::assertNull($this->storage->read('aaaa01'));
    }

    public function testAProfileWithinTheRetentionIsKept(): void
    {
        $this->store('bbbb02', $this->ageInSeconds(self::ONE_HOUR));

        $this->purge();

        self::assertInstanceOf(Profile::class, $this->storage->read('bbbb02'));
    }

    public function testAProfileExactlyAsOldAsTheRetentionIsKeptAndOneSecondOlderIsDeleted(): void
    {
        $this->store('cccc04', $this->ageInSeconds(self::ONE_DAY + 1));
        $this->store('cccc03', $this->ageInSeconds(self::ONE_DAY));

        $this->purge();

        self::assertNull($this->storage->read('cccc04'));
        self::assertInstanceOf(Profile::class, $this->storage->read('cccc03'));
    }

    public function testAnExpiredProfileFollowedByARecentOneIsDeletedAndTheRecentOneKept(): void
    {
        $this->store('dddd05', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->store('dddd06', $this->ageInSeconds(self::ONE_HOUR));

        $this->purge();

        self::assertNull($this->storage->read('dddd05'));
        self::assertInstanceOf(Profile::class, $this->storage->read('dddd06'));
    }

    public function testThePurgeStopsAtTheFirstRecentProfile(): void
    {
        $this->store('eeee07', $this->ageInSeconds(self::ONE_HOUR));
        $this->store('eeee08', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));

        $this->purge();

        self::assertInstanceOf(Profile::class, $this->storage->read('eeee08'));
    }

    public function testTheOffsetCoversEveryDeletedLineAndNothingMore(): void
    {
        $this->store('ffff09', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->store('ffff10', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->store('ffff11', $this->ageInSeconds(self::ONE_HOUR));
        $lines = $this->indexLines();

        $this->purge();

        self::assertSame(\strlen($lines[0]) + \strlen($lines[1]), $this->storedOffset());
    }

    public function testAProfileExpiringAfterAFirstPurgeIsDeletedByTheNextOne(): void
    {
        $this->store('aaab12', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->purge();
        $this->store('aaab13', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));

        $this->purge();

        self::assertNull($this->storage->read('aaab12'));
        self::assertNull($this->storage->read('aaab13'));
        self::assertSame(filesize($this->folder.'/index.csv'), $this->storedOffset());
    }

    public function testTheLinesBeforeTheStoredOffsetAreNotLookedAtAgain(): void
    {
        $this->store('aaac14', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->store('aaac15', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->writeOffset(\strlen($this->indexLines()[0]));

        $this->purge();

        self::assertInstanceOf(Profile::class, $this->storage->read('aaac14'));
        self::assertNull($this->storage->read('aaac15'));
    }

    public function testAnOffsetEqualToTheIndexSizeMeansEverythingWasAlreadyPurged(): void
    {
        $this->store('aaad16', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->writeOffset((int) filesize($this->folder.'/index.csv'));

        $this->purge();

        self::assertInstanceOf(Profile::class, $this->storage->read('aaad16'));
    }

    public function testAnOffsetBeyondTheIndexIsIgnored(): void
    {
        $this->store('aaae17', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $this->writeOffset(999_999);

        $this->purge();

        self::assertNull($this->storage->read('aaae17'));
        self::assertSame(filesize($this->folder.'/index.csv'), $this->storedOffset());
    }

    public function testAnIndexLineWithTheMinimumNumberOfColumnsIsPurged(): void
    {
        $this->store('aaaf18', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $time = $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR);
        file_put_contents($this->folder.'/index.csv', "aaaf18,127.0.0.1,GET,http://localhost/api/me,{$time},,200\n");

        $this->purge();

        self::assertNull($this->storage->read('aaaf18'));
    }

    public function testAnIndexLineWithTooFewColumnsIsSkippedAndCounted(): void
    {
        $this->store('aaag19', $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR));
        $line = $this->indexLines()[0];
        file_put_contents($this->folder.'/index.csv', "broken,line\n".$line);

        $this->purge();

        self::assertNull($this->storage->read('aaag19'));
        self::assertSame(filesize($this->folder.'/index.csv'), $this->storedOffset());
    }

    public function testAnIndexLineWithAnInvalidTokenIsSkippedWithoutDeletingAnything(): void
    {
        $time = $this->ageInSeconds(self::ONE_DAY + self::ONE_HOUR);
        file_put_contents($this->folder.'/index.csv', "../evil,127.0.0.1,GET,http://localhost/api/me,{$time},,200\n");

        $this->purge();

        self::assertSame(filesize($this->folder.'/index.csv'), $this->storedOffset());
    }

    public function testPurgingAnEmptyStorageDoesNothing(): void
    {
        $this->purge();

        self::assertSame([], $this->storage->find(null, null, 10, null));
        self::assertFileDoesNotExist($this->folder.'/index.csv.offset');
    }

    private function purge(): void
    {
        $this->storage->purgeOlderThan(self::ONE_DAY);
    }

    private function ageInSeconds(int $seconds): int
    {
        return $this->clock->now()->getTimestamp() - $seconds;
    }

    /**
     * @return list<string>
     */
    private function indexLines(): array
    {
        return array_values(file($this->folder.'/index.csv'));
    }

    private function storedOffset(): int
    {
        return (int) file_get_contents($this->folder.'/index.csv.offset');
    }

    private function writeOffset(int $offset): void
    {
        file_put_contents($this->folder.'/index.csv.offset', $offset);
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
