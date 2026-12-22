<?php

declare(strict_types=1);

namespace App\Exception;

final class PlanetaryPlanetTypeMissingFromSdeException extends \RuntimeException
{
    public function __construct(string $planetType)
    {
        parent::__construct(sprintf('No planet type found in the SDE for the %s planet type', $planetType));
    }
}
