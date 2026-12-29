<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Sde;

use App\Industry\Application\InventedProducts;
use App\Repository\Sde\IndustryActivityProductRepository;

final readonly class SdeInventedProducts implements InventedProducts
{
    public function __construct(private IndustryActivityProductRepository $activityProductRepository)
    {
    }

    public function among(array $productTypeIds): array
    {
        return $this->activityProductRepository->findT2ProductTypeIds($productTypeIds);
    }

    public function contains(int $productTypeId): bool
    {
        return isset($this->activityProductRepository->findT2ProductTypeIds([$productTypeId])[$productTypeId]);
    }
}
