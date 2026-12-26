<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Industry\Domain\BlueprintCatalog;
use App\Industry\Domain\Recipe;
use Symfony\Contracts\Service\ResetInterface;

final class MemorizedBlueprintCatalog implements BlueprintCatalog, ResetInterface
{
    /** @var array<int, Recipe|null> by product typeId */
    private array $recipes = [];

    public function __construct(private readonly BlueprintCatalog $catalog, private readonly SdeReadCache $sdeReads = new UncachedSdeReads())
    {
    }

    public function reset(): void
    {
        $this->recipes = [];
    }

    public function recipeFor(int $productTypeId): ?Recipe
    {
        if (!\array_key_exists($productTypeId, $this->recipes)) {
            $this->recipes[$productTypeId] = $this->sdeReads->remember('recipe.'.$productTypeId, fn (): ?Recipe => $this->catalog->recipeFor($productTypeId));
        }

        return $this->recipes[$productTypeId];
    }
}
