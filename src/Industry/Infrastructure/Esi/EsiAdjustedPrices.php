<?php

declare(strict_types=1);

namespace App\Industry\Infrastructure\Esi;

use App\Industry\Application\AdjustedPrices;
use App\Industry\Domain\Isk;
use App\Service\Industry\EsiCostIndexService;
use Symfony\Contracts\Service\ResetInterface;

final class EsiAdjustedPrices implements AdjustedPrices, ResetInterface
{
    /** @var array<int, Isk|null> by typeId */
    private array $adjustedPricesByTypeId = [];

    public function __construct(private readonly EsiCostIndexService $esiCostIndexService)
    {
    }

    public function reset(): void
    {
        $this->adjustedPricesByTypeId = [];
    }

    public function adjustedPriceOf(int $typeId): ?Isk
    {
        if (!\array_key_exists($typeId, $this->adjustedPricesByTypeId)) {
            $this->adjustedPricesByTypeId[$typeId] = $this->readAdjustedPrice($typeId);
        }

        return $this->adjustedPricesByTypeId[$typeId];
    }

    public function adjustedPricesOf(array $typeIds): array
    {
        return [];
    }

    private function readAdjustedPrice(int $typeId): ?Isk
    {
        $adjustedPrice = $this->esiCostIndexService->getAdjustedPrice($typeId);
        if (null === $adjustedPrice || $adjustedPrice <= 0.0) {
            return null;
        }

        return new Isk($adjustedPrice);
    }
}
