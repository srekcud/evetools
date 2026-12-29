<?php

declare(strict_types=1);

namespace App\Industry\Application;

final readonly class BomLineKey
{
    public static function material(int $typeId): string
    {
        return \sprintf('material:%d', $typeId);
    }

    public static function job(int $typeId, string $activityType, string $jobGroup, int $meLevel, int $teLevel): string
    {
        return \sprintf('job:%d:%s:%s:%d:%d', $typeId, $activityType, $jobGroup, $meLevel, $teLevel);
    }
}
