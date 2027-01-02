<?php

declare(strict_types=1);

namespace App\Service\Industry\Doctrine;

final readonly class CorporationBoard
{
    /**
     * @param list<FitReport> $reports
     */
    public function __construct(
        public int $corporationId,
        public string $corporationName,
        public array $reports,
    ) {
    }
}
