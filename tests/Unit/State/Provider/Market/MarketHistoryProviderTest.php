<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Market;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Market\MarketHistoryEntryResource;
use App\ApiResource\Market\MarketHistoryResource;
use App\Entity\MarketPriceHistory;
use App\Entity\StructureMarketSnapshot;
use App\Entity\User;
use App\Repository\StructureMarketSnapshotRepository;
use App\Service\MarketHistorySeries;
use App\Service\MarketHistoryService;
use App\State\Provider\Market\MarketHistoryProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

#[CoversClass(MarketHistoryProvider::class)]
#[AllowMockObjectsWithoutExpectations]
class MarketHistoryProviderTest extends TestCase
{
    private MarketHistoryService&MockObject $marketHistoryService;
    private StructureMarketSnapshotRepository&MockObject $snapshotRepository;
    private Security&MockObject $security;
    private RequestStack $requestStack;
    private MarketHistoryProvider $provider;

    protected function setUp(): void
    {
        $this->marketHistoryService = $this->createMock(MarketHistoryService::class);
        $this->snapshotRepository = $this->createMock(StructureMarketSnapshotRepository::class);
        $this->security = $this->createMock(Security::class);
        $this->requestStack = new RequestStack();

        $this->provider = new MarketHistoryProvider(
            $this->marketHistoryService,
            $this->snapshotRepository,
            $this->requestStack,
            $this->security,
            1234567890,
            'Test Structure',
        );
    }

    // ===========================================
    // Response structure
    // ===========================================

