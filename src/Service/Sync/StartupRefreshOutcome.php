<?php

declare(strict_types=1);

namespace App\Service\Sync;

final readonly class StartupRefreshOutcome
{
    /**
     * @param list<StartupRefreshSync> $syncs
     */
    public function __construct(
        public bool $applies,
        public array $syncs,
    ) {
    }
}
