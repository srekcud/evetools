<?php

declare(strict_types=1);

namespace App\Service\Intel;

use App\Dto\Intel\IntelRoutePlan;
use App\Entity\User;

final readonly class IntelRoutePlanner
{
    public function __construct(private UserJumpDistances $jumpDistances)
    {
    }

    /**
     * @param array<int> $avoid
     */
    public function plan(User $user, int $from, int $to, bool $useBridges, array $avoid): IntelRoutePlan
    {
        return new IntelRoutePlan(null, null);
    }
}
