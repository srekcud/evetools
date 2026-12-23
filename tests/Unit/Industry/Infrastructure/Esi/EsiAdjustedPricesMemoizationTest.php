<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Industry\Infrastructure\Esi\EsiAdjustedPrices;
use App\Service\ESI\EsiClient;
use App\Service\Industry\EsiCostIndexService;
use App\Tests\Unit\Service\ReadCountingCachePool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(EsiAdjustedPrices::class)]
#[Group('issue-1534')]
final class EsiAdjustedPricesMemoizationTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int HOBGOBLIN_II = 2456;
    private const int TYPE_WITHOUT_PRICE = 990_000_001;
    private const string TRITANIUM_KEY = 'esi_adjusted_price_34';
    private const string HOBGOBLIN_II_KEY = 'esi_adjusted_price_2456';
    private const string TYPE_WITHOUT_PRICE_KEY = 'esi_adjusted_price_990000001';

    private ReadCountingCachePool $costIndexCache;
    private EsiCostIndexService $esiCostIndexService;
    private EsiAdjustedPrices $adjustedPrices;

    protected function setUp(): void
    {
        $this->costIndexCache = new ReadCountingCachePool();
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnMap([
            ['/markets/prices/', null, [], [
                ['type_id' => self::TRITANIUM, 'adjusted_price' => 4.27, 'average_price' => 3.95],
                ['type_id' => self::HOBGOBLIN_II, 'adjusted_price' => 412_345.67, 'average_price' => 398_000.0],
            ]],
        ]);
        $this->esiCostIndexService = new EsiCostIndexService($esiClient, $this->costIndexCache, new NullLogger());
        $this->esiCostIndexService->syncAdjustedPrices();
        $this->costIndexCache->resetReadCounts();
        $this->adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexService);
    }

    public function testIsResettableBetweenRequests(): void
    {
        $this->assertInstanceOf(ResetInterface::class, $this->adjustedPrices);
    }

    public function testAdjustedPriceOfATypeIsReadOnceWhateverTheNumberOfRequests(): void
    {
        $first = $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM);
        $second = $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM);

        $this->assertSame(4.27, $first?->amount);
        $this->assertSame(4.27, $second?->amount);
        $this->assertSame(1, $this->costIndexCache->readsOf(self::TRITANIUM_KEY));
    }

    public function testTypeWithoutAdjustedPriceIsRememberedAsNullWithoutReadingAgain(): void
    {
        $first = $this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE);
        $second = $this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, $this->costIndexCache->readsOf(self::TYPE_WITHOUT_PRICE_KEY));
    }

    public function testEachTypeKeepsItsOwnAdjustedPriceAndIsReadOnce(): void
    {
        $this->assertSame(4.27, $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount);
        $this->assertSame(412_345.67, $this->adjustedPrices->adjustedPriceOf(self::HOBGOBLIN_II)?->amount);
        $this->assertSame(4.27, $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount);
        $this->assertSame(412_345.67, $this->adjustedPrices->adjustedPriceOf(self::HOBGOBLIN_II)?->amount);

        $this->assertSame(1, $this->costIndexCache->readsOf(self::TRITANIUM_KEY));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::HOBGOBLIN_II_KEY));
    }

    public function testResetReadsTheAdjustedPriceAgainAndSeesTheNewOne(): void
    {
        $this->assertSame(4.27, $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount);
        $this->assertNull($this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE));
        $refreshedItem = $this->costIndexCache->getItem(self::TRITANIUM_KEY);
        $refreshedItem->set(4.91);
        $this->costIndexCache->save($refreshedItem);
        $newItem = $this->costIndexCache->getItem(self::TYPE_WITHOUT_PRICE_KEY);
        $newItem->set(77.5);
        $this->costIndexCache->save($newItem);
        $this->costIndexCache->resetReadCounts();

        $this->adjustedPrices->reset();

        $this->assertSame(4.91, $this->adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount);
        $this->assertSame(77.5, $this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE)?->amount);
        $this->assertSame(1, $this->costIndexCache->readsOf(self::TRITANIUM_KEY));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::TYPE_WITHOUT_PRICE_KEY));
    }

    public function testNonPositiveAdjustedPriceStaysUnknownAndIsReadOnce(): void
    {
        $zeroItem = $this->costIndexCache->getItem(self::TYPE_WITHOUT_PRICE_KEY);
        $zeroItem->set(0.0);
        $this->costIndexCache->save($zeroItem);
        $this->costIndexCache->resetReadCounts();

        $this->assertNull($this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE));
        $this->assertNull($this->adjustedPrices->adjustedPriceOf(self::TYPE_WITHOUT_PRICE));
        $this->assertSame(1, $this->costIndexCache->readsOf(self::TYPE_WITHOUT_PRICE_KEY));
    }
}
