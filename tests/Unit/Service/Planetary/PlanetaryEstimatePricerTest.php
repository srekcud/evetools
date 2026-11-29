<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Planetary;

use App\Entity\PlanetaryPlanTemplate;
use App\Entity\User;
use App\Repository\PlanetaryPlanTemplateRepository;
use App\Service\Industry\SalesFees\SalesFees;
use App\Service\Industry\SalesFees\SellerSalesFeesResolver;
use App\Service\JitaMarketService;
use App\Service\Planetary\PlanetaryEstimatePricer;
use App\Service\StructureMarketService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryEstimatePricer::class)]
#[Group('issue-1489')]
final class PlanetaryEstimatePricerTest extends TestCase
{
    private const int P2 = 9832;
    private const int P3 = 9848;
    private const int DEFAULT_HUB = 1049588174021;
    private const int OWN_HUB = 1035466617946;
    private const float BROKER_FEE_RATE = 0.03;
    private const float SALES_TAX_RATE = 0.045;

    public function testWithoutAFollowedPlanTheHubSellPriceIsUsed(): void
    {
        $pricing = $this->pricer(hubSell: [self::P2 => 700.0, self::P3 => 90_000.0])->forUser(new User(), [self::P2, self::P3]);

        $this->assertSame('hub', $pricing->saleSource);
        $this->assertNull($pricing->followedTemplateName);
        $this->assertSame([self::P2 => 700.0, self::P3 => 90_000.0], $pricing->unitPrices);
    }

    public function testTheHubIsTheStructureTheUserPrefers(): void
    {
        $user = (new User())->setPreferredMarketStructureId(self::OWN_HUB)->setPreferredMarketStructureName('Own Hub');

        $pricing = $this->pricer(hubSell: [self::P2 => 650.0], expectedHub: self::OWN_HUB)->forUser($user, [self::P2]);

        $this->assertSame([self::P2 => 650.0], $pricing->unitPrices);
    }

    public function testTheFollowedPlanSaleSourceChoosesTheJitaSellPrice(): void
    {
        $pricing = $this->pricer(
            jitaSell: [self::P2 => 800.0],
            hubSell: [self::P2 => 700.0],
            followedSale: 'jita-sell',
        )->forUser(new User(), [self::P2]);

        $this->assertSame('jita-sell', $pricing->saleSource);
        $this->assertSame('Followed plan', $pricing->followedTemplateName);
        $this->assertSame([self::P2 => 800.0], $pricing->unitPrices);
    }

    public function testTheFollowedPlanSaleSourceChoosesTheJitaBuyPrice(): void
    {
        $pricing = $this->pricer(
            jitaBuy: [self::P2 => 600.0],
            hubSell: [self::P2 => 700.0],
            followedSale: 'jita-buy',
        )->forUser(new User(), [self::P2]);

        $this->assertSame([self::P2 => 600.0], $pricing->unitPrices);
    }

    public function testTheFeeRateIsTheBrokerFeeAndTheSalesTaxOfTheSeller(): void
    {
        $pricing = $this->pricer(hubSell: [self::P2 => 700.0], fees: new SalesFees(self::BROKER_FEE_RATE, self::SALES_TAX_RATE))->forUser(new User(), [self::P2]);

        $this->assertEqualsWithDelta(self::BROKER_FEE_RATE + self::SALES_TAX_RATE, $pricing->feeRate, 0.000001);
    }

    public function testTheFeeRateIsUnknownWhenTheSellerSkillsAndStandingsAreNotKnown(): void
    {
        $pricing = $this->pricer(hubSell: [self::P2 => 700.0], fees: null)->forUser(new User(), [self::P2]);

        $this->assertNull($pricing->feeRate);
    }

    public function testAnUnknownPriceStaysUnknown(): void
    {
        $pricing = $this->pricer(hubSell: [self::P2 => 700.0])->forUser(new User(), [self::P2, self::P3]);

        $this->assertSame([self::P2 => 700.0, self::P3 => null], $pricing->unitPrices);
    }

    /**
     * @param array<int, float> $hubSell
     * @param array<int, float> $jitaSell
     * @param array<int, float> $jitaBuy
     */
    private function pricer(array $hubSell = [], array $jitaSell = [], array $jitaBuy = [], ?string $followedSale = null, ?SalesFees $fees = new SalesFees(0.0, 0.0), int $expectedHub = self::DEFAULT_HUB): PlanetaryEstimatePricer
    {
        $market = $this->createStub(StructureMarketService::class);
        $market->method('getLowestSellPrices')->willReturnCallback(
            static fn (int $structureId, array $typeIds): array => $structureId === $expectedHub
                ? array_combine($typeIds, array_map(static fn (int $typeId): ?float => $hubSell[$typeId] ?? null, $typeIds))
                : [],
        );

        $jita = $this->createStub(JitaMarketService::class);
        $jita->method('getPrices')->willReturnCallback(static fn (array $typeIds): array => array_combine($typeIds, array_map(static fn (int $typeId): ?float => $jitaSell[$typeId] ?? null, $typeIds)));
        $jita->method('getBuyPrices')->willReturnCallback(static fn (array $typeIds): array => array_combine($typeIds, array_map(static fn (int $typeId): ?float => $jitaBuy[$typeId] ?? null, $typeIds)));

        $templates = $this->createStub(PlanetaryPlanTemplateRepository::class);
        $templates->method('findFollowedByUser')->willReturn(
            $followedSale === null ? [] : [(new PlanetaryPlanTemplate())->setName('Followed plan')->setFollowed(true)->setSettings(['purchaseSource' => 'paid', 'saleSource' => $followedSale, 'taxPercent' => 4, 'daysBetweenRounds' => 4])],
        );

        $feesResolver = $this->createStub(SellerSalesFeesResolver::class);
        $feesResolver->method('forUser')->willReturn($fees);

        return new PlanetaryEstimatePricer($templates, $market, $jita, $feesResolver, self::DEFAULT_HUB);
    }
}
