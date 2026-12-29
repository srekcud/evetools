<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure;

use App\Industry\Application\AdjustedPrices;
use App\Industry\Application\AdjustedPricesSynchronizer;
use App\Industry\Application\CostIndicesSynchronizer;
use App\Industry\Application\FacilityNames;
use App\Industry\Application\MarketPrices;
use App\Industry\Application\SystemCostIndices;
use App\Industry\Infrastructure\Doctrine\DoctrineFacilityNames;
use App\Industry\Infrastructure\Esi\EsiAdjustedPrices;
use App\Industry\Infrastructure\Esi\EsiAdjustedPricesSynchronizer;
use App\Industry\Infrastructure\Esi\EsiCostIndicesSynchronizer;
use App\Industry\Infrastructure\Esi\EsiSystemCostIndices;
use App\Industry\Infrastructure\Market\JitaMarketPrices;
use App\Tests\Integration\IntegrationTestCase;

/**
 * The market and ESI ports of the Application (ADR-0009) are served by their Infrastructure adapters.
 */
final class MarketAndEsiAdaptersWiringTest extends IntegrationTestCase
{
    public function testJitaMarketPricesAreTheMarketPricesOfTheApplication(): void
    {
        $this->assertInstanceOf(JitaMarketPrices::class, self::getContainer()->get(MarketPrices::class));
    }

    public function testEsiAdjustedPricesAreTheAdjustedPricesOfTheApplication(): void
    {
        $this->assertInstanceOf(EsiAdjustedPrices::class, self::getContainer()->get(AdjustedPrices::class));
    }

    public function testEsiSystemCostIndicesAreTheSystemCostIndicesOfTheApplication(): void
    {
        $this->assertInstanceOf(EsiSystemCostIndices::class, self::getContainer()->get(SystemCostIndices::class));
    }

    public function testEsiAdjustedPricesSynchronizerIsTheAdjustedPricesSynchronizerOfTheApplication(): void
    {
        $this->assertInstanceOf(EsiAdjustedPricesSynchronizer::class, self::getContainer()->get(AdjustedPricesSynchronizer::class));
    }

    public function testEsiCostIndicesSynchronizerIsTheCostIndicesSynchronizerOfTheApplication(): void
    {
        $this->assertInstanceOf(EsiCostIndicesSynchronizer::class, self::getContainer()->get(CostIndicesSynchronizer::class));
    }

    public function testDoctrineFacilityNamesAreTheFacilityNamesOfTheApplication(): void
    {
        $this->assertInstanceOf(DoctrineFacilityNames::class, self::getContainer()->get(FacilityNames::class));
    }
}
