<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Infrastructure\Sde\MemorizedBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(MemorizedBlueprintCatalog::class)]
#[Group('issue-1534')]
final class MemorizedBlueprintCatalogTest extends TestCase
{
    private const int HOBGOBLIN_II = 2456;
    private const int ANTIMATTER_CHARGE_S = 222;
    private const int TRITANIUM = 34;

    public function testSecondRequestForTheSameProductDoesNotReadTheDecoratedCatalogAgain(): void
    {
        $catalog = $this->countingCatalog([self::HOBGOBLIN_II => $this->hobgoblinRecipe()]);
        $memorized = new MemorizedBlueprintCatalog($catalog);

        $memorized->recipeFor(self::HOBGOBLIN_II);
        $memorized->recipeFor(self::HOBGOBLIN_II);

        $this->assertSame(1, $catalog->readsOf(self::HOBGOBLIN_II));
    }

    public function testProductWithoutRecipeIsRememberedAsNullWithoutReadingAgain(): void
    {
        $catalog = $this->countingCatalog([]);
        $memorized = new MemorizedBlueprintCatalog($catalog);

        $first = $memorized->recipeFor(self::TRITANIUM);
        $second = $memorized->recipeFor(self::TRITANIUM);

        $this->assertNull($first);
        $this->assertNull($second);
        $this->assertSame(1, $catalog->readsOf(self::TRITANIUM));
    }

    public function testTwoDistinctProductsAreReadOnceEach(): void
    {
        $catalog = $this->countingCatalog([
            self::HOBGOBLIN_II => $this->hobgoblinRecipe(),
            self::ANTIMATTER_CHARGE_S => $this->antimatterChargeRecipe(),
        ]);
        $memorized = new MemorizedBlueprintCatalog($catalog);

        $memorized->recipeFor(self::HOBGOBLIN_II);
        $memorized->recipeFor(self::ANTIMATTER_CHARGE_S);
        $memorized->recipeFor(self::HOBGOBLIN_II);
        $memorized->recipeFor(self::ANTIMATTER_CHARGE_S);

        $this->assertSame(1, $catalog->readsOf(self::HOBGOBLIN_II));
        $this->assertSame(1, $catalog->readsOf(self::ANTIMATTER_CHARGE_S));
    }

    public function testRecipeReturnedIsTheOneOfTheDecoratedCatalog(): void
    {
        $hobgoblinRecipe = $this->hobgoblinRecipe();
        $antimatterChargeRecipe = $this->antimatterChargeRecipe();
        $memorized = new MemorizedBlueprintCatalog($this->countingCatalog([
            self::HOBGOBLIN_II => $hobgoblinRecipe,
            self::ANTIMATTER_CHARGE_S => $antimatterChargeRecipe,
        ]));

        $this->assertSame($hobgoblinRecipe, $memorized->recipeFor(self::HOBGOBLIN_II));
        $this->assertSame($antimatterChargeRecipe, $memorized->recipeFor(self::ANTIMATTER_CHARGE_S));
        $this->assertSame($hobgoblinRecipe, $memorized->recipeFor(self::HOBGOBLIN_II));
    }

    public function testResetSendsTheNextRequestBackToTheDecoratedCatalog(): void
    {
        $catalog = $this->countingCatalog([self::HOBGOBLIN_II => $this->hobgoblinRecipe()]);
        $memorized = new MemorizedBlueprintCatalog($catalog);
        $memorized->recipeFor(self::HOBGOBLIN_II);
        $memorized->recipeFor(self::TRITANIUM);

        $memorized->reset();
        $memorized->recipeFor(self::HOBGOBLIN_II);
        $memorized->recipeFor(self::TRITANIUM);

        $this->assertSame(2, $catalog->readsOf(self::HOBGOBLIN_II));
        $this->assertSame(2, $catalog->readsOf(self::TRITANIUM));
    }

    public function testIsResettableBetweenRequests(): void
    {
        $memorized = new MemorizedBlueprintCatalog($this->countingCatalog([]));

        $this->assertInstanceOf(ResetInterface::class, $memorized);
        $this->assertInstanceOf(BlueprintCatalog::class, $memorized);
    }

    public function testFailureOfTheDecoratedCatalogIsNotRemembered(): void
    {
        $hobgoblinRecipe = $this->hobgoblinRecipe();
        $catalog = $this->countingCatalog([self::HOBGOBLIN_II => $hobgoblinRecipe], failuresBeforeSuccess: 1);
        $memorized = new MemorizedBlueprintCatalog($catalog);

        try {
            $memorized->recipeFor(self::HOBGOBLIN_II);
            $this->fail('The failure of the decorated catalog must reach the caller.');
        } catch (\RuntimeException $failure) {
            $this->assertSame('SDE unavailable', $failure->getMessage());
        }

        $this->assertSame($hobgoblinRecipe, $memorized->recipeFor(self::HOBGOBLIN_II));
        $this->assertSame(2, $catalog->readsOf(self::HOBGOBLIN_II));
    }

    private function hobgoblinRecipe(): Recipe
    {
        return new Recipe(
            self::HOBGOBLIN_II,
            ActivityKind::Manufacturing,
            new OutputPerRun(1),
            [new RecipeMaterial(self::TRITANIUM, new Quantity(1500))],
            new Runs(30),
            6000,
        );
    }

    private function antimatterChargeRecipe(): Recipe
    {
        return new Recipe(
            self::ANTIMATTER_CHARGE_S,
            ActivityKind::Manufacturing,
            new OutputPerRun(100),
            [new RecipeMaterial(self::TRITANIUM, new Quantity(32))],
            new Runs(300),
            1800,
        );
    }

    private function countingCatalog(array $recipesByProductTypeId, int $failuresBeforeSuccess = 0): CountingBlueprintCatalog
    {
        return new CountingBlueprintCatalog($recipesByProductTypeId, $failuresBeforeSuccess);
    }
}
