<?php

declare(strict_types=1);

namespace App\Dto;

final readonly class CharacterNotification
{
    public function __construct(
        public int $notificationId,
        public string $type,
        public string $text,
        public string $timestamp,
    ) {
    }
}
