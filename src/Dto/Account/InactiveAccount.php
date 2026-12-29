<?php

declare(strict_types=1);

namespace App\Dto\Account;

final readonly class InactiveAccount
{
    public function __construct(
        public string $userId,
        public \DateTimeImmutable $lastActivityAt,
        public int $characterCount,
    ) {
    }
}
