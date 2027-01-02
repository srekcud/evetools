<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class RawMaterialSafetyMargin
{
    private const int NO_MARGIN_PERCENT = 0;
    private const int HUNDRED_PERCENT = 100;
    private const int NO_QUANTITY = 0;

    public function __construct(public int $percent)
    {
        if ($percent < self::NO_MARGIN_PERCENT) {
            throw new \InvalidArgumentException(\sprintf('The raw material safety margin cannot be negative, got %d percent.', $percent));
        }
    }

    public static function none(): self
    {
        return new self(self::NO_MARGIN_PERCENT);
    }

    public function extraQuantityOn(int $requiredQuantity): int
    {
        return intdiv(max($requiredQuantity, self::NO_QUANTITY) * $this->percent + self::HUNDRED_PERCENT - 1, self::HUNDRED_PERCENT);
    }
}
