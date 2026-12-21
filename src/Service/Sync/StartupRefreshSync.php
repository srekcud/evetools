<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Enum\StartupRefreshStatus;

final readonly class StartupRefreshSync
{
    public function __construct(
        public string $syncType,
        public StartupRefreshStatus $status,
        public int $expected,
        public ?\DateTimeImmutable $lastReadAt,
    ) {
    }
}