    public function testReturnsMarketHistoryResourceWithEntriesProperty(): void
    {
        $request = new Request(['days' => '30']);
        $this->requestStack->push($request);

        $history = $this->createHistoryEntry(34, '2026-02-15', 5.5, 6.0, 5.0, 1000, 50000);
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([$history], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertInstanceOf(MarketHistoryResource::class, $result);
        $this->assertSame(34, $result->typeId);
        $this->assertIsArray($result->entries);
        $this->assertCount(1, $result->entries);
    }

    public function testEntryResourceHasCorrectProperties(): void
    {
        $request = new Request(['days' => '30']);
        $this->requestStack->push($request);

        $history = $this->createHistoryEntry(34, '2026-02-15', 5.5, 6.0, 5.0, 1000, 50000);
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([$history], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);
        $entry = $result->entries[0];

        $this->assertInstanceOf(MarketHistoryEntryResource::class, $entry);
        $this->assertSame('2026-02-15', $entry->date);
        $this->assertSame(5.5, $entry->average);
        $this->assertSame(6.0, $entry->highest);
        $this->assertSame(5.0, $entry->lowest);
        $this->assertSame(1000, $entry->orderCount);
        $this->assertSame(50000, $entry->volume);
    }

    // ===========================================
    // Multiple entries
    // ===========================================

    public function testReturnsMultipleEntries(): void
    {
        $request = new Request(['days' => '7']);
        $this->requestStack->push($request);

        $entries = [
            $this->createHistoryEntry(34, '2026-02-14', 5.3, 5.8, 5.0, 900, 40000),
            $this->createHistoryEntry(34, '2026-02-15', 5.5, 6.0, 5.0, 1000, 50000),
        ];
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries($entries, false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertCount(2, $result->entries);
        $this->assertSame('2026-02-14', $result->entries[0]->date);
        $this->assertSame('2026-02-15', $result->entries[1]->date);
    }

    // ===========================================
    // Empty history
    // ===========================================

    public function testReturnsEmptyEntriesWhenNoHistory(): void
    {
        $request = new Request(['days' => '30']);
        $this->requestStack->push($request);

        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame([], $result->entries);
        $this->assertSame(34, $result->typeId);
    }

    // ===========================================
    // Days parameter clamping
    // ===========================================

    public function testDaysDefaultsTo30(): void
    {
        $request = new Request();
        $this->requestStack->push($request);

        $this->marketHistoryService->method('getHistory')
            ->with(34, 30)
            ->willReturn(new MarketHistorySeries([], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertInstanceOf(MarketHistoryResource::class, $result);
    }

    public function testDaysIsClampedToMinimum1(): void
    {
        $request = new Request(['days' => '0']);
        $this->requestStack->push($request);

        $this->marketHistoryService->method('getHistory')
            ->with(34, 1)
            ->willReturn(new MarketHistorySeries([], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertInstanceOf(MarketHistoryResource::class, $result);
    }

    public function testDaysIsClampedToMaximum365(): void
    {
        $request = new Request(['days' => '999']);
        $this->requestStack->push($request);

        $this->marketHistoryService->method('getHistory')
            ->with(34, 365)
            ->willReturn(new MarketHistorySeries([], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertInstanceOf(MarketHistoryResource::class, $result);
    }

    // ===========================================
    // Refresh failure and freshness (#1965)
    // ===========================================

    #[Group('issue-1965')]
    public function testJitaHistoryExposesAFailedRefreshAndTheDateOfItsLatestPoint(): void
    {
        $this->requestStack->push(new Request(['days' => '30']));
        $older = $this->createHistoryEntry(34, '2026-02-10', 5.0, 5.5, 4.5, 900, 40000);
        $latest = $this->createHistoryEntry(34, '2026-02-12', 5.5, 6.0, 5.0, 1000, 50000);
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([$older, $latest], true));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertTrue($result->refreshFailed);
        $this->assertSame('2026-02-12', $result->latestDate);
        $this->assertCount(2, $result->entries);
    }

    #[Group('issue-1965')]
    public function testJitaHistoryFailedRefreshOnAnEmptySeriesHasNoLatestDate(): void
    {
        $this->requestStack->push(new Request(['days' => '30']));
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([], true));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertTrue($result->refreshFailed);
        $this->assertNull($result->latestDate);
        $this->assertSame([], $result->entries);
    }

    #[Group('issue-1965')]
    public function testJitaHistoryWithoutFailureIsNotFlaggedAndStillCarriesItsLatestDate(): void
    {
        $this->requestStack->push(new Request(['days' => '30']));
        $latest = $this->createHistoryEntry(34, '2026-02-12', 5.5, 6.0, 5.0, 1000, 50000);
        $this->marketHistoryService->method('getHistory')->willReturn(new MarketHistorySeries([$latest], false));

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertFalse($result->refreshFailed);
        $this->assertSame('2026-02-12', $result->latestDate);
    }

    #[Group('issue-1965')]
    public function testStructureHistoryIsNeverFlaggedAsAFailedRefresh(): void
    {
        $this->security->method('getUser')->willReturn(new User());
        $this->requestStack->push(new Request(['source' => 'structure']));
        $this->marketHistoryService->expects($this->never())->method('getHistory');
        $this->snapshotRepository->method('findHistory')->willReturn([]);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertFalse($result->refreshFailed);
        $this->assertNull($result->latestDate);
    }

    // ===========================================
    // Structure source
    // ===========================================

    #[Group('issue-880')]
    public function testStructureHistoryReadsTheFirstMarketStructureOfTheListWhenNoPreferredStructureIsSet(): void
    {
        $user = (new User())->setMarketStructures([
            ['id' => 1049588174021, 'name' => 'C-J6MT'],
            ['id' => 1035466617946, 'name' => '4-HWWF'],
        ]);
        $this->security->method('getUser')->willReturn($user);
        $this->requestStack->push(new Request(['source' => 'structure', 'days' => '45']));
        $this->snapshotRepository->expects($this->once())->method('findHistory')->with(1049588174021, 34, 45)->willReturn([]);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame(1049588174021, $result->structureId);
        $this->assertSame('C-J6MT', $result->structureName);
    }

    #[Group('issue-880')]
    public function testStructureHistoryReadsTheDefaultStructureWhenTheUserHasNoMarketStructure(): void
    {
        $this->security->method('getUser')->willReturn(new User());
        $this->requestStack->push(new Request(['source' => 'structure']));
        $this->snapshotRepository->expects($this->once())->method('findHistory')->with(1234567890, 34, 30)->willReturn([]);

        $result = $this->provider->provide(new Get(), ['typeId' => 34]);

        $this->assertSame(1234567890, $result->structureId);
        $this->assertSame('Test Structure', $result->structureName);
    }

    #[Group('issue-994')]
    public function testStructureHistoryExposesOnlyTheOrderBookSnapshotFields(): void
    {
        $this->security->method('getUser')->willReturn(new User());
        $this->requestStack->push(new Request(['source' => 'structure']));
        $snapshot = $this->createSnapshot('2026-11-15', 1200.5, 1100.0, 11861, 632, 7, 3);
        $this->snapshotRepository->method('findHistory')->willReturn([$snapshot]);

        $entry = $this->provider->provide(new Get(), ['typeId' => 34])->entries[0];

        $this->assertSame('2026-11-15', $entry->date);
        $this->assertSame(1200.5, $entry->sellMin);
        $this->assertSame(1100.0, $entry->buyMax);
        $this->assertSame(11861, $entry->sellVolume);
        $this->assertSame(632, $entry->buyVolume);
        $this->assertSame(7, $entry->sellOrderCount);
        $this->assertSame(3, $entry->buyOrderCount);
        $this->assertNull($entry->average);
        $this->assertNull($entry->highest);
        $this->assertNull($entry->lowest);
        $this->assertNull($entry->volume);
        $this->assertNull($entry->orderCount);
    }

    #[Group('issue-994')]
    public function testStructureHistoryKeepsTheSellPriceUnknownWhenTheDayHasNoSellOrder(): void
    {
        $this->security->method('getUser')->willReturn(new User());
        $this->requestStack->push(new Request(['source' => 'structure']));
        $snapshot = $this->createSnapshot('2026-11-15', null, 900.0, 0, 40, 0, 2);
        $this->snapshotRepository->method('findHistory')->willReturn([$snapshot]);

        $entry = $this->provider->provide(new Get(), ['typeId' => 34])->entries[0];

        $this->assertNull($entry->sellMin);
        $this->assertNull($entry->average);
        $this->assertNull($entry->highest);
        $this->assertNull($entry->lowest);
        $this->assertSame(900.0, $entry->buyMax);
    }

    // ===========================================
    // Helpers
    // ===========================================

    private function createSnapshot(
        string $date,
        ?float $sellMin,
        ?float $buyMax,
        int $sellVolume,
        int $buyVolume,
        int $sellOrderCount,
        int $buyOrderCount,
    ): StructureMarketSnapshot {
        return (new StructureMarketSnapshot())
            ->setDate(new \DateTimeImmutable($date))
            ->setSellMin($sellMin)
            ->setBuyMax($buyMax)
            ->setSellVolume($sellVolume)
            ->setBuyVolume($buyVolume)
            ->setSellOrderCount($sellOrderCount)
            ->setBuyOrderCount($buyOrderCount);
    }

    private function createHistoryEntry(
        int $typeId,
        string $date,
        float $average,
        float $highest,
        float $lowest,
        int $orderCount,
        int $volume,
    ): MarketPriceHistory {
        $entry = new MarketPriceHistory();
        $entry->setTypeId($typeId);
        $entry->setDate(new \DateTime($date));
        $entry->setAverage($average);
        $entry->setHighest($highest);
        $entry->setLowest($lowest);
        $entry->setOrderCount($orderCount);
        $entry->setVolume($volume);

        return $entry;
    }
}
