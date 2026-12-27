<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application\Double;

use App\Industry\Application\ItemVolumes;

final class RecordingItemVolumes implements ItemVolumes
{
    /** @var list<int> */
    public array $requests = [];

    public function __construct(private readonly ItemVolumes $volumes)
    {
    }

    public function volumeOf(int $typeId): ?float
    {
        $this->requests[] = $typeId;

        return $this->volumes->volumeOf($typeId);
    }
}
