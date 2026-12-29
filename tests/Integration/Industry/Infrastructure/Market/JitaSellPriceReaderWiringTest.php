<?php

declare(strict_types=1);

namespace App\Tests\Integration\Industry\Infrastructure\Market;

use App\Industry\Application\InventionCostPerRun;
use App\Industry\Application\JitaSellPrices;
use App\Industry\Application\JobInstallCostEstimates;
use App\Industry\Infrastructure\Market\JitaSellPriceReader;
use App\Tests\Integration\IntegrationTestCase;

final class JitaSellPriceReaderWiringTest extends IntegrationTestCase
{
    public function testJitaSellPriceReaderIsTheJitaSellPricesOfTheApplication(): void
    {
        $this->assertInstanceOf(JitaSellPriceReader::class, self::getContainer()->get(JitaSellPrices::class));
    }

    public function testInventionCostPerRunAndJobInstallCostEstimatesAreWiredByAutowiring(): void
    {
        $this->assertInstanceOf(InventionCostPerRun::class, self::getContainer()->get(InventionCostPerRun::class));
        $this->assertInstanceOf(JobInstallCostEstimates::class, self::getContainer()->get(JobInstallCostEstimates::class));
    }
}
