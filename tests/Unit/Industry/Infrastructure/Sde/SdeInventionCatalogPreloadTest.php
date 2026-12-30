<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Entity\Sde\IndustryActivityProduct;
use App\Industry\Infrastructure\Sde\SdeInventionCatalog;
use App\Repository\Sde\IndustryActivityMaterialRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SdeInventionCatalog::class)]
#[Group('issue-2056')]
final class SdeInventionCatalogPreloadTest extends TestCase
{
    private const int ACTIVITY_MANUFACTURING = 1;
    private const int ACTIVITY_INVENTION = 8;

    private const int HOBGOBLIN_I = 2454;
    private const int HOBGOBLIN_I_BLUEPRINT = 2455;
    private const int HOBGOBLIN_II = 2456;
    private const int HOBGOBLIN_II_BLUEPRINT = 2457;
    private const int DATACORE_ELECTRONIC_ENGINEERING = 20418;
    private const int DATACORE_GRAVITON_PHYSICS = 20419;

    private const int RELIC_PRODUCT = 990_000_103;
    private const int RELIC_PRODUCT_BLUEPRINT = 990_000_104;
    private const int RELIC = 990_000_105;
    private const int RELIC_DATACORE = 990_000_110;
    private const int NOT_INVENTED_PRODUCT = 990_000_200;

    private IndustryActivityProductRepository&MockObject $products;
    private IndustryActivityMaterialRepository&MockObject $materials;

    protected function setUp(): void
    {
        $this->products = $this->createMock(IndustryActivityProductRepository::class);
        $this->materials = $this->createMock(IndustryActivityMaterialRepository::class);
    }

    public function testPreloadedProductsAreReadWithoutAnyPerProductQuery(): void
    {
        $this->givenTheSde();
        $this->products->expects(self::never())->method('findBlueprintForProduct');
        $this->products->expects(self::never())->method('findInventionSourcesOf');
        $this->products->expects(self::never())->method('findOneBy');
        $this->materials->expects(self::never())->method('findByBlueprintAndActivity');
        $catalog = $this->catalog();

        $catalog->preload([self::HOBGOBLIN_II, self::RELIC_PRODUCT, self::NOT_INVENTED_PRODUCT]);

        $invention = $catalog->inventionOf(self::HOBGOBLIN_II);
        self::assertNotNull($invention);
        self::assertSame(self::HOBGOBLIN_I_BLUEPRINT, $invention->t1BlueprintTypeId);
        self::assertSame(self::HOBGOBLIN_I, $invention->t1ProductTypeId);
        self::assertSame(0.34, $invention->baseProbability);
        self::assertSame(10, $invention->baseRuns->value);
        self::assertSame(
            [self::DATACORE_ELECTRONIC_ENGINEERING => 1, self::DATACORE_GRAVITON_PHYSICS => 2],
            array_column(array_map(static fn ($datacore): array => [$datacore->typeId, $datacore->baseQuantityPerRun->value], $invention->datacores), 1, 0),
        );
        self::assertSame([], $catalog->relicsOf(self::HOBGOBLIN_II));
        self::assertNull($catalog->inventionOf(self::NOT_INVENTED_PRODUCT));
        self::assertSame([], $catalog->relicsOf(self::NOT_INVENTED_PRODUCT));
    }

    public function testAPreloadedRelicKeepsItsRelicAmongTheDatacoresAndHasNoT1Product(): void
    {
        $this->givenTheSde();
        $catalog = $this->catalog();

        $catalog->preload([self::RELIC_PRODUCT]);

        $relics = $catalog->relicsOf(self::RELIC_PRODUCT);
        self::assertCount(1, $relics);
        self::assertSame(self::RELIC, $relics[0]->t1BlueprintTypeId);
        self::assertNull($relics[0]->t1ProductTypeId);
        self::assertSame(0.26, $relics[0]->baseProbability);
        self::assertSame([self::RELIC_DATACORE, self::RELIC], array_map(static fn ($datacore): int => $datacore->typeId, $relics[0]->datacores));
        self::assertSame([self::RELIC_DATACORE], array_map(static fn ($datacore): int => $datacore->typeId, $relics[0]->datacoresWithoutRelic()));
        self::assertEquals($relics[0], $catalog->inventionOf(self::RELIC_PRODUCT, self::RELIC));
    }

