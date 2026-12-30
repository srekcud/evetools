<?php

declare(strict_types=1);

namespace App\Service\Industry\Blueprint;

final readonly class BlueprintLibraryQuery
{
    public const int PAGE_SIZE = 100;
    public const int MAX_PRODUCT_TYPE_IDS = 100;
    public const int MAX_SEARCH_LENGTH = 100;

    /**
     * @param list<string> $kinds every kind when empty
     * @param list<int> $productTypeIds every product when empty
     */
    public function __construct(
        public int $page = 1,
        public ?string $scope = null,
        public array $kinds = [],
        public string $search = '',
        public array $productTypeIds = [],
        public bool $usedByRunningJobOnly = false,
    ) {
    }
}
