<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

final readonly class LaunchSplitOverhead
{
    /**
     * @param list<array{typeId: int, typeName: ?string, extraQuantity: int, bomQuantity: int, coveredBySafetyMargin: bool}> $materials
     */
    public function __construct(
        public int $jobCount,
        public int $bomJobCount,
        public array $materials,
    ) {
    }

    /**
     * @return array{jobCount: int, bomJobCount: int, materials: list<array{typeId: int, typeName: ?string, extraQuantity: int, bomQuantity: int, coveredBySafetyMargin: bool}>}
     */
    public function toArray(): array
    {
        return ['jobCount' => $this->jobCount, 'bomJobCount' => $this->bomJobCount, 'materials' => $this->materials];
    }
}
