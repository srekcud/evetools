<?php

declare(strict_types=1);

namespace App\Service\Industry\Blueprint;

final readonly class BlueprintLibraryRow
{
    public function __construct(
        public int $typeId,
        public string $name,
        public string $kind,
        public int $me,
        public int $te,
        public ?int $runs,
        public string $scope,
        public ?string $ownerName,
        public int $locationId,
        public ?int $divisionNumber,
        public ?string $divisionName,
        public int $count,
        public bool $usedByRunningJob,
        public ?int $productTypeId,
        public ?string $productName,
        public int $itemId,
    ) {
    }

    public function withRunningJob(bool $usedByRunningJob): self
    {
        return new self(
            $this->typeId,
            $this->name,
            $this->kind,
            $this->me,
            $this->te,
            $this->runs,
            $this->scope,
            $this->ownerName,
            $this->locationId,
            $this->divisionNumber,
            $this->divisionName,
            $this->count,
            $usedByRunningJob,
            $this->productTypeId,
            $this->productName,
            $this->itemId,
        );
    }

    public function withProduct(?int $productTypeId, ?string $productName): self
    {
        return new self(
            $this->typeId,
            $this->name,
            $this->kind,
            $this->me,
            $this->te,
            $this->runs,
            $this->scope,
            $this->ownerName,
            $this->locationId,
            $this->divisionNumber,
            $this->divisionName,
            $this->count,
            $this->usedByRunningJob,
            $productTypeId,
            $productName,
            $this->itemId,
        );
    }
}
