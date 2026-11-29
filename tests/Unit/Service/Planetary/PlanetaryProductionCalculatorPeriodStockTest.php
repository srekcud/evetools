<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Planetary;

use App\Entity\PlanetaryColony;
use App\Entity\PlanetaryPin;
use App\Entity\Sde\InvMarketGroup;
use App\Entity\Sde\InvType;
use App\Entity\Sde\PlanetSchematic;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\PlanetSchematicRepository;
use App\Repository\Sde\PlanetSchematicTypeRepository;
use App\Service\JitaMarketService;
use App\Service\Planetary\ExtractorYieldCalculator;
use App\Service\Planetary\PlanetaryProductionCalculator;
use App\Service\TypeNameResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryProductionCalculator::class)]
final class PlanetaryProductionCalculatorPeriodStockTest extends TestCase
{
    private const INPUT_TYPE_ID = 2073;
    private const OUTPUT_TYPE_ID = 9840;
    private const SCHEMATIC_ID = 130;
    private const INPUTS_PER_CYCLE = 40;
    private const OUTPUTS_PER_CYCLE = 5;
    private const CYCLE_SECONDS = 3600;
    private const OUTPUT_PRICE = 1_000_000.0;
    private const PERIOD_DAYS = 90;
    private const STOCK_FOR_THE_WHOLE_PERIOD = 86_400;
    private const STOCK_FOR_HALF_THE_PERIOD = 43_200;
    private const FULL_RATE_DAILY_ISK = 120_000_000.0;

    private PlanetaryProductionCalculator $calculator;

    protected function setUp(): void
    {
        $schematicTypeRepository = $this->createStub(PlanetSchematicTypeRepository::class);
        $schematicTypeRepository->method('getSchematicMap')->willReturn([
            self::SCHEMATIC_ID => [
                'inputs' => [self::INPUT_TYPE_ID => self::INPUTS_PER_CYCLE],
                'output' => ['typeId' => self::OUTPUT_TYPE_ID, 'quantity' => self::OUTPUTS_PER_CYCLE],
            ],
        ]);

        $schematic = new PlanetSchematic();
        $schematic->setSchematicId(self::SCHEMATIC_ID);
        $schematic->setSchematicName('Coolant');
        $schematic->setCycleTime(self::CYCLE_SECONDS);
        $schematicRepository = $this->createStub(PlanetSchematicRepository::class);
        $schematicRepository->method('findBySchematicId')->willReturn($schematic);

        $marketGroup = new InvMarketGroup();
        $marketGroup->setMarketGroupId(1333);
        $type = new InvType();
        $type->setTypeId(self::OUTPUT_TYPE_ID);
        $type->setTypeName('Coolant');
        $type->setMarketGroup($marketGroup);
        $invTypeRepository = $this->createStub(InvTypeRepository::class);
        $invTypeRepository->method('find')->willReturn($type);

        $jitaMarketService = $this->createStub(JitaMarketService::class);
        $jitaMarketService->method('getPrices')->willReturn([self::OUTPUT_TYPE_ID => self::OUTPUT_PRICE]);

        $extractorYield = $this->createStub(ExtractorYieldCalculator::class);
        $extractorYield->method('programDailyAverage')->willReturnCallback(
            static fn (int $quantityPerCycle, int $cycleTime): float => $quantityPerCycle * (86400 / $cycleTime),
        );

        $this->calculator = new PlanetaryProductionCalculator(
            $schematicRepository,
            $schematicTypeRepository,
            $invTypeRepository,
            $this->createStub(TypeNameResolver::class),
            $jitaMarketService,
            $extractorYield,
        );
    }

    public function testAFactoryHoldingOneUnitOfInputProducesOneEighthOfAnOutputOverThePeriod(): void
    {
        $colony = $this->factoryColonyWithStock(1);

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(1388.89, $production['totalDailyIsk']);
        $this->assertSame(125_000.0, $this->calculator->calculatePeriodIsk([$colony], self::PERIOD_DAYS));
    }