    public function testAPreloadedProductRefusesASourceBlueprintThatDoesNotInventIt(): void
    {
        $this->givenTheSde();
        $catalog = $this->catalog();
        $catalog->preload([self::HOBGOBLIN_II]);

        $this->expectException(\InvalidArgumentException::class);

        $catalog->inventionOf(self::HOBGOBLIN_II, self::RELIC);
    }

    public function testThePreloadCostsTheSameFourReadsWhateverTheNumberOfProducts(): void
    {
        $this->products->expects(self::once())->method('findBlueprintTypeIdsByProduct')->willReturn([]);
        $this->products->expects(self::once())->method('findInventionSourcesOfMany')->willReturn([]);
        $this->products->expects(self::once())->method('findManufacturingProductsOfBlueprints')->willReturn([]);
        $this->materials->expects(self::once())->method('findMaterialsForBlueprints')->with([], [self::ACTIVITY_INVENTION])->willReturn([]);

        $this->catalog()->preload(range(990_100_000, 990_100_299));
    }

    public function testEachBulkReadReceivesTheDistinctIdsOfTheWholeBatchAsAList(): void
    {
        $sameBlueprintProduct = 990_000_300;
        $this->products->expects(self::once())->method('findBlueprintTypeIdsByProduct')->with([self::HOBGOBLIN_II, $sameBlueprintProduct, self::RELIC_PRODUCT], self::ACTIVITY_MANUFACTURING)->willReturn([
            self::HOBGOBLIN_II => self::HOBGOBLIN_II_BLUEPRINT,
            $sameBlueprintProduct => self::HOBGOBLIN_II_BLUEPRINT,
            self::RELIC_PRODUCT => self::RELIC_PRODUCT_BLUEPRINT,
        ]);
        $this->products->expects(self::once())->method('findInventionSourcesOfMany')->with([self::HOBGOBLIN_II_BLUEPRINT, self::RELIC_PRODUCT_BLUEPRINT])->willReturn([
            self::HOBGOBLIN_II_BLUEPRINT => [$this->inventionSource(self::HOBGOBLIN_I_BLUEPRINT, self::HOBGOBLIN_II_BLUEPRINT, 10, 0.34)],
            self::RELIC_PRODUCT_BLUEPRINT => [
                $this->inventionSource(self::HOBGOBLIN_I_BLUEPRINT, self::RELIC_PRODUCT_BLUEPRINT, 30, 0.3),
                $this->inventionSource(self::RELIC, self::RELIC_PRODUCT_BLUEPRINT, 20, 0.26),
            ],
        ]);
        $this->products->expects(self::once())->method('findManufacturingProductsOfBlueprints')->with([self::HOBGOBLIN_I_BLUEPRINT, self::RELIC])->willReturn([
            self::HOBGOBLIN_I_BLUEPRINT => (new IndustryActivityProduct())
                ->setTypeId(self::HOBGOBLIN_I_BLUEPRINT)
                ->setActivityId(self::ACTIVITY_MANUFACTURING)
                ->setProductTypeId(self::HOBGOBLIN_I)
                ->setQuantity(1),
        ]);
        $this->materials->expects(self::once())->method('findMaterialsForBlueprints')->with([self::HOBGOBLIN_I_BLUEPRINT, self::RELIC], [self::ACTIVITY_INVENTION])->willReturn([]);
        $catalog = $this->catalog();

        $catalog->preload([self::HOBGOBLIN_II, $sameBlueprintProduct, self::RELIC_PRODUCT, self::HOBGOBLIN_II]);

        $relics = $catalog->relicsOf(self::RELIC_PRODUCT);
        self::assertSame([0], array_keys($relics));
        self::assertSame(self::RELIC, $relics[0]->t1BlueprintTypeId);
        self::assertSame(self::HOBGOBLIN_I_BLUEPRINT, $catalog->inventionOf(self::RELIC_PRODUCT)?->t1BlueprintTypeId);
        self::assertSame(self::HOBGOBLIN_I_BLUEPRINT, $catalog->inventionOf($sameBlueprintProduct)?->t1BlueprintTypeId);
    }

