<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Stock;

use App\Entity\CachedCharacterOrder;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\User;
use App\Repository\CachedCharacterOrderRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Service\Industry\SellOrders\ProjectSellOrdersReader;
use App\Service\Industry\Stock\IncomingStock;
use App\Service\Industry\Stock\IncomingStockReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IncomingStockReader::class)]
#[CoversClass(IncomingStock::class)]
#[Group('issue-2216')]
final class IncomingStockReaderTest extends TestCase
{
    private const int MANUFACTURING = 1;
    private const int RESEARCH_TIME = 3;
    private const int REACTION = 11;
    private const int HAMMERHEAD_BLUEPRINT = 2_447;
    private const int HAMMERHEAD = 2_446;
    private const int FUEL_BLOCK_FORMULA = 46_166;
    private const int FUEL_BLOCK = 4_051;
    private const int UNKNOWN_BLUEPRINT = 99_999;
    private const int HOBGOBLIN = 2_454;

    private User $user;
    private Character $main;
    private Character $alt;

    /** @var array<string, list<CachedIndustryJob>> */
    private array $jobsByCharacterName = [];

    /** @var array<string, list<CachedCharacterOrder>> */
    private array $ordersByCharacterName = [];

    /** @var list<string> */
    private array $charactersToReconnect = [];

    protected function setUp(): void
    {
        $this->main = (new Character())->setEveCharacterId(1)->setName('Aria Solberg');
        $this->alt = (new Character())->setEveCharacterId(2)->setName('Brann Holt');
        $this->user = new User();
        $this->user->addCharacter($this->main);
        $this->user->addCharacter($this->alt);
    }

    public function testTheOutputOfRunningManufacturingAndReactionJobsIsRunsTimesTheUnitsPerRunSummedOverAllCharacters(): void
    {
        $this->jobsByCharacterName = [
            'Aria Solberg' => [
                $this->job(self::HAMMERHEAD_BLUEPRINT, self::MANUFACTURING, 3, CachedIndustryJob::STATUS_ACTIVE),
                $this->job(self::FUEL_BLOCK_FORMULA, self::REACTION, 2, CachedIndustryJob::STATUS_READY),
            ],
            'Brann Holt' => [$this->job(self::HAMMERHEAD_BLUEPRINT, self::MANUFACTURING, 4, CachedIndustryJob::STATUS_PAUSED)],
        ];

        $incoming = $this->read(runningJobs: true, sellOrders: false);

        self::assertSame(7, $incoming->inProductionOf(self::HAMMERHEAD));
        self::assertSame(200, $incoming->inProductionOf(self::FUEL_BLOCK));
        self::assertSame(0, $incoming->onSaleOf(self::HAMMERHEAD));
        self::assertSame([self::HAMMERHEAD, self::FUEL_BLOCK], $incoming->typeIds());
    }

    public function testAJobWithoutOutputIsNotCounted(): void
    {
        $this->jobsByCharacterName = ['Aria Solberg' => [$this->job(self::HAMMERHEAD_BLUEPRINT, self::RESEARCH_TIME, 5, CachedIndustryJob::STATUS_ACTIVE)]];

        $incoming = $this->read(runningJobs: true, sellOrders: false);

        self::assertSame([], $incoming->typeIds());
        self::assertSame(0, $incoming->jobsWithUnknownOutput);
    }

    public function testAJobWhoseProductIsMissingFromTheSdeIsReportedRatherThanCountedAsZero(): void
    {
        $this->jobsByCharacterName = [
            'Aria Solberg' => [
                $this->job(self::UNKNOWN_BLUEPRINT, self::MANUFACTURING, 5, CachedIndustryJob::STATUS_ACTIVE),
                $this->job(self::HAMMERHEAD_BLUEPRINT, self::MANUFACTURING, 1, CachedIndustryJob::STATUS_ACTIVE),
            ],
        ];

        $incoming = $this->read(runningJobs: true, sellOrders: false);

        self::assertSame(1, $incoming->jobsWithUnknownOutput);
        self::assertSame(1, $incoming->inProductionOf(self::HAMMERHEAD));
    }