    public function testAFactoryWithStockForHalfThePeriodProducesHalfOfItsFullRateOverThePeriod(): void
    {
        $colony = $this->factoryColonyWithStock(self::STOCK_FOR_HALF_THE_PERIOD);

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(self::FULL_RATE_DAILY_ISK / 2, $production['totalDailyIsk']);
        $this->assertSame(self::FULL_RATE_DAILY_ISK / 2 * self::PERIOD_DAYS, $this->calculator->calculatePeriodIsk([$colony], self::PERIOD_DAYS));
    }

    public function testAFactoryWithStockForTheWholePeriodRunsAtFullRate(): void
    {
        $colony = $this->factoryColonyWithStock(self::STOCK_FOR_THE_WHOLE_PERIOD);

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(self::FULL_RATE_DAILY_ISK, $production['totalDailyIsk']);
    }

    public function testMoreStockThanThePeriodNeedsDoesNotRaiseTheOutputAboveTheFullRate(): void
    {
        $colony = $this->factoryColonyWithStock(self::STOCK_FOR_THE_WHOLE_PERIOD * 3);

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(self::FULL_RATE_DAILY_ISK, $production['totalDailyIsk']);
    }

    public function testAFactoryFedByALocalExtractionStaysAtFullRateWhateverItsStock(): void
    {
        $colony = $this->factoryColonyWithStock(1);
        $colony->addPin($this->extractorPin(self::INPUTS_PER_CYCLE));

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(self::FULL_RATE_DAILY_ISK, $production['totalDailyIsk']);
        $this->assertSame(self::FULL_RATE_DAILY_ISK * self::PERIOD_DAYS, $this->calculator->calculatePeriodIsk([$colony], self::PERIOD_DAYS));
    }

    public function testAFactoryPartlyFedByALocalExtractionKeepsRunningOnTheExtractionOnceItsStockIsGone(): void
    {
        $colony = $this->factoryColonyWithStock(0);
        $colony->addPin($this->extractorPin(self::INPUTS_PER_CYCLE / 2));

        $production = $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS);

        $this->assertSame(self::FULL_RATE_DAILY_ISK / 2, $production['totalDailyIsk']);
    }

    public function testAFactoryWithoutStockNorExtractionProducesNothing(): void
    {
        $colony = $this->factoryColonyWithStock(0);

        $this->assertSame(0.0, $this->calculator->calculateProduction([$colony], self::PERIOD_DAYS)['totalDailyIsk']);
        $this->assertSame(0.0, $this->calculator->calculatePeriodIsk([$colony], self::PERIOD_DAYS));
    }

    public function testWithoutAPeriodAFactoryHoldingOneUnitOfInputStillCountsAtFullRate(): void
    {
        $colony = $this->factoryColonyWithStock(1);

        $production = $this->calculator->calculateProduction([$colony]);

        $this->assertSame(self::FULL_RATE_DAILY_ISK, $production['totalDailyIsk']);
        $this->assertSame(self::FULL_RATE_DAILY_ISK, $this->calculator->calculateTotalDailyIsk([$colony]));
    }

    public function testThePeriodDoesNotChangeTheAutonomyOfTheColony(): void
    {
        $colony = $this->factoryColonyWithStock(self::STOCK_FOR_HALF_THE_PERIOD);

        $this->assertSame(45.0, $this->calculator->calculateAutonomyDays($colony));
    }

    private function factoryColonyWithStock(int $inputStock): PlanetaryColony
    {
        $factory = new PlanetaryPin();
        $factory->setPinId(1);
        $factory->setTypeId(2480);
        $factory->setSchematicId(self::SCHEMATIC_ID);
        $factory->setLastCycleStart(new \DateTimeImmutable('-10 minutes'));
        $factory->setContents($inputStock > 0 ? [['type_id' => self::INPUT_TYPE_ID, 'amount' => $inputStock]] : null);

        $colony = new PlanetaryColony();
        $colony->addPin($factory);

        return $colony;
    }

    private function extractorPin(int $quantityPerCycle): PlanetaryPin
    {
        $extractor = new PlanetaryPin();
        $extractor->setPinId(2);
        $extractor->setTypeId(2848);
        $extractor->setExtractorProductTypeId(self::INPUT_TYPE_ID);
        $extractor->setExtractorCycleTime(self::CYCLE_SECONDS);
        $extractor->setExtractorQtyPerCycle($quantityPerCycle);
        $extractor->setExpiryTime(new \DateTimeImmutable('+1 year'));

        return $extractor;
    }
}
