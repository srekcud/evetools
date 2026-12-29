<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiRateLimitBucket
{
    public function __construct(
        public string $group,
        public int $limit,
        public int $windowSeconds,
        public int $remaining,
        public int $observedAt,
        public ?int $retryUntil,
    ) {
    }

    /**
     * @param array{group: string, limit: int, windowSeconds: int, remaining: int, observedAt: int, retryUntil: ?int} $cached
     */
    public static function fromCache(array $cached): self
    {
        return new self(
            $cached['group'],
            $cached['limit'],
            $cached['windowSeconds'],
            $cached['remaining'],
            $cached['observedAt'],
            $cached['retryUntil'],
        );
    }

    /**
     * @return array{group: string, limit: int, windowSeconds: int, remaining: int, observedAt: int, retryUntil: ?int}
     */
    public function toCache(): array
    {
        return [
            'group' => $this->group,
            'limit' => $this->limit,
            'windowSeconds' => $this->windowSeconds,
            'remaining' => $this->remaining,
            'observedAt' => $this->observedAt,
            'retryUntil' => $this->retryUntil,
        ];
    }
}
