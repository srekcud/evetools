<?php

declare(strict_types=1);

namespace App\Service\Industry\Project;

final readonly class LaunchedNeeds
{
    /**
     * @param array<string, array<int, int>> $needsByLineId
     * @param array<string, list<int>> $materialTypeIdsByUnderivableLineId
     */
    public function __construct(public array $needsByLineId, public array $materialTypeIdsByUnderivableLineId)
    {
    }
}
