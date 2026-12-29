<?php

declare(strict_types=1);

namespace App\Industry\Application;

interface FacilityNames
{
    public function nameOf(int $stationId): ?string;
}
