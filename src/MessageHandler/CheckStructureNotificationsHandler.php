<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\Character;
use App\Entity\User;
use App\Message\CheckStructureNotifications;
use App\Repository\CharacterRepository;
use App\Service\Admin\SyncTracker;
use App\Service\Notification\StructureNotificationRelay;
use App\Service\Notification\StructureNotificationRelayReport;
use App\Service\StructureTimer\StructureTimerReminder;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class CheckStructureNotificationsHandler
{
    private const string SYNC_KEY = 'structure-notifications';

    public function __construct(
        private CharacterRepository $characterRepository,
        private StructureNotificationRelay $relay,
        private StructureTimerReminder $timerReminder,
        private SyncTracker $syncTracker,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(CheckStructureNotifications $message): void
    {
        $this->syncTracker->start(self::SYNC_KEY);

        try {
            $report = new StructureNotificationRelayReport();
            foreach ($this->usersOf($this->characterRepository->findActiveWithValidTokens()) as $user) {
                $report = $report->merge($this->relay->relayUser($user));
            }

            $summary = $this->summarize($report, $this->timerReminder->sendDue(), $this->timerReminder->purgeExited());
            $this->logger->info('Structure notifications relayed', ['summary' => $summary]);
            $this->syncTracker->complete(self::SYNC_KEY, $summary);
        } catch (\Throwable $failure) {
            $this->syncTracker->fail(self::SYNC_KEY, $failure->getMessage());

            throw $failure;
        }
    }

    /**
     * @param array<Character> $characters
     *
     * @return list<User>
     */
    private function usersOf(array $characters): array
    {
        $usersByObjectId = [];
        foreach ($characters as $character) {
            $user = $character->getUser();
            if ($user !== null) {
                $usersByObjectId[spl_object_id($user)] = $user;
            }
        }

        return array_values($usersByObjectId);
    }

    private function summarize(StructureNotificationRelayReport $report, int $remindersSent, int $timersPurged): string
    {
        return \sprintf(
            '%d relayed, %d duplicates, %d stale, %d unknown types, %d unreadable, %d characters (%d failed), %d timers recorded, %d timer reminders sent, %d exited timers purged',
            $report->relayed,
            $report->duplicates,
            $report->stale,
            $report->ignoredUnknownType,
            $report->unreadable,
            $report->characters,
            $report->failedCharacters,
            $report->timers,
            $remindersSent,
            $timersPurged,
        );
    }
}
