<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry;

use App\Industry\Application\Decryptors;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Application\InventionSkillLevels;
use App\Industry\Application\MarketPrices;
use App\Industry\Application\ProductionCostCalculator;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Decryptor;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Repository\CachedStructureRepository;
use App\Service\Industry\IndustryBlacklistService;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\ProfitMarginService;
use App\Service\Industry\PublicContractPriceService;
use App\Service\JitaMarketService;
use App\Service\StructureMarketService;
use App\Service\TypeNameResolver;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryInventionCatalog;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProfitMarginService::class)]
final class ProfitMarginServiceInventionReadTest extends TestCase
{
    private const int SHIP = 11;
    private const int INVENTION_BLUEPRINT = 21;
    private const int DATACORE = 31;
    private const int TRITANIUM = 34;
    private const int DECRYPTOR = 100;

    private const int SYSTEM_ID = 30000142;
    private const int RUNS = 3;
    private const float DECRYPTOR_UNIT_PRICE = 5000.0;

    private const array PRICES = [self::TRITANIUM => 6.0, self::DATACORE => 1000.0, self::DECRYPTOR => self::DECRYPTOR_UNIT_PRICE];

    private CountingInventionCatalog $inventions;

    protected function setUp(): void
    {
        $this->inventions = new CountingInventionCatalog(new InMemoryInventionCatalog([
            self::SHIP => new InventionRecipe(self::INVENTION_BLUEPRINT, null, 0.4, new Runs(1), [new RecipeMaterial(self::DATACORE, new Quantity(2))]),
        ]));
    }

    public function testInventionReadReturnsTheOptionsWithoutBestMarginAndWithTheDecryptorCost(): void
    {
        $invention = $this->analyzeInvention(self::PRICES);

        $this->assertSame([null, self::DECRYPTOR], array_column($invention['options'], 'decryptorTypeId'));
        $this->assertSame(self::DECRYPTOR_UNIT_PRICE, $invention['options'][1]['decryptorCost']);
        $this->assertNotNull($invention['options'][1]['inventionCost']);
        foreach ($invention['options'] as $option) {
            $this->assertArrayNotHasKey('bestMargin', $option);
        }
    }

    #[Group('issue-1710')]
    public function testWantedRunsBelowTheRunsOfTheDecryptorBlueprintCopyExpectOneWholeCopyOfAttempts(): void
    {
        $invention = $this->analyzeInvention(self::PRICES);

        $this->assertEqualsWithDelta(36 / 7, $invention['options'][0]['expectedAttempts'], 1e-9);
        $this->assertSame(3, $invention['options'][0]['manufacturingJobs']);
        $this->assertEqualsWithDelta(120 / 77, $invention['options'][1]['expectedAttempts'], 1e-9);
        $this->assertSame(1, $invention['options'][1]['manufacturingJobs']);
    }

    public function testDecryptorWithoutPriceInTheCachedBookIsAnUnknownCostNeverZero(): void
    {
        $invention = $this->analyzeInvention([self::TRITANIUM => 6.0, self::DATACORE => 1000.0]);

        $this->assertNotNull($invention['options'][0]['inventionCost']);
        $this->assertNull($invention['options'][1]['decryptorCost']);
        $this->assertNull($invention['options'][1]['inventionCost']);
    }

    public function testInventionReadReadsTheInventionRecipeOncePerProductWhateverTheNumberOfOptions(): void
    {
        $this->analyzeInvention(self::PRICES);

        $this->assertSame(1, $this->inventions->inventionOfCalls);
    }

    /**
     * @param array<int, float> $cachedPrices
     *
     * @return array<string, mixed>
     */
    private function analyzeInvention(array $cachedPrices): array
    {
        $decryptorsOfTheRead = [new Decryptor(self::DECRYPTOR, new Multiplier(1.1), 2, 1, 4)];

        $decryptors = $this->createMock(Decryptors::class);
        $decryptors->expects($this->never())->method('all');

        $jitaMarketService = $this->createMock(JitaMarketService::class);
        $jitaMarketService->expects($this->never())->method('getWeightedSellPricesWithFallback');
        $jitaMarketService->expects($this->never())->method('getAverageDailyVolumes');

        $structureMarketService = $this->createMock(StructureMarketService::class);
        $structureMarketService->expects($this->never())->method('getLowestSellPrice');
        $structureMarketService->expects($this->never())->method('getHighestBuyPrice');

        $publicContractPriceService = $this->createMock(PublicContractPriceService::class);
        $publicContractPriceService->expects($this->never())->method('getLowestUnitPrice');

        $typeNameResolver = $this->createStub(TypeNameResolver::class);
        $typeNameResolver->method('findName')->willReturn('Name');
        $typeNameResolver->method('findNames')->willReturn([]);

        $inventorSkills = $this->createStub(InventorSkills::class);
        $inventorSkills->method('levelsFor')->willReturn(new InventionSkillLevels(5, 5, 5));

        $service = new ProfitMarginService(
            new ProductionCostCalculator(
                new InMemoryBlueprintCatalog(new Recipe(
                    productTypeId: self::SHIP,
                    activity: ActivityKind::Manufacturing,
                    outputPerRun: new OutputPerRun(1),
                    materials: [new RecipeMaterial(self::TRITANIUM, new Quantity(100))],
                    maxProductionLimit: new Runs(300),
                    baseTimeSeconds: 600,
                )),
                $this->inventions,
                new class implements MarketPrices {
                    public function unitPricesFor(array $quantitiesByTypeId): array
                    {
                        throw new \LogicException('The invention read must not price on the on-demand market port.');
                    }
                },
                new InMemoryAdjustedPrices([self::TRITANIUM => 5.0]),
                new InMemorySystemCostIndices([self::SYSTEM_ID => [ActivityKind::Manufacturing->name => 0.05, ActivityKind::Invention->name => 0.05]]),
                new InMemoryRigCategories(),
                null,
                new InMemoryMarketPrices($cachedPrices),
            ),
            new InMemoryUserProductionStructures(),
            $decryptors,
            $jitaMarketService,
            $structureMarketService,
            $publicContractPriceService,
            $typeNameResolver,
            $this->createStub(CachedStructureRepository::class),
            $this->createStub(IndustryBlacklistService::class),
            $inventorSkills,
        );

        return $service->analyzeInvention(self::SHIP, self::RUNS, 0, 0, self::SYSTEM_ID, self::SYSTEM_ID, null, null, null, $decryptorsOfTheRead);
    }
}

final class CountingInventionCatalog implements InventionCatalog
{
    public int $inventionOfCalls = 0;

    public function __construct(private readonly InventionCatalog $catalog)
    {
    }

    public function inventionOf(int $t2ProductTypeId, ?int $sourceBlueprintTypeId = null): ?InventionRecipe
    {
        ++$this->inventionOfCalls;

        return $this->catalog->inventionOf($t2ProductTypeId, $sourceBlueprintTypeId);
    }

    public function relicsOf(int $t2ProductTypeId): array
    {
        return $this->catalog->relicsOf($t2ProductTypeId);
    }

    public function preload(array $t2ProductTypeIds): void
    {
        $this->catalog->preload($t2ProductTypeIds);
    }
}