    public function testTheRemainingVolumeOfTheOpenSellOrdersIsSummedOverAllCharacters(): void
    {
        $this->ordersByCharacterName = [
            'Aria Solberg' => [$this->order(self::HAMMERHEAD, 30), $this->order(self::HOBGOBLIN, 5)],
            'Brann Holt' => [$this->order(self::HAMMERHEAD, 20)],
        ];
        $this->charactersToReconnect = ['Brann Holt'];

        $incoming = $this->read(runningJobs: false, sellOrders: true);

        self::assertSame(50, $incoming->onSaleOf(self::HAMMERHEAD));
        self::assertSame(5, $incoming->onSaleOf(self::HOBGOBLIN));
        self::assertSame(55, $incoming->unitsOf(self::HAMMERHEAD) + $incoming->unitsOf(self::HOBGOBLIN));
        self::assertSame(['Brann Holt'], $incoming->charactersToReconnect);
        self::assertTrue($incoming->sellOrdersCounted);
        self::assertFalse($incoming->runningJobsCounted);
    }

    public function testAnUncheckedSourceIsNotReadNorReported(): void
    {
        $this->jobsByCharacterName = ['Aria Solberg' => [$this->job(self::HAMMERHEAD_BLUEPRINT, self::MANUFACTURING, 3, CachedIndustryJob::STATUS_ACTIVE)]];
        $this->ordersByCharacterName = ['Aria Solberg' => [$this->order(self::HAMMERHEAD, 30)]];
        $this->charactersToReconnect = ['Brann Holt'];

        $jobsOnly = $this->read(runningJobs: true, sellOrders: false);
        $ordersOnly = $this->read(runningJobs: false, sellOrders: true);
        $neither = $this->read(runningJobs: false, sellOrders: false);

        self::assertSame([3, 0, []], [$jobsOnly->inProductionOf(self::HAMMERHEAD), $jobsOnly->onSaleOf(self::HAMMERHEAD), $jobsOnly->charactersToReconnect]);
        self::assertSame([0, 30, ['Brann Holt']], [$ordersOnly->inProductionOf(self::HAMMERHEAD), $ordersOnly->onSaleOf(self::HAMMERHEAD), $ordersOnly->charactersToReconnect]);
        self::assertEquals(IncomingStock::none(), $neither);
    }

    private function read(bool $runningJobs, bool $sellOrders): IncomingStock
    {
        $jobs = $this->createStub(CachedIndustryJobRepository::class);
        $jobs->method('findActiveJobsByCharacter')->willReturnCallback(
            fn (Character $character): array => $this->jobsByCharacterName[$character->getName()] ?? [],
        );
        $orders = $this->createStub(CachedCharacterOrderRepository::class);
        $orders->method('findByCharacter')->willReturnCallback(
            fn (Character $character): array => $this->ordersByCharacterName[$character->getName()] ?? [],
        );
        $products = $this->createStub(IndustryActivityProductRepository::class);
        $products->method('findProductsForBlueprints')->willReturn([
            self::HAMMERHEAD_BLUEPRINT . '-' . self::MANUFACTURING => $this->product(self::HAMMERHEAD_BLUEPRINT, self::MANUFACTURING, self::HAMMERHEAD, 1),
            self::FUEL_BLOCK_FORMULA . '-' . self::REACTION => $this->product(self::FUEL_BLOCK_FORMULA, self::REACTION, self::FUEL_BLOCK, 100),
        ]);
        $ordersReader = $this->createStub(ProjectSellOrdersReader::class);
        $ordersReader->method('charactersToReconnect')->willReturn($this->charactersToReconnect);

        return (new IncomingStockReader($jobs, $orders, $products, $ordersReader))->of($this->user, $runningJobs, $sellOrders);
    }

    private function job(int $blueprintTypeId, int $activityId, int $runs, string $status): CachedIndustryJob
    {
        return (new CachedIndustryJob())
            ->setBlueprintTypeId($blueprintTypeId)
            ->setActivityId($activityId)
            ->setRuns($runs)
            ->setStatus($status);
    }

    private function order(int $typeId, int $volumeRemain): CachedCharacterOrder
    {
        return (new CachedCharacterOrder())->setTypeId($typeId)->setVolumeRemain($volumeRemain);
    }

    private function product(int $blueprintTypeId, int $activityId, int $productTypeId, int $quantity): IndustryActivityProduct
    {
        return (new IndustryActivityProduct())
            ->setTypeId($blueprintTypeId)
            ->setActivityId($activityId)
            ->setProductTypeId($productTypeId)
            ->setQuantity($quantity);
    }
}
