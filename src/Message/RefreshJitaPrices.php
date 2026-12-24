<?php

declare(strict_types=1);

namespace App\Message;

final readonly class RefreshJitaPrices
{
    /**
     * @param list<int> $typeIds
     */
    public function __construct(public array $typeIds)
    {
    }
}
