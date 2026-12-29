<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiRateLimitGroupSnapshot
{
    public function __construct(
        public string $group,
        public int $remaining,
        public int $limit,
        public int $windowSeconds,
        public string $observedAt,
        public string $level,
    ) {
    }
}
