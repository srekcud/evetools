<?php

declare(strict_types=1);

namespace App\Service\StructureTimer;

use App\Enum\StructureTimerKind;

final readonly class ReinforcementTimer
{
    public function __construct(
        public int $corporationId,
        public StructureTimerKind $kind,
        public \DateTimeImmutable $exitAt,
        public int $notificationId,
        public ?int $structureId,
        public ?int $structureTypeId,
        public ?int $solarSystemId,
    ) {
    }
}
