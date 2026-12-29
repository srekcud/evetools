<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InventionRecipe::class)]
final class InventionRecipeTest extends TestCase
{
    private const int T1_BLUEPRINT = 990_100;
    private const int T1_PRODUCT = 990_101;
    private const int DATACORE_FIRST = 20_410;
    private const int DATACORE_SECOND = 20_411;
    private const float BASE_PROBABILITY = 0.25;
    private const int BASE_RUNS = 10;

    public function testRecipeFromAT1BlueprintKeepsEveryDatacore(): void
    {
        $recipe = $this->recipe(self::T1_PRODUCT, [
            new RecipeMaterial(self::DATACORE_FIRST, new Quantity(3)),
            new RecipeMaterial(self::DATACORE_SECOND, new Quantity(5)),
        ]);

        self::assertSame([self::DATACORE_FIRST, self::DATACORE_SECOND], $this->typeIdsOf($recipe->datacoresWithoutRelic()));
    }

    public function testRecipeFromARelicDropsTheRelicAndKeepsTheDatacoresInOrder(): void
    {
        $recipe = $this->recipe(null, [
            new RecipeMaterial(self::DATACORE_FIRST, new Quantity(3)),
            new RecipeMaterial(self::T1_BLUEPRINT, new Quantity(1)),
            new RecipeMaterial(self::DATACORE_SECOND, new Quantity(5)),
        ]);

        $datacores = $recipe->datacoresWithoutRelic();

        self::assertSame([self::DATACORE_FIRST, self::DATACORE_SECOND], $this->typeIdsOf($datacores));
        self::assertSame([0, 1], array_keys($datacores));
        self::assertSame(5, $datacores[1]->baseQuantityPerRun->value);
    }

    public function testRelicRecipeWithoutDatacoreLeavesNothing(): void
    {
        $recipe = $this->recipe(null, [new RecipeMaterial(self::T1_BLUEPRINT, new Quantity(1))]);

        self::assertSame([], $recipe->datacoresWithoutRelic());
    }

    /**
     * @param list<RecipeMaterial> $datacores
     */
    private function recipe(?int $t1ProductTypeId, array $datacores): InventionRecipe
    {
        return new InventionRecipe(self::T1_BLUEPRINT, $t1ProductTypeId, self::BASE_PROBABILITY, new Runs(self::BASE_RUNS), $datacores);
    }

    /**
     * @param list<RecipeMaterial> $datacores
     *
     * @return list<int>
     */
    private function typeIdsOf(array $datacores): array
    {
        return array_map(static fn (RecipeMaterial $datacore): int => $datacore->typeId, $datacores);
    }
}