    public function testASecondPreloadAsksOnlyForTheProductsNotYetPreloadedAsAList(): void
    {
        $asked = [];
        $this->products->expects(self::exactly(2))->method('findBlueprintTypeIdsByProduct')->willReturnCallback(function (array $productTypeIds) use (&$asked): array {
            $asked[] = $productTypeIds;

            return [];
        });
        $this->products->expects(self::exactly(2))->method('findInventionSourcesOfMany')->willReturn([]);
        $this->products->expects(self::exactly(2))->method('findManufacturingProductsOfBlueprints')->willReturn([]);
        $this->materials->expects(self::exactly(2))->method('findMaterialsForBlueprints')->willReturn([]);
        $catalog = $this->catalog();

        $catalog->preload([self::HOBGOBLIN_II, self::RELIC_PRODUCT]);
        $catalog->preload([self::HOBGOBLIN_II, self::NOT_INVENTED_PRODUCT, self::RELIC_PRODUCT, self::NOT_INVENTED_PRODUCT + 1]);

        self::assertSame([[self::HOBGOBLIN_II, self::RELIC_PRODUCT], [self::NOT_INVENTED_PRODUCT, self::NOT_INVENTED_PRODUCT + 1]], $asked);
    }

    public function testProductsAlreadyPreloadedAreNotReadAgainUntilTheCatalogIsReset(): void
    {
        $this->givenTheSde(timesRead: 2);
        $catalog = $this->catalog();

        $catalog->preload([self::HOBGOBLIN_II]);
        $catalog->preload([self::HOBGOBLIN_II]);
        $catalog->reset();
        $catalog->preload([self::HOBGOBLIN_II]);

        self::assertNotNull($catalog->inventionOf(self::HOBGOBLIN_II));
    }

    private function catalog(): SdeInventionCatalog
    {
        return new SdeInventionCatalog($this->products, $this->materials);
    }

    private function givenTheSde(int $timesRead = 1): void
    {
        $this->products->expects(self::exactly($timesRead))->method('findBlueprintTypeIdsByProduct')->willReturnCallback(
            static function (array $productTypeIds, int $activityId): array {
                self::assertSame(self::ACTIVITY_MANUFACTURING, $activityId);

                return array_intersect_key(
                    [self::HOBGOBLIN_II => self::HOBGOBLIN_II_BLUEPRINT, self::RELIC_PRODUCT => self::RELIC_PRODUCT_BLUEPRINT],
                    array_flip($productTypeIds),
                );
            },
        );
        $this->products->expects(self::exactly($timesRead))->method('findInventionSourcesOfMany')->willReturn([
            self::HOBGOBLIN_II_BLUEPRINT => [$this->inventionSource(self::HOBGOBLIN_I_BLUEPRINT, self::HOBGOBLIN_II_BLUEPRINT, 10, 0.34)],
            self::RELIC_PRODUCT_BLUEPRINT => [$this->inventionSource(self::RELIC, self::RELIC_PRODUCT_BLUEPRINT, 20, 0.26)],
        ]);
        $this->products->expects(self::exactly($timesRead))->method('findManufacturingProductsOfBlueprints')->willReturn([
            self::HOBGOBLIN_I_BLUEPRINT => (new IndustryActivityProduct())
                ->setTypeId(self::HOBGOBLIN_I_BLUEPRINT)
                ->setActivityId(self::ACTIVITY_MANUFACTURING)
                ->setProductTypeId(self::HOBGOBLIN_I)
                ->setQuantity(1),
        ]);
        $this->materials->expects(self::exactly($timesRead))->method('findMaterialsForBlueprints')->willReturn([
            self::HOBGOBLIN_I_BLUEPRINT => [
                ['materialTypeId' => self::DATACORE_ELECTRONIC_ENGINEERING, 'quantity' => 1],
                ['materialTypeId' => self::DATACORE_GRAVITON_PHYSICS, 'quantity' => 2],
            ],
            self::RELIC => [['materialTypeId' => self::RELIC_DATACORE, 'quantity' => 1]],
        ]);
    }

    private function inventionSource(int $sourceBlueprint, int $inventedBlueprint, int $runs, float $probability): IndustryActivityProduct
    {
        return (new IndustryActivityProduct())
            ->setTypeId($sourceBlueprint)
            ->setActivityId(self::ACTIVITY_INVENTION)
            ->setProductTypeId($inventedBlueprint)
            ->setQuantity($runs)
            ->setProbability($probability);
    }
}
