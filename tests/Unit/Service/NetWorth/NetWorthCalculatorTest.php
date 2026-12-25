<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\NetWorth;

use App\Entity\Character;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\CachedCharacterBuyOrderRepository;
use App\Repository\CachedCharacterOrderRepository;
use App\Service\JitaMarketService;
use App\Service\NetWorth\NetWorthBreakdown;
use App\Service\NetWorth\NetWorthCalculator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('issue-1702')]
final class NetWorthCalculatorTest extends TestCase
{
    private const int ILYRA_EVE_CHARACTER_ID = 2_117_020_001;
    private const int DORAN_EVE_CHARACTER_ID = 2_117_020_002;
    private const int TRITANIUM_TYPE_ID = 34;
    private const int PYERITE_TYPE_ID = 35;
    private const int MEXALLON_TYPE_ID = 36;
    private const float TRITANIUM_JITA_SELL_PRICE = 10.0;
    private const float PYERITE_JITA_SELL_PRICE = 4.0;

    public function testInventoryIsTheAggregatedQuantityOfEachTypeAtItsJitaSellPrice(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [self::ILYRA_EVE_CHARACTER_ID, self::DORAN_EVE_CHARACTER_ID],
            syncedEveIds: [self::ILYRA_EVE_CHARACTER_ID, self::DORAN_EVE_CHARACTER_ID],
            quantitiesByTypeId: [self::TRITANIUM_TYPE_ID => 5, self::PYERITE_TYPE_ID => 1],
            jitaSellPrices: [self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_SELL_PRICE, self::PYERITE_TYPE_ID => self::PYERITE_JITA_SELL_PRICE],
        );

        self::assertSame(54.0, $breakdown->inventoryValue);
        self::assertSame(0, $breakdown->inventoryUnpricedTypeCount);
    }

    public function testATypeWithoutJitaSellPriceIsCountedAsUnpricedAndNeverValuedAtZero(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [self::ILYRA_EVE_CHARACTER_ID],
            syncedEveIds: [self::ILYRA_EVE_CHARACTER_ID],
            quantitiesByTypeId: [self::TRITANIUM_TYPE_ID => 3, self::MEXALLON_TYPE_ID => 7],
            jitaSellPrices: [self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_SELL_PRICE, self::MEXALLON_TYPE_ID => null],
        );

        self::assertSame(30.0, $breakdown->inventoryValue);
        self::assertSame(1, $breakdown->inventoryUnpricedTypeCount);
    }

    public function testACharacterWithoutAnyAssetIsCountedAsNeverSynced(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [self::ILYRA_EVE_CHARACTER_ID, self::DORAN_EVE_CHARACTER_ID],
            syncedEveIds: [self::ILYRA_EVE_CHARACTER_ID],
            quantitiesByTypeId: [self::TRITANIUM_TYPE_ID => 3],
            jitaSellPrices: [self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_SELL_PRICE],
        );

        self::assertSame(2, $breakdown->characterCount);
        self::assertSame(1, $breakdown->inventoryCharactersSynced);
        self::assertSame(1, $breakdown->inventoryCharactersNeverSynced);
    }

    public function testNoCharacterIsNeverSyncedWhenEveryCharacterHasAssets(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [self::ILYRA_EVE_CHARACTER_ID, self::DORAN_EVE_CHARACTER_ID],
            syncedEveIds: [self::ILYRA_EVE_CHARACTER_ID, self::DORAN_EVE_CHARACTER_ID],
            quantitiesByTypeId: [self::TRITANIUM_TYPE_ID => 3],
            jitaSellPrices: [self::TRITANIUM_TYPE_ID => self::TRITANIUM_JITA_SELL_PRICE],
        );

        self::assertSame(2, $breakdown->inventoryCharactersSynced);
        self::assertSame(0, $breakdown->inventoryCharactersNeverSynced);
    }

    public function testSellAndBuyOrderValuesAreTheSumsReadFromTheOrderRepositories(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [self::ILYRA_EVE_CHARACTER_ID],
            syncedEveIds: [self::ILYRA_EVE_CHARACTER_ID],
            quantitiesByTypeId: [],
            jitaSellPrices: [],
            sellOrdersValue: 1202.0,
            buyOrdersValue: 100.0,
        );

        self::assertSame(1202.0, $breakdown->sellOrdersValue);
        self::assertSame(100.0, $breakdown->buyOrdersValue);
    }

    public function testAUserWithoutCharacterHasEveryFigureAtZero(): void
    {
        $breakdown = $this->calculate(
            characterEveIds: [],
            syncedEveIds: [],
            quantitiesByTypeId: [],
            jitaSellPrices: [],
        );

        self::assertSame(0, $breakdown->characterCount);
        self::assertSame(0, $breakdown->inventoryCharactersSynced);
        self::assertSame(0, $breakdown->inventoryCharactersNeverSynced);
        self::assertSame(0.0, $breakdown->inventoryValue);
        self::assertSame(0, $breakdown->inventoryUnpricedTypeCount);
        self::assertSame(0.0, $breakdown->sellOrdersValue);
        self::assertSame(0.0, $breakdown->buyOrdersValue);
    }

    /**
     * @param list<int> $characterEveIds
     * @param list<int> $syncedEveIds
     * @param array<int, int> $quantitiesByTypeId
     * @param array<int, float|null> $jitaSellPrices
     */
    private function calculate(
        array $characterEveIds,
        array $syncedEveIds,
        array $quantitiesByTypeId,
        array $jitaSellPrices,
        float $sellOrdersValue = 0.0,
        float $buyOrdersValue = 0.0,
    ): NetWorthBreakdown {
        $user = new User();
        foreach ($characterEveIds as $eveCharacterId) {
            $user->addCharacter((new Character())->setEveCharacterId($eveCharacterId)->setName('Pilot ' . $eveCharacterId));
        }

        $assets = $this->createStub(CachedAssetRepository::class);
        $assets->method('getAggregatedQuantitiesByUser')->willReturn($quantitiesByTypeId);
        $assets->method('hasCharacterAssets')->willReturnCallback(
            static fn (Character $character): bool => in_array($character->getEveCharacterId(), $syncedEveIds, true),
        );

        $sellOrders = $this->createStub(CachedCharacterOrderRepository::class);
        $sellOrders->method('sumRemainingValueByUser')->willReturn($sellOrdersValue);
        $buyOrders = $this->createStub(CachedCharacterBuyOrderRepository::class);
        $buyOrders->method('sumRemainingValueByUser')->willReturn($buyOrdersValue);

        $jitaMarket = $this->createStub(JitaMarketService::class);
        $jitaMarket->method('getPrices')->willReturnCallback(
            static fn (array $typeIds): array => array_combine($typeIds, array_map(static fn (int $typeId): ?float => $jitaSellPrices[$typeId] ?? null, $typeIds)),
        );

        return (new NetWorthCalculator($assets, $sellOrders, $buyOrders, $jitaMarket))->calculate($user);
    }
}
