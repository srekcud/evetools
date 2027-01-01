<?php

declare(strict_types=1);

namespace App\Scheduler;

use App\Message\CheckAlertPrices;
use App\Message\CheckCourierContracts;
use App\Message\CheckMiningSiteDepletionAlerts;
use App\Message\CheckMoonChunkAlerts;
use App\Message\CheckStructureNotifications;
use App\Message\CheckSdeBuild;
use App\Message\PurgeExpiredLineReservations;
use App\Message\PurgeExpiredSharedLists;
use App\Message\PurgeInactiveAccounts;
use App\Message\PurgeOldMarketHistory;
use App\Message\PurgeOldNotifications;
use App\Message\SyncAdjustedPrices;
use App\Message\SyncBlueprints;
use App\Message\SyncCharacterOrders;
use App\Message\SyncRegionalMarketVolumes;
use App\Message\SyncCostIndices;
use App\Message\SyncPackagedVolumes;
use App\Message\SyncPublicContracts;
use App\Message\TriggerAnsiblexSync;
use App\Message\TriggerCorporationMiningExtractionsSync;
use App\Message\TriggerMiningOperationRecurrences;
use App\Message\SyncIndustryJobs;
use App\Message\TriggerJitaMarketSync;
use App\Message\TriggerMiningSync;
use App\Message\TriggerMoonTaxSync;
use App\Message\TriggerPlanetarySync;
use App\Message\TriggerPveSync;
use App\Message\SyncWalletTransactions;
use App\Message\TriggerStructureMarketSync;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Message\RedispatchMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule('default')]
class SyncScheduler implements ScheduleProviderInterface
{
    // Shared across every consumer of `scheduler_default` (worker, `make scheduler`, replicas)
    // so that a due recurring message is emitted only once.
    private const LOCK_NAME = 'scheduler_default';

    private const ASYNC_TRANSPORT = 'async';

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LockFactory $lockFactory,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->stateful($this->cache)
            ->lock($this->lockFactory->createLock(self::LOCK_NAME))
            ->processOnlyLastMissedRun(true)
            // Ansiblex sync every 12 hours
            ->add(
                self::everyViaAsync('12 hours', new TriggerAnsiblexSync())
            )
            // Structure market sync every hour
            ->add(
                self::everyViaAsync('1 hour', new TriggerStructureMarketSync())
            )
            // Jita market sync every hour
            ->add(
                self::everyViaAsync('1 hour', new TriggerJitaMarketSync())
            )
            // PVE data sync every hour
            ->add(
                self::everyViaAsync('1 hour', new TriggerPveSync())
            )
            // Industry jobs sync every 30 minutes
            ->add(
                self::everyViaAsync('30 minutes', new SyncIndustryJobs())
            )
            // Mining ledger sync every hour
            ->add(
                self::everyViaAsync('1 hour', new TriggerMiningSync())
            )
            // Wallet transactions sync every hour
            ->add(
                self::everyViaAsync('5 minutes', new SyncWalletTransactions())
            )
            // Moon tax ledger and wallet journal sync every hour
            ->add(
                self::everyViaAsync('1 hour', new TriggerMoonTaxSync())
            )
            ->add(
                self::everyViaAsync('1 hour', new SyncBlueprints())
            )
            ->add(
                self::everyViaAsync('5 minutes', new SyncCharacterOrders())
            )
            // Planetary colonies sync every 30 minutes
            ->add(
                self::everyViaAsync('30 minutes', new TriggerPlanetarySync())
            )
            // Refresh prices for alert types and check thresholds every 30 minutes
            ->add(
                self::everyViaAsync('30 minutes', new CheckAlertPrices())
            )
            // ESI adjusted prices sync every 24 hours
            ->add(
                self::everyViaAsync('24 hours', new SyncAdjustedPrices())
            )
            // ESI system cost indices sync every 2 hours
            ->add(
                self::everyViaAsync('2 hours', new SyncCostIndices())
            )
            // Public contract prices sync every 30 minutes
            ->add(
                self::everyViaAsync('30 minutes', new SyncPublicContracts())
            )
            ->add(
                self::everyViaAsync('30 minutes', new TriggerCorporationMiningExtractionsSync())
            )
            ->add(
                self::everyViaAsync('30 minutes', new TriggerMiningOperationRecurrences())
            )
            ->add(
                self::everyViaAsync('30 minutes', new CheckCourierContracts())
            )
            ->add(
                self::everyViaAsync('5 minutes', new CheckMoonChunkAlerts())
            )
            ->add(
                self::everyViaAsync('5 minutes', new CheckMiningSiteDepletionAlerts())
            )
            ->add(
                self::everyViaAsync('5 minutes', new CheckStructureNotifications())
            )
            ->add(
                self::everyViaAsync('24 hours', new SyncRegionalMarketVolumes())
            )
            // Purge old notifications daily
            ->add(
                self::everyViaAsync('1 day', new PurgeOldNotifications())
            )
            // Purge old market history daily
            ->add(
                self::everyViaAsync('1 day', new PurgeOldMarketHistory())
            )
            // Purge expired shared shopping lists daily
            ->add(
                self::everyViaAsync('1 day', new PurgeExpiredSharedLists())
            )
            ->add(
                self::everyViaAsync('30 minutes', new PurgeExpiredLineReservations())
            )
            ->add(
                self::everyViaAsync('1 day', new PurgeInactiveAccounts())
            )
            ->add(
                self::everyViaAsync('24 hours', new CheckSdeBuild())
            )
            ->add(
                self::everyViaAsync('7 days', new SyncPackagedVolumes())
            );
    }

    private static function everyViaAsync(string $frequency, object $message): RecurringMessage
    {
        return RecurringMessage::every($frequency, new RedispatchMessage($message, self::ASYNC_TRANSPORT));
    }
}
