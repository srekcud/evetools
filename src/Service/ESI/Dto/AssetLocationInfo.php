<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class AssetLocationInfo
{
    public function __construct(
        public string $name,
        public ?int $solarSystemId,
        public ?string $solarSystemName,
    ) {
    }

    public function withName(string $name): self
    {
        return new self($name, $this->solarSystemId, $this->solarSystemName);
    }

    public function withSolarSystemName(?string $solarSystemName): self
    {
        return new self($this->name, $this->solarSystemId, $solarSystemName);
    }
}
