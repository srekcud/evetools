<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class PlanetInfo
{
    public function __construct(
        public int $planetId,
        public string $name,
        public int $solarSystemId,
        public int $typeId,
    ) {
    }

    /**
     * @param array<mixed> $response
     */
    public static function fromEsi(array $response): self
    {
        $planetId = $response['planet_id'] ?? null;
        $name = $response['name'] ?? null;
        $solarSystemId = $response['system_id'] ?? null;
        $typeId = $response['type_id'] ?? null;

        if (!is_int($planetId) || !is_string($name) || !is_int($solarSystemId) || !is_int($typeId)) {
            throw new \UnexpectedValueException('ESI planet response lacks an integer planet_id, system_id or type_id or a string name');
        }

        return new self($planetId, $name, $solarSystemId, $typeId);
    }
}
