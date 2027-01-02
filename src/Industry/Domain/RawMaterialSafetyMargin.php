<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class RawMaterialSafetyMargin
{
    public const int MINIMUM_PERCENT = 0;
    public const int MAXIMUM_PERCENT = 50;

    private const int HUNDRED_PERCENT = 100;

    public function __construct(public int $percent)
    {
        if ($percent < self::MINIMUM_PERCENT || $percent > self::MAXIMUM_PERCENT) {
            throw new \InvalidArgumentException(\sprintf('The raw material safety margin must be between %d and %d percent, got %d.', self::MINIMUM_PERCENT, self::MAXIMUM_PERCENT, $percent));
        }
    }

    public static function none(): self
    {
        return new self(self::MINIMUM_PERCENT);
    }

    public function extraQuantityOn(int $requiredQuantity): int
    {
        if ($requiredQuantity <= 0) {
            return 0;
        }

        return intdiv($requiredQuantity * $this->percent + self::HUNDRED_PERCENT - 1, self::HUNDRED_PERCENT);
    }
}
