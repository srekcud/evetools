<?php

declare(strict_types=1);

namespace App\Service\ESI\Dto;

use App\Entity\EveToken;

final readonly class EsiBatchRequest
{
    public function __construct(
        public string $endpoint,
        public ?EveToken $token,
    ) {
    }
}
