<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ComputeProjectPlan
{
    public function __construct(
        public string $projectId,
        public string $requestId,
    ) {
    }
}
