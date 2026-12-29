<?php

declare(strict_types=1);

namespace App\Service\ESI\Structure;

use App\Enum\StructureResolutionStatus;

final readonly class StructureResolution
{
    private function __construct(
        public StructureResolutionStatus $status,
        public ?string $name,
        public ?int $solarSystemId,
        public ?int $ownerCorporationId,
        public ?int $typeId,
    ) {
    }

    public static function resolved(string $name, ?int $solarSystemId, ?int $ownerCorporationId, ?int $typeId): self
    {
        return new self(StructureResolutionStatus::Resolved, $name, $solarSystemId, $ownerCorporationId, $typeId);
    }

    public static function unnamed(?int $solarSystemId, ?int $ownerCorporationId, ?int $typeId): self
    {
        return new self(StructureResolutionStatus::Unnamed, null, $solarSystemId, $ownerCorporationId, $typeId);
    }

    public static function unresolved(StructureResolutionStatus $status): self
    {
        if (StructureResolutionStatus::Resolved === $status || StructureResolutionStatus::Unnamed === $status) {
            throw new \LogicException('A structure that answered carries its data: use StructureResolution::resolved() or ::unnamed().');
        }

        return new self($status, null, null, null, null);
    }

    /** @phpstan-assert-if-true string $this->name */
    public function isResolved(): bool
    {
        return StructureResolutionStatus::Resolved === $this->status;
    }

    public function hasAnswered(): bool
    {
        return StructureResolutionStatus::Resolved === $this->status || StructureResolutionStatus::Unnamed === $this->status;
    }
}
