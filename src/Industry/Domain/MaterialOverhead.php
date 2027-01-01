<?php

declare(strict_types=1);

namespace App\Industry\Domain;

final readonly class MaterialOverhead
{
    public function __construct(
        public int $typeId,
        public int $extraQuantity,
        public int $bomQuantity,
    ) {
    }

    private function relativeExtra(): float
    {
        return $this->extraQuantity / $this->bomQuantity;
    }

    /**
     * @param array<int, int> $bomQuantities
     * @param array<int, int> $splitQuantities
     *
     * @return list<self>
     */
    public static function between(array $bomQuantities, array $splitQuantities): array
    {
        $overheads = [];
        foreach ($splitQuantities as $typeId => $splitQuantity) {
            $bomQuantity = $bomQuantities[$typeId] ?? throw new \LogicException(\sprintf('Material %d is needed by the split but not by the BOM jobs.', $typeId));
            if ($splitQuantity > $bomQuantity) {
                $overheads[] = new self($typeId, $splitQuantity - $bomQuantity, $bomQuantity);
            }
        }
        usort($overheads, static fn (self $first, self $second): int => [$second->relativeExtra(), $first->typeId] <=> [$first->relativeExtra(), $second->typeId]);

        return $overheads;
    }
}
