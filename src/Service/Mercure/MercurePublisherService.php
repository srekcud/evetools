<?php

declare(strict_types=1);

namespace App\Service\Mercure;

use App\Enum\AdminHealthScope;
use App\Event\GroupProjectEventPublished;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Mercure\Update;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class MercurePublisherService
{
    public const string ADMIN_HEALTH_TOPIC = '/admin/health';
    private const string INTEL_RELAY_TOPIC_FORMAT = '/corp/%d/intel';
    private const string STRUCTURE_TIMERS_TOPIC_FORMAT = '/corp/%d/structure-timers';

    public function __construct(
        private HubInterface $hub,
        private LoggerInterface $logger,
        private ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /**
     * Publish a sync progress update for a specific user.
     *
     * @param string      $userId   The user ID (UUID)
     * @param string      $syncType The type of sync (e.g., 'character-assets', 'corporation-assets', 'ansiblex')
     * @param string      $status   The status: 'started', 'in_progress', 'completed', 'error'
     * @param int|null    $progress The progress percentage (0-100)
     * @param string|null $message  A human-readable message describing the current step
     * @param array<string, mixed>|null  $data     Additional data to include in the update
     */
    public function publishSyncProgress(
        string $userId,
        string $syncType,
        string $status,
        ?int $progress = null,
        ?string $message = null,
        ?array $data = null,
    ): void {
        $topic = sprintf('/user/%s/sync/%s', $userId, $syncType);

        $payload = [
            'syncType' => $syncType,
            'status' => $status,
            'progress' => $progress,
            'message' => $message,
            'data' => $data,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $update = new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            );

            $this->hub->publish($update);

            $this->logger->debug('Mercure update published', [
                'topic' => $topic,
                'status' => $status,
                'progress' => $progress,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish Mercure update', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publish a sync started event.
     */
    /** @param array<string, mixed>|null $data */
    public function syncStarted(string $userId, string $syncType, ?string $message = null, ?array $data = null): void
    {
        $this->publishSyncProgress($userId, $syncType, 'started', 0, $message ?? 'Starting...', $data);
    }

    /**
     * Publish a sync progress event.
     */
    /** @param array<string, mixed>|null $data */
    public function syncProgress(string $userId, string $syncType, int $progress, string $message, ?array $data = null): void
    {
        $this->publishSyncProgress($userId, $syncType, 'in_progress', $progress, $message, $data);
    }

    /**
     * Publish a sync completed event.
     */
    /** @param array<string, mixed>|null $data */
    public function syncCompleted(string $userId, string $syncType, ?string $message = null, ?array $data = null): void
    {
        $this->publishSyncProgress($userId, $syncType, 'completed', 100, $message ?? 'Done', $data);
    }

    /**
     * Publish a sync error event.
     */
    /** @param array<string, mixed>|null $data */
    public function syncError(string $userId, string $syncType, string $errorMessage, ?array $data = null): void
    {
        $this->publishSyncProgress($userId, $syncType, 'error', null, $errorMessage, $data);
    }

    /**
     * Publish an alert for a specific user.
     */
    /** @param array<string, mixed> $data */
    public function publishAlert(string $userId, string $alertType, array $data): void
    {
        $topic = sprintf('/user/%s/alerts/%s', $userId, $alertType);

        $payload = [
            'alertType' => $alertType,
            'data' => $data,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $update = new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            );

            $this->hub->publish($update);

            $this->logger->debug('Alert published', [
                'topic' => $topic,
                'alertType' => $alertType,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish alert', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function publishStructureTimersChanged(int $corporationId): void
    {
        $topic = sprintf(self::STRUCTURE_TIMERS_TOPIC_FORMAT, $corporationId);

        $payload = [
            'structureTimers' => true,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $this->hub->publish(new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            ));
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish structure timers change', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param list<array<string, mixed>> $reports
     */
    public function publishIntelRelay(int $corporationId, array $reports): void
    {
        $topic = sprintf(self::INTEL_RELAY_TOPIC_FORMAT, $corporationId);

        $payload = [
            'intelRelay' => true,
            'reports' => $reports,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $this->hub->publish(new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            ));
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish intel relay', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publish a notification to a user's notification topic.
     */
    /** @param array<string, mixed> $notificationData */
    public function publishNotification(string $userId, array $notificationData): void
    {
        $topic = sprintf('/user/%s/notifications', $userId);

        $payload = [
            'type' => 'notification',
            'notification' => $notificationData,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $update = new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            );

            $this->hub->publish($update);

            $this->logger->debug('Notification published', [
                'topic' => $topic,
                'category' => $notificationData['category'] ?? 'unknown',
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish notification', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publish a group industry project event.
     *
     * Expected actions: member_joined, member_left, contribution_submitted,
     * contribution_approved, contribution_rejected, sale_recorded,
     * status_changed, container_verified
     *
     * @param array<string, mixed> $data
     */
    public function publishGroupProjectEvent(
        string $projectId,
        string $action,
        array $data = [],
    ): void {
        $occurredAt = new \DateTimeImmutable();

        $this->dispatchGroupProjectEvent(new GroupProjectEventPublished($projectId, $action, $data, $occurredAt));

        $this->publishGroupProjectUpdate($projectId, $action, $data, $occurredAt);
    }

    /**
     * @param list<array<string, mixed>> $activities
     * @param array<string, mixed> $summary
     */
    public function publishGroupProjectEvents(
        string $projectId,
        string $action,
        array $activities,
        array $summary = [],
    ): void {
        if ($activities === []) {
            return;
        }

        $occurredAt = new \DateTimeImmutable();
        foreach ($activities as $activity) {
            $this->dispatchGroupProjectEvent(new GroupProjectEventPublished($projectId, $action, $activity, $occurredAt));
        }

        $this->publishGroupProjectUpdate($projectId, $action, $summary, $occurredAt);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function publishGroupProjectUpdate(string $projectId, string $action, array $data, \DateTimeImmutable $occurredAt): void
    {
        $topic = sprintf('/group-project/%s/events', $projectId);
        $payload = [
            'action' => $action,
            'projectId' => $projectId,
            'data' => $data,
            'timestamp' => $occurredAt->format(\DateTimeInterface::ATOM),
        ];

        try {
            $update = new Update(
                $topic,
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                private: true,
            );

            $this->hub->publish($update);

            $this->logger->debug('Group project event published', [
                'topic' => $topic,
                'action' => $action,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish Group Industry Mercure update', [
                'projectId' => $projectId,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function dispatchGroupProjectEvent(GroupProjectEventPublished $event): void
    {
        try {
            $this->eventDispatcher?->dispatch($event);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to record Group Industry project activity', [
                'projectId' => $event->projectId,
                'action' => $event->action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param list<string> $userIds
     * @param array<string, mixed> $data
     */
    public function publishMiningOperationEvent(array $userIds, string $operationId, string $action, array $data = []): void
    {
        $payload = json_encode([
            'action' => $action,
            'operationId' => $operationId,
            'data' => $data,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

        foreach (array_unique($userIds) as $userId) {
            try {
                $this->hub->publish(new Update(sprintf('/user/%s/mining-operations', $userId), $payload, private: true));
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to publish mining operation Mercure update', [
                    'operationId' => $operationId,
                    'action' => $action,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Publish an escalation event to group topics (corp/alliance).
     */
    /**
     * @param array<string, mixed> $escalationData
     */
    public function publishEscalationEvent(
        string $action,
        array $escalationData,
        ?int $corporationId,
        ?int $allianceId,
        string $visibility,
    ): void {
        $topics = [];
        if ($visibility === 'corp' && $corporationId !== null) {
            $topics[] = sprintf('/corp/%d/escalations', $corporationId);
        } elseif ($visibility === 'alliance' && $allianceId !== null) {
            $topics[] = sprintf('/alliance/%d/escalations', $allianceId);
        } elseif ($visibility === 'public') {
            $topics[] = '/public/escalations';
        }

        if (empty($topics)) {
            return;
        }

        $payload = [
            'action' => $action,
            'escalation' => $escalationData,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            foreach ($topics as $topic) {
                $update = new Update(
                    $topic,
                    json_encode($payload, JSON_THROW_ON_ERROR),
                    private: $visibility !== 'public',
                );
                $this->hub->publish($update);
            }

            $this->logger->debug('Escalation event published', [
                'action' => $action,
                'topics' => $topics,
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish escalation event', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function publishAdminHealth(AdminHealthScope $scope): void
    {
        $payload = [
            'adminHealth' => $scope->value,
            'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];

        try {
            $this->hub->publish(new Update(
                self::ADMIN_HEALTH_TOPIC,
                json_encode($payload, JSON_THROW_ON_ERROR),
                private: true,
            ));
        } catch (\Throwable $e) {
            $this->logger->warning('Failed to publish admin health update', [
                'scope' => $scope->value,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** @return list<string> */
    public static function getAdminTopics(): array
    {
        return [self::ADMIN_HEALTH_TOPIC];
    }

    /**
     * Get the list of sync topics for a user.
     * Used for generating subscriber JWT tokens.
     */
    /** @return list<string> */
    public static function getTopicsForUser(string $userId): array
    {
        return [
            sprintf('/user/%s/sync/character-assets', $userId),
            sprintf('/user/%s/sync/corporation-assets', $userId),
            sprintf('/user/%s/sync/ansiblex', $userId),
            sprintf('/user/%s/sync/industry-jobs', $userId),
            sprintf('/user/%s/sync/industry-job-completed', $userId),
            sprintf('/user/%s/sync/industry-project', $userId),
            sprintf('/user/%s/sync/pve', $userId),
            sprintf('/user/%s/sync/mining', $userId),
            sprintf('/user/%s/sync/corporation-mining-extractions', $userId),
            sprintf('/user/%s/sync/wallet-transactions', $userId),
            sprintf('/user/%s/sync/wallet-journal', $userId),
            sprintf('/user/%s/sync/market-structure', $userId),
            sprintf('/user/%s/sync/planetary', $userId),
            sprintf('/user/%s/sync/admin-sync', $userId),
            sprintf('/user/%s/sync/mining-operation-snapshot', $userId),
            sprintf('/user/%s/sync/moon-tax', $userId),
            sprintf('/user/%s/sync/blueprints', $userId),
            sprintf('/user/%s/sync/character-orders', $userId),
            sprintf('/user/%s/alerts/planetary-expiry', $userId),
            sprintf('/user/%s/alerts/market-price', $userId),
            sprintf('/user/%s/notifications', $userId),
            sprintf('/user/%s/mining-operations', $userId),
        ];
    }

    /**
     * Get group topics for a user (corp/alliance escalations + group industry projects).
     * Shared updates are private (except /public/escalations); subscribers are authorized by their JWT.
     *
     * @param string[] $groupProjectIds UUIDs of group industry projects the user is a member of
     * @return list<string>
     */
    public static function getGroupTopics(?int $corporationId, ?int $allianceId, array $groupProjectIds = []): array
    {
        $topics = ['/public/escalations'];

        if ($corporationId !== null) {
            $topics[] = sprintf('/corp/%d/escalations', $corporationId);
            $topics[] = sprintf(self::INTEL_RELAY_TOPIC_FORMAT, $corporationId);
            $topics[] = sprintf(self::STRUCTURE_TIMERS_TOPIC_FORMAT, $corporationId);
        }
        if ($allianceId !== null) {
            $topics[] = sprintf('/alliance/%d/escalations', $allianceId);
        }

        foreach ($groupProjectIds as $projectId) {
            $topics[] = sprintf('/group-project/%s/events', $projectId);
        }

        return $topics;
    }

    /**
     * @param list<string> $groupTopics
     */
    public static function getSubscriberGrant(string $userId, array $groupTopics): Grant
    {
        return new Grant([Grant::ACTION_SUBSCRIBE], [
            'urlpattern' => [sprintf('/user/%s/*', $userId)],
            'exact' => $groupTopics,
        ]);
    }
}
