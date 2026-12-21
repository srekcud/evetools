<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\User;
use App\Repository\CharacterWalletReadingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Cache\CacheInterface;

final readonly class StartupRefresh
{
    public function __construct(
        private AssetsSyncService $assetsSyncService,
        private CorporationAssetsRefreshGate $corporationAssetsRefreshGate,
        private IndustryJobSyncService $industryJobSyncService,
        private StartupRefreshLastReads $lastReads,
        private CharacterWalletReadingRepository $walletReadingRepository,
        private MessageBusInterface $messageBus,
        private EntityManagerInterface $entityManager,
        private CacheInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    public function run(User $user): StartupRefreshOutcome
    {
        return new StartupRefreshOutcome(true, []);
    }
}
