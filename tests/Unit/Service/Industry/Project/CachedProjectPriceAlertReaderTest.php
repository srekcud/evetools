<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectSale;
use App\Entity\User;
use App\Service\Industry\Project\CachedProjectPriceAlertReader;
use App\Service\Industry\Project\ProjectPriceAlert;
use App\Service\Industry\Project\ProjectPriceAlertReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CachedProjectPriceAlertReader::class)]
#[Group('issue-1571')]
final class CachedProjectPriceAlertReaderTest extends TestCase
{
    private const int HAMMERHEAD_TYPE_ID = 2185;
    private const int CACHE_LIFETIME_SECONDS = 300;

    private ProjectPriceAlertReader&MockObject $reader;
    private MockClock $clock;
    private ArrayAdapter $cache;

    protected function setUp(): void
    {
        $this->reader = $this->createMock(ProjectPriceAlertReader::class);
        $this->clock = new MockClock('2026-12-24 08:00:00');
        $this->cache = new ArrayAdapter(clock: $this->clock);
    }

    public function testAnAlertOfAnUnchangedProjectIsComputedOnceAndReadFromTheCacheAfterwards(): void
    {
        $project = $this->projectWithSoldUnits(10, 4);
        $alert = new ProjectPriceAlert(self::HAMMERHEAD_TYPE_ID, 'Hammerhead II', 6, 690_000.0, 760_000.0);
        $this->reader->expects(self::once())->method('of')->with($project)->willReturn($alert);

        $cached = $this->cachedReader();
        $first = $cached->of($project);
        $second = $cached->of($project);

        self::assertEquals([$alert, $alert], [$first, $second]);
    }

    public function testTheAbsenceOfAlertIsCachedToo(): void
    {
        $project = $this->projectWithSoldUnits(10, 4);
        $this->reader->expects(self::once())->method('of')->willReturn(null);

        $cached = $this->cachedReader();

        self::assertSame([null, null], [$cached->of($project), $cached->of($project)]);
    }

    public function testASaleRecordedOnTheProjectInvalidatesTheCachedAlert(): void
    {
        $project = $this->projectWithSoldUnits(10, 4);
        $this->reader->expects(self::exactly(2))->method('of')->willReturn(null);

        $cached = $this->cachedReader();
        $cached->of($project);
        $project->addSale($this->sale(1));
        $cached->of($project);
    }

    public function testTwoProjectsInTheSameStateDoNotShareTheirAlert(): void
    {
        $this->reader->expects(self::exactly(2))->method('of')->willReturn(null);

        $cached = $this->cachedReader();
        $cached->of($this->projectWithSoldUnits(10, 4));
        $cached->of($this->projectWithSoldUnits(10, 4));
    }

    public function testTheAlertIsComputedAgainOnceTheCacheLifetimeIsOver(): void
    {
        $project = $this->projectWithSoldUnits(10, 4);
        $this->reader->expects(self::exactly(2))->method('of')->willReturn(null);

        $cached = $this->cachedReader();
        $cached->of($project);
        $this->clock->sleep(self::CACHE_LIFETIME_SECONDS + 1);
        $cached->of($project);
    }

    public function testTheAlertIsStillCachedJustBeforeTheCacheLifetimeIsOver(): void
    {
        $project = $this->projectWithSoldUnits(10, 4);
        $this->reader->expects(self::once())->method('of')->willReturn(null);

        $cached = $this->cachedReader();
        $cached->of($project);
        $this->clock->sleep(self::CACHE_LIFETIME_SECONDS - 1);
        $cached->of($project);
    }

    private function cachedReader(): CachedProjectPriceAlertReader
    {
        return new CachedProjectPriceAlertReader($this->reader, $this->cache, $this->clock);
    }

    private function sale(int $quantity): IndustryProjectSale
    {
        return (new IndustryProjectSale())
            ->setTypeId(self::HAMMERHEAD_TYPE_ID)
            ->setTypeName('Hammerhead II')
            ->setQuantity($quantity)
            ->setUnitPrice(800_000.0)
            ->setTotalPrice($quantity * 800_000.0)
            ->setSoldAt(new \DateTimeImmutable('2026-11-01 10:00:00'));
    }

    private function projectWithSoldUnits(int $units, int $sold): IndustryProject
    {
        $project = (new IndustryProject())->setOwner(new User());
        $project->addBomItem(
            (new IndustryProjectBomLine())
                ->setTypeId(self::HAMMERHEAD_TYPE_ID)
                ->setTypeName('Hammerhead II')
                ->setRequiredQuantity($units)
                ->setIsJob(true)
                ->setJobGroup('final')
                ->setRuns($units),
        );
        $project->addSale($this->sale($sold));

        return $project;
    }
}
