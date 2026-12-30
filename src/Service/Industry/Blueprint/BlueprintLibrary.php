<?php

declare(strict_types=1);

namespace App\Service\Industry\Blueprint;

final readonly class BlueprintLibrary
{
    /**
     * @param list<BlueprintLibraryRow> $rows the rows of the requested page
     * @param array{bpo: int, bpc: int, bpr: int} $countByKind blueprints per kind before the kind filter
     */
    public function __construct(
        public string $corporationState,
        public array $rows,
        public int $total,
        public int $page,
        public int $pageCount,
        public array $countByKind,
    ) {
    }
}
