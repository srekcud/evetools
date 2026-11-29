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
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanetaryProductionCalculator::class)]
#[Group('issue-1489')]
final class PlanetaryProductionCalculatorExtractorProgramTest extends TestCase
{
    private const int RAW_TYPE_ID = 2073;
    private const int OUTPUT_TYPE_ID = 9840;
    private const int SCHEMATIC_ID = 130;
    private const int INPUTS_PER_CYCLE = 40;
    private const int OUTPUTS_PER_CYCLE = 5;
    private const int CYCLE_SECONDS = 3600;
    private const int CYCLES_PER_DAY = 24;
    private const int PERIOD_DAYS = 90;
    private const int PROGRAM_DAYS_LEFT = 30;
    private const float TOLERANCE = 1.0;

    private PlanetaryProductionCalculator $calculator;

    protected function setUp(): void
    {
        $schematicTypeRepository = $this->createStub(PlanetSchematicTypeRepository::class);
        $schematicTypeRepository->method('getSchematicMap')->willReturn([
            self::SCHEMATIC_ID => [
                'inputs' => [self::RAW_TYPE_ID => self::INPUTS_PER_CYCLE],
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
        $jitaMarketService->method('getPrices')->willReturn([]);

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

    public function testAnExtractorExpiringInThirtyDaysCountsThirtyDaysOfProductionOverNinety(): void
    {
        $colony = $this->colonyWithExtractor(100, self::PROGRAM_DAYS_LEFT);

        $dailyAverage = $this->calculator->sellableDailyQuantities([$colony], self::PERIOD_DAYS)[self::RAW_TYPE_ID] ?? 0.0;

        $this->assertEqualsWithDelta(100 * self::CYCLES_PER_DAY * self::PROGRAM_DAYS_LEFT, $dailyAverage * self::PERIOD_DAYS, self::TOLERANCE);
    }

    public function testAnExtractorExpiringAfterThePeriodCountsTheWholePeriod(): void
    {
        $colony = $this->colonyWithExtractor(100, self::PERIOD_DAYS + 10);

        $dailyAverage = $this->calculator->sellableDailyQuantities([$colony], self::PERIOD_DAYS)[self::RAW_TYPE_ID] ?? 0.0;

        $this->assertEqualsWithDelta(100 * self::CYCLES_PER_DAY * self::PERIOD_DAYS, $dailyAverage * self::PERIOD_DAYS, self::TOLERANCE);
    }

    public function testWithoutAPeriodTheExtractorCountsAtItsProgramAverageWhateverItsExpiry(): void
    {
        $colony = $this->colonyWithExtractor(100, 1);

        $this->assertEqualsWithDelta(100.0 * self::CYCLES_PER_DAY, $this->calculator->sellableDailyQuantities([$colony])[self::RAW_TYPE_ID] ?? 0.0, 0.001);
    }

    public function testAnAlreadyExpiredExtractorStaysOutOfTheEstimate(): void
    {
        $colony = $this->colonyWithExtractor(100, -1);

        $this->assertSame([], $this->calculator->sellableDailyQuantities([$colony], self::PERIOD_DAYS));
    }

    public function testAFactoryFedByAnExtractorExpiringInThirtyDaysStopsWithItOverTheNinetyDays(): void
    {
        $colony = $this->colonyWithExtractor(self::INPUTS_PER_CYCLE, self::PROGRAM_DAYS_LEFT);
        $colony->addPin($this->factoryPin());

        $dailyAverage = $this->calculator->sellableDailyQuantities([$colony], self::PERIOD_DAYS)[self::OUTPUT_TYPE_ID] ?? 0.0;

        $this->assertEqualsWithDelta(self::OUTPUTS_PER_CYCLE * self::CYCLES_PER_DAY * self::PROGRAM_DAYS_LEFT, $dailyAverage * self::PERIOD_DAYS, self::TOLERANCE);
    }

    public function testTheSellableQuantityIsTheProductionNetOfWhatTheFactoriesConsume(): void
    {
        $colony = $this->colonyWithExtractor(self::INPUTS_PER_CYCLE * 2, self::PERIOD_DAYS + 10);
        $colony->addPin($this->factoryPin());

        $quantities = $this->calculator->sellableDailyQuantities([$colony]);

        $this->assertEqualsWithDelta(self::INPUTS_PER_CYCLE * self::CYCLES_PER_DAY, $quantities[self::RAW_TYPE_ID] ?? 0.0, 0.001);
        $this->assertEqualsWithDelta(self::OUTPUTS_PER_CYCLE * self::CYCLES_PER_DAY, $quantities[self::OUTPUT_TYPE_ID] ?? 0.0, 0.001);
    }

    private function colonyWithExtractor(int $quantityPerCycle, int $daysLeft): PlanetaryColony
    {
        $extractor = new PlanetaryPin();
        $extractor->setPinId(2);
        $extractor->setTypeId(2848);
        $extractor->setExtractorProductTypeId(self::RAW_TYPE_ID);
        $extractor->setExtractorCycleTime(self::CYCLE_SECONDS);
        $extractor->setExtractorQtyPerCycle($quantityPerCycle);
        $extractor->setExpiryTime(new \DateTimeImmutable(sprintf('%+d days', $daysLeft)));

        $colony = new PlanetaryColony();
        $colony->addPin($extractor);

        return $colony;
    }

    private function factoryPin(): PlanetaryPin
    {
        $factory = new PlanetaryPin();
        $factory->setPinId(1);
        $factory->setTypeId(2480);
        $factory->setSchematicId(self::SCHEMATIC_ID);
        $factory->setLastCycleStart(new \DateTimeImmutable('-10 minutes'));

        return $factory;
    }
}
