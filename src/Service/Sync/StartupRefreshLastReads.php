<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\User;

class StartupRefreshLastReads
{
    public function ofIndustryJobs(User $user): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }

    public function ofBlueprints(User $user): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }

    public function ofBlueprintsOfCorporation(int $corporationId): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }

    public function ofPlanetaryColonies(User $user): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }

    public function ofWalletTransactions(User $user): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }

    public function ofMining(User $user): ?\DateTimeImmutable
    {
        throw new \LogicException('not implemented');
    }
}
