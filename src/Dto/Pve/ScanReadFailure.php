<?php

declare(strict_types=1);

namespace App\Dto\Pve;

use App\Enum\ScanReadFailureReason;

final readonly class ScanReadFailure
{
    public function __construct(
        public string $characterName,
        public ?int $contractId,
        public ScanReadFailureReason $reason,
        public ?int $httpStatus,
    ) {
    }
}
