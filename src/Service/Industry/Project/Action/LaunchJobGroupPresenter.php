<?php

declare(strict_types=1);

namespace App\Service\Industry\Project\Action;

use App\Industry\Domain\LaunchJobGroup;

final class LaunchJobGroupPresenter
{
    /**
     * @param list<LaunchJobGroup> $groups
     *
     * @return list<array{characterName: string|null, runs: int, count: int}>
     */
    public static function toArrays(array $groups): array
    {
        return array_map(static fn (LaunchJobGroup $group): array => $group->toArray(), $groups);
    }
}
