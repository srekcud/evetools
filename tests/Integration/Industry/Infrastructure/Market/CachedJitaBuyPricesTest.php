<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure\Market;

use App\Industry\Application\JitaBuyPrices;
use App\Industry\Infrastructure\Market\CachedJitaBuyPrices;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1804')]
final class CachedJitaBuyPricesTest extends IntegrationTestCase
{
    use SeedsJitaOrderBooksAndCostIndices;

    private const int TRITANIUM_FIXTURE = 991_804_201;
    private const int PYERITE_FIXTURE = 991_804_202;
    private const int TYPE_WITHOUT_BUY_ORDER = 991_804_203;
    private const float TRITANIUM_BEST_BUY_PRICE = 4.25;
    private const float PYERITE_BEST_BUY_PRICE = 9.5;

    public function testKnownTypeGetsTheBestBuyPriceOfTheCachedOrderBookAndATypeWithoutBuyOrderGetsNullWithoutAnyEsiRequest(): void
    {
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedJitaBuyOrderBooks([
            self::TRITANIUM_FIXTURE => [['price' => self::TRITANIUM_BEST_BUY_PRICE, 'volume' => 5_000_000], ['price' => 4.0, 'volume' => 8_000_000]],
            self::PYERITE_FIXTURE => [['price' => self::PYERITE_BEST_BUY_PRICE, 'volume' => 2_000_000]],
        ]);

        $prices = self::getContainer()->get(JitaBuyPrices::class);

        self::assertInstanceOf(CachedJitaBuyPrices::class, $prices);
        self::assertSame(self::TRITANIUM_BEST_BUY_PRICE, $prices->unitBuyPriceOf(self::TRITANIUM_FIXTURE)?->amount);
        self::assertSame(self::PYERITE_BEST_BUY_PRICE, $prices->unitBuyPriceOf(self::PYERITE_FIXTURE)?->amount);
        self::assertNull($prices->unitBuyPriceOf(self::TYPE_WITHOUT_BUY_ORDER));
        self::assertSame([], $this->esiRequests);
    }
}
