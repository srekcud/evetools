<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

final readonly class EsiPlannedRequest
{
    public function __construct(
        public string $endpoint,
        public ?string $scope,
    ) {
    }
}
