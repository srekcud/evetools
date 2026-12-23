<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\Recipe;

final class CountingBlueprintCatalog implements BlueprintCatalog
{
    /** @var array<int, int> */
    private array $reads = [];

    public function __construct(private readonly array $recipesByProductTypeId, private int $failuresBeforeSuccess = 0)
    {
    }

    public function readsOf(int $productTypeId): int
    {
        return $this->reads[$productTypeId] ?? 0;
    }

    public function recipeFor(int $productTypeId): ?Recipe
    {
        $this->reads[$productTypeId] = $this->readsOf($productTypeId) + 1;
        if ($this->failuresBeforeSuccess > 0) {
            --$this->failuresBeforeSuccess;

            throw new \RuntimeException('SDE unavailable');
        }

        return $this->recipesByProductTypeId[$productTypeId] ?? null;
    }
}
