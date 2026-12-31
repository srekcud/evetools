<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\StructureJobBasis;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureJobBasis::class)]
#[Group('issue-2135')]
final class StructureJobBasisTest extends TestCase
{
    private const int PRODUCT_TYPE_ID = 12005;
    private const int FAVORITE_SYSTEM_ID = 30002187;
    private const string CATEGORY = 'advanced_medium_ship';

    public function testTheSameJobGivesTheSameKey(): void
    {
        self::assertSame(
            $this->keyOf([[100, 5], [200, 7]]),
            $this->keyOf([[100, 5], [200, 7]]),
        );
    }

    public function testAMaterialTypeOrQuantityOrAnExtraMaterialChangesTheKey(): void
    {
        $reference = $this->keyOf([[100, 5]]);

        self::assertNotSame($reference, $this->keyOf([[101, 5]]));
        self::assertNotSame($reference, $this->keyOf([[100, 6]]));
        self::assertNotSame($reference, $this->keyOf([[100, 5], [200, 7]]));
        self::assertNotSame($reference, $this->keyOf([]));
    }

    public function testEveryOtherInputOfTheJobChangesTheKey(): void
    {
        $reference = $this->keyOf([[100, 5]]);

        self::assertNotSame($reference, $this->keyOf([[100, 5]], runs: 9));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], outputPerRun: 2));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], productTypeId: self::PRODUCT_TYPE_ID + 1));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], recipeActivity: ActivityKind::Reaction));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], activity: ActivityKind::Reaction));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], category: 'capital_ship'));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], category: null));
        self::assertNotSame($reference, $this->keyOf([[100, 5]], favoriteSolarSystemId: self::FAVORITE_SYSTEM_ID + 1));
    }

    /**
     * @param list<array{int, int}> $materials
     */
    private function keyOf(
        array $materials,
        int $runs = 10,
        int $outputPerRun = 1,
        int $productTypeId = self::PRODUCT_TYPE_ID,
        ActivityKind $recipeActivity = ActivityKind::Manufacturing,
        ActivityKind $activity = ActivityKind::Manufacturing,
        ?string $category = self::CATEGORY,
        int $favoriteSolarSystemId = self::FAVORITE_SYSTEM_ID,
    ): string {
        $recipe = new Recipe(
            $productTypeId,
            $recipeActivity,
            new OutputPerRun($outputPerRun),
            array_map(static fn (array $material): RecipeMaterial => new RecipeMaterial($material[0], new Quantity($material[1])), $materials),
            new Runs(300),
            3600,
        );

        return (new StructureJobBasis($recipe, new Runs($runs)))->memoryKeyFor($activity, $category, $favoriteSolarSystemId);
    }
}
