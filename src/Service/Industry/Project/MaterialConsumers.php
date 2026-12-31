<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class MaterialConsumers
{
    /**
     * @param array<int, bool> $allDeliveredByMaterialTypeId
     */
    private function __construct(private array $allDeliveredByMaterialTypeId)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public function with(int $materialTypeId, bool $consumerIsDelivered): self
    {
        $allDelivered = $this->allDeliveredByMaterialTypeId;
        $allDelivered[$materialTypeId] = ($allDelivered[$materialTypeId] ?? true) && $consumerIsDelivered;

        return new self($allDelivered);
    }

    public function areAllDelivered(int $materialTypeId): bool
    {
        return $this->allDeliveredByMaterialTypeId[$materialTypeId] ?? false;
    }
}
