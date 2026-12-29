<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Esi;

use App\Industry\Infrastructure\Esi\EsiAdjustedPrices;
use App\Industry\Infrastructure\Esi\EsiAdjustedPricesSynchronizer;
use App\Service\ESI\EsiClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(EsiAdjustedPrices::class)]
final class EsiAdjustedPricesTest extends TestCase
{
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int HOBGOBLIN_II = 2456;

    private ArrayAdapter $esiCostIndexCache;
    private EsiAdjustedPricesSynchronizer $synchronizer;

    protected function setUp(): void
    {
        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnMap([
            ['/markets/prices/', null, [], [
                ['type_id' => self::TRITANIUM, 'adjusted_price' => 4.27, 'average_price' => 3.95],
                ['type_id' => self::HOBGOBLIN_II, 'adjusted_price' => 412_345.67, 'average_price' => 398_000.0],
                ['type_id' => self::PYERITE, 'average_price' => 12.5],
            ]],
        ]);

        $this->esiCostIndexCache = new ArrayAdapter();
        $this->synchronizer = new EsiAdjustedPricesSynchronizer($esiClient, $this->esiCostIndexCache, new NullLogger());
    }

    public function testAdjustedPriceIsTheOnePublishedByTheEsi(): void
    {
        $this->synchronizer->sync();
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $this->assertSame(4.27, $adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount);
        $this->assertSame(412_345.67, $adjustedPrices->adjustedPriceOf(self::HOBGOBLIN_II)?->amount);
    }

    public function testTypeAbsentFromTheEsiPricesHasNoAdjustedPrice(): void
    {
        $this->synchronizer->sync();
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $this->assertNull($adjustedPrices->adjustedPriceOf(990_000_001));
    }

    public function testNoAdjustedPriceBeforeTheFirstSync(): void
    {
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $this->assertNull($adjustedPrices->adjustedPriceOf(self::TRITANIUM));
    }

    public function testEsiEntryWithoutAdjustedPriceGivesNoAdjustedPriceRatherThanZero(): void
    {
        $this->synchronizer->sync();
        $this->assertFalse($this->esiCostIndexCache->getItem('esi_adjusted_price_' . self::PYERITE)->isHit());

        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $this->assertNull($adjustedPrices->adjustedPriceOf(self::PYERITE));
    }

    public function testBulkReadOfPositiveAdjustedPricesIsTheSameAsReadingEachOne(): void
    {
        $this->synchronizer->sync();
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $bulk = $adjustedPrices->adjustedPricesOf([self::TRITANIUM, self::HOBGOBLIN_II]);

        $this->assertSame([self::TRITANIUM, self::HOBGOBLIN_II], array_keys($bulk));
        $this->assertSame(4.27, $bulk[self::TRITANIUM]->amount);
        $this->assertSame(412_345.67, $bulk[self::HOBGOBLIN_II]->amount);
        $this->assertSame($adjustedPrices->adjustedPriceOf(self::TRITANIUM)?->amount, $bulk[self::TRITANIUM]->amount);
        $this->assertSame($adjustedPrices->adjustedPriceOf(self::HOBGOBLIN_II)?->amount, $bulk[self::HOBGOBLIN_II]->amount);
    }

    public function testBulkReadOmitsTheTypesWithoutAdjustedPrice(): void
    {
        $this->synchronizer->sync();
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $bulk = $adjustedPrices->adjustedPricesOf([self::TRITANIUM, self::PYERITE, 990_000_001]);

        $this->assertSame([self::TRITANIUM], array_keys($bulk));
        $this->assertSame(4.27, $bulk[self::TRITANIUM]->amount);
    }

    public function testBulkReadOfNoTypeIsEmpty(): void
    {
        $this->synchronizer->sync();

        $this->assertSame([], (new EsiAdjustedPrices($this->esiCostIndexCache))->adjustedPricesOf([]));
    }

    public function testBulkReadBeforeTheFirstSyncIsEmpty(): void
    {
        $this->assertSame([], (new EsiAdjustedPrices($this->esiCostIndexCache))->adjustedPricesOf([self::TRITANIUM, self::HOBGOBLIN_II]));
    }

    public function testWholeIskAdjustedPriceIsReadAsAFloatInBothReads(): void
    {
        $wholeIskItem = $this->esiCostIndexCache->getItem('esi_adjusted_price_' . self::HOBGOBLIN_II);
        $wholeIskItem->set(9512);
        $this->esiCostIndexCache->save($wholeIskItem);
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $this->assertSame(9512.0, $adjustedPrices->adjustedPriceOf(self::HOBGOBLIN_II)?->amount);
        $this->assertSame(9512.0, (new EsiAdjustedPrices($this->esiCostIndexCache))->adjustedPricesOf([self::HOBGOBLIN_II])[self::HOBGOBLIN_II]->amount);
    }

    public function testNonPositiveAdjustedPriceIsMissingInBulkRead(): void
    {
        $this->synchronizer->sync();
        $zeroItem = $this->esiCostIndexCache->getItem('esi_adjusted_price_' . self::PYERITE);
        $zeroItem->set(0.0);
        $this->esiCostIndexCache->save($zeroItem);
        $negativeItem = $this->esiCostIndexCache->getItem('esi_adjusted_price_990000001');
        $negativeItem->set(-3.5);
        $this->esiCostIndexCache->save($negativeItem);
        $adjustedPrices = new EsiAdjustedPrices($this->esiCostIndexCache);

        $bulk = $adjustedPrices->adjustedPricesOf([self::TRITANIUM, self::PYERITE, 990_000_001]);

        $this->assertSame([self::TRITANIUM], array_keys($bulk));
        $this->assertSame(4.27, $bulk[self::TRITANIUM]->amount);
        $this->assertNull($adjustedPrices->adjustedPriceOf(self::PYERITE));
        $this->assertNull($adjustedPrices->adjustedPriceOf(990_000_001));
    }
}
