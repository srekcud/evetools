<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Mercure;

use App\Enum\AdminHealthScope;
use App\Service\Mercure\MercurePublisherService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[CoversClass(MercurePublisherService::class)]
class MercurePublisherServiceTest extends TestCase
{
    private HubInterface&MockObject $hub;
    private LoggerInterface&MockObject $logger;
    private MercurePublisherService $service;

    protected function setUp(): void
    {
        $this->hub = $this->createMock(HubInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->service = new MercurePublisherService(
            $this->hub,
            $this->logger,
        );
    }

    // ===========================================
    // publishSyncProgress() tests
    // ===========================================

    public function testPublishSyncProgressPublishesUpdateWithCorrectTopicAndPayload(): void
    {
        $userId = 'abc-123';
        $syncType = 'character-assets';

        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($userId, $syncType): bool {
                $expectedTopic = sprintf('/user/%s/sync/%s', $userId, $syncType);
                $topics = $update->getTopics();
                if ($topics[0] !== $expectedTopic) {
                    return false;
                }

                $payload = json_decode($update->getData(), true);
                if ($payload['syncType'] !== $syncType) {
                    return false;
                }
                if ($payload['status'] !== 'in_progress') {
                    return false;
                }
                if ($payload['progress'] !== 50) {
                    return false;
                }
                if ($payload['message'] !== 'Halfway there') {
                    return false;
                }
                if (!isset($payload['timestamp'])) {
                    return false;
                }

                return $update->isPrivate();
            }));

        $this->service->publishSyncProgress($userId, $syncType, 'in_progress', 50, 'Halfway there');
    }

    public function testPublishSyncProgressIncludesAdditionalData(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['data'] === ['count' => 42, 'label' => 'items'];
            }));

        $this->service->publishSyncProgress(
            'user-1',
            'industry-jobs',
            'in_progress',
            75,
            'Processing',
            ['count' => 42, 'label' => 'items'],
        );
    }

    public function testPublishSyncProgressSetsNullForOptionalFields(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['progress'] === null
                    && $payload['message'] === null
                    && $payload['data'] === null;
            }));

        $this->service->publishSyncProgress('user-1', 'pve', 'started');
    }

    public function testPublishSyncProgressLogsDebugOnSuccess(): void
    {
        $this->hub->method('publish');

        $this->logger
            ->expects($this->once())
            ->method('debug')
            ->with('Mercure update published', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u1/sync/mining'
                    && $context['status'] === 'completed'
                    && $context['progress'] === 100;
            }));

        $this->service->publishSyncProgress('u1', 'mining', 'completed', 100);
    }

    public function testPublishSyncProgressCatchesExceptionAndLogsWarning(): void
    {
        $this->hub
            ->method('publish')
            ->willThrowException(new \RuntimeException('Connection refused'));

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with('Failed to publish Mercure update', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u1/sync/pve'
                    && $context['error'] === 'Connection refused';
            }));

        // Must not throw
        $this->service->publishSyncProgress('u1', 'pve', 'started', 0, 'Go');
    }

    // ===========================================
    // syncStarted() tests
    // ===========================================

    public function testSyncStartedPublishesWithStartedStatusAndZeroProgress(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['status'] === 'started'
                    && $payload['progress'] === 0
                    && $payload['message'] === 'Starting...';
            }));

        $this->service->syncStarted('user-1', 'character-assets');
    }

    public function testSyncStartedUsesCustomMessageWhenProvided(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['message'] === 'Fetching assets from ESI';
            }));

        $this->service->syncStarted('user-1', 'character-assets', 'Fetching assets from ESI');
    }

    // ===========================================
    // syncProgress() tests
    // ===========================================

    public function testSyncProgressPublishesWithInProgressStatus(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['status'] === 'in_progress'
                    && $payload['progress'] === 60
                    && $payload['message'] === 'Processing page 3/5';
            }));

        $this->service->syncProgress('user-1', 'corporation-assets', 60, 'Processing page 3/5');
    }

    public function testSyncProgressForwardsAdditionalData(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['data'] === ['page' => 3, 'total' => 5];
            }));

        $this->service->syncProgress('user-1', 'market-structure', 60, 'Page 3', ['page' => 3, 'total' => 5]);
    }

    // ===========================================
    // syncCompleted() tests
    // ===========================================

    public function testSyncCompletedPublishesWithCompletedStatusAndFullProgress(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['status'] === 'completed'
                    && $payload['progress'] === 100
                    && $payload['message'] === 'Done';
            }));

        $this->service->syncCompleted('user-1', 'industry-jobs');
    }

    public function testSyncCompletedUsesCustomMessageAndData(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['message'] === 'Synced 150 jobs'
                    && $payload['data'] === ['jobCount' => 150];
            }));

        $this->service->syncCompleted('user-1', 'industry-jobs', 'Synced 150 jobs', ['jobCount' => 150]);
    }

    // ===========================================
    // syncError() tests
    // ===========================================

    public function testSyncErrorPublishesWithErrorStatusAndNullProgress(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                $payload = json_decode($update->getData(), true);

                return $payload['status'] === 'error'
                    && $payload['progress'] === null
                    && $payload['message'] === 'ESI returned 502';
            }));

        $this->service->syncError('user-1', 'ansiblex', 'ESI returned 502');
    }

    // ===========================================
    // publishAlert() tests
    // ===========================================

    public function testPublishAlertPublishesOnCorrectAlertTopic(): void
    {
        // Use integer values to avoid float-to-int coercion through JSON round-trip
        $alertData = ['typeId' => 34, 'currentPrice' => 450, 'threshold' => 500];

        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($alertData): bool {
                $topics = $update->getTopics();
                if ($topics[0] !== '/user/u42/alerts/market-price') {
                    return false;
                }

                $payload = json_decode($update->getData(), true);

                return $payload['alertType'] === 'market-price'
                    && $payload['data'] === $alertData
                    && isset($payload['timestamp'])
                    && $update->isPrivate();
            }));

        $this->logger
            ->expects($this->once())
            ->method('debug')
            ->with('Alert published', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u42/alerts/market-price'
                    && $context['alertType'] === 'market-price';
            }));

        $this->service->publishAlert('u42', 'market-price', $alertData);
    }

    public function testPublishAlertCatchesExceptionAndLogsWarning(): void
    {
        $this->hub
            ->method('publish')
            ->willThrowException(new \RuntimeException('Timeout'));

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with('Failed to publish alert', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u1/alerts/planetary-expiry'
                    && $context['error'] === 'Timeout';
            }));

        $this->service->publishAlert('u1', 'planetary-expiry', ['colonyId' => 99]);
    }

    // ===========================================
    // publishNotification() tests
    // ===========================================

    public function testPublishNotificationPublishesOnNotificationTopic(): void
    {
        $notifData = ['category' => 'industry', 'title' => 'Job completed', 'body' => 'Rifter x10'];

        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($notifData): bool {
                $topics = $update->getTopics();
                if ($topics[0] !== '/user/u7/notifications') {
                    return false;
                }

                $payload = json_decode($update->getData(), true);

                return $payload['type'] === 'notification'
                    && $payload['notification'] === $notifData
                    && isset($payload['timestamp'])
                    && $update->isPrivate();
            }));

        $this->logger
            ->expects($this->once())
            ->method('debug')
            ->with('Notification published', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u7/notifications'
                    && $context['category'] === 'industry';
            }));

        $this->service->publishNotification('u7', $notifData);
    }

    public function testPublishNotificationLogsCategoryAsUnknownWhenMissing(): void
    {
        $this->hub->method('publish');

        $this->logger
            ->expects($this->once())
            ->method('debug')
            ->with('Notification published', $this->callback(function (array $context): bool {
                return $context['category'] === 'unknown';
            }));

        $this->service->publishNotification('u7', ['title' => 'Test']);
    }

    public function testPublishNotificationCatchesExceptionAndLogsWarning(): void
    {
        $this->hub
            ->method('publish')
            ->willThrowException(new \RuntimeException('Connection lost'));

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with('Failed to publish notification', $this->callback(function (array $context): bool {
                return $context['topic'] === '/user/u1/notifications'
                    && $context['error'] === 'Connection lost';
            }));

        $this->service->publishNotification('u1', ['title' => 'Test']);
    }

    // ===========================================
    // publishGroupProjectEvent() tests
    // ===========================================

    public function testPublishGroupProjectEventIsPrivateSoOnlyAuthorizedSubscribersReceiveIt(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishGroupProjectEvent('project-uuid-1', 'contribution_approved', ['contributionId' => 'c-1']);

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/group-project/project-uuid-1/events'], $publishedUpdates[0]->getTopics());
        $payload = json_decode($publishedUpdates[0]->getData(), true);
        $this->assertSame('contribution_approved', $payload['action']);
        $this->assertSame(['contributionId' => 'c-1'], $payload['data']);
        $this->assertTrue($publishedUpdates[0]->isPrivate());
    }

    public function testPublishGroupProjectEventNamesItsProjectInThePayload(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishGroupProjectEvent('0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1', 'sale_recorded', ['saleId' => 's-7']);

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/group-project/0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1/events'], $publishedUpdates[0]->getTopics());
        $this->assertTrue($publishedUpdates[0]->isPrivate());
        $payload = json_decode($publishedUpdates[0]->getData(), true);
        $payloadKeys = array_keys($payload);
        sort($payloadKeys);
        $this->assertSame(['action', 'data', 'projectId', 'timestamp'], $payloadKeys);
        $this->assertSame('sale_recorded', $payload['action']);
        $this->assertSame('0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1', $payload['projectId']);
        $this->assertSame(['saleId' => 's-7'], $payload['data']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $payload['timestamp']));
    }

    // ===========================================
    // publishEscalationEvent() tests
    // ===========================================

    public function testPublishEscalationEventPublishesCorpTopic(): void
    {
        $escalationData = ['id' => 'esc-1', 'system' => 'Jita'];

        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) use ($escalationData): bool {
                $topics = $update->getTopics();
                if ($topics[0] !== '/corp/98000001/escalations') {
                    return false;
                }

                $payload = json_decode($update->getData(), true);

                return $payload['action'] === 'created'
                    && $payload['escalation'] === $escalationData
                    && isset($payload['timestamp']);
            }));

        $this->service->publishEscalationEvent('created', $escalationData, 98000001, null, 'corp');
    }

    public function testPublishEscalationEventPublishesAllianceTopic(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                return $update->getTopics()[0] === '/alliance/99000001/escalations';
            }));

        $this->service->publishEscalationEvent('updated', ['id' => 'esc-2'], null, 99000001, 'alliance');
    }

    public function testPublishEscalationEventPublishesPublicTopic(): void
    {
        $this->hub
            ->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update): bool {
                return $update->getTopics()[0] === '/public/escalations';
            }));

        $this->service->publishEscalationEvent('deleted', ['id' => 'esc-3'], null, null, 'public');
    }

    // Shared updates are private: only subscribers authorized by their JWT
    // (corp/alliance members, approved group project members) receive them.

    public function testPublishEscalationEventToCorpIsPrivateSoOnlyAuthorizedSubscribersReceiveIt(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishEscalationEvent('created', ['id' => 'esc-1'], 98000001, 99000001, 'corp');

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/corp/98000001/escalations'], $publishedUpdates[0]->getTopics());
        $this->assertTrue($publishedUpdates[0]->isPrivate());
    }

    public function testPublishEscalationEventToAllianceIsPrivateSoOnlyAuthorizedSubscribersReceiveIt(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishEscalationEvent('updated', ['id' => 'esc-2'], 98000001, 99000001, 'alliance');

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/alliance/99000001/escalations'], $publishedUpdates[0]->getTopics());
        $this->assertTrue($publishedUpdates[0]->isPrivate());
    }

    public function testPublishEscalationEventWithPublicVisibilityStaysPublic(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishEscalationEvent('deleted', ['id' => 'esc-3'], 98000001, 99000001, 'public');

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/public/escalations'], $publishedUpdates[0]->getTopics());
        $this->assertFalse($publishedUpdates[0]->isPrivate());
    }

    public function testPublishEscalationEventDoesNothingWhenCorpVisibilityButNoCorporationId(): void
    {
        $this->hub->expects($this->never())->method('publish');

        $this->service->publishEscalationEvent('created', ['id' => 'esc-4'], null, null, 'corp');
    }

    public function testPublishEscalationEventDoesNothingWhenAllianceVisibilityButNoAllianceId(): void
    {
        $this->hub->expects($this->never())->method('publish');

        $this->service->publishEscalationEvent('created', ['id' => 'esc-5'], 98000001, null, 'alliance');
    }

    public function testPublishEscalationEventDoesNothingForUnknownVisibility(): void
    {
        $this->hub->expects($this->never())->method('publish');

        $this->service->publishEscalationEvent('created', ['id' => 'esc-6'], 98000001, 99000001, 'private');
    }

    public function testPublishEscalationEventCatchesExceptionAndLogsWarning(): void
    {
        $this->hub
            ->method('publish')
            ->willThrowException(new \RuntimeException('Hub down'));

        $this->logger
            ->expects($this->once())
            ->method('warning')
            ->with('Failed to publish escalation event', $this->callback(function (array $context): bool {
                return $context['error'] === 'Hub down';
            }));

        $this->service->publishEscalationEvent('created', ['id' => 'esc-7'], 98000001, null, 'corp');
    }

    // ===========================================
    // getTopicsForUser() tests
    // ===========================================

    public function testGetTopicsForUserReturnsAllExpectedTopics(): void
    {
        $userId = 'user-uuid-123';
        $topics = MercurePublisherService::getTopicsForUser($userId);

        $expectedTopics = [
            '/user/user-uuid-123/sync/character-assets',
            '/user/user-uuid-123/sync/corporation-assets',
            '/user/user-uuid-123/sync/ansiblex',
            '/user/user-uuid-123/sync/industry-jobs',
            '/user/user-uuid-123/sync/industry-job-completed',
            '/user/user-uuid-123/sync/industry-project',
            '/user/user-uuid-123/sync/pve',
            '/user/user-uuid-123/sync/mining',
            '/user/user-uuid-123/sync/corporation-mining-extractions',
            '/user/user-uuid-123/sync/wallet-transactions',
            '/user/user-uuid-123/sync/wallet-journal',
            '/user/user-uuid-123/sync/market-structure',
            '/user/user-uuid-123/sync/planetary',
            '/user/user-uuid-123/sync/admin-sync',
            '/user/user-uuid-123/sync/mining-operation-snapshot',
            '/user/user-uuid-123/sync/moon-tax',
            '/user/user-uuid-123/sync/blueprints',
            '/user/user-uuid-123/sync/character-orders',
            '/user/user-uuid-123/alerts/planetary-expiry',
            '/user/user-uuid-123/alerts/market-price',
            '/user/user-uuid-123/notifications',
            '/user/user-uuid-123/mining-operations',
        ];

        $this->assertSame($expectedTopics, $topics);
    }

    public function testGetTopicsForUserReturnsCorrectCount(): void
    {
        $topics = MercurePublisherService::getTopicsForUser('any-user');

        $this->assertCount(22, $topics);
    }

    #[Group('issue-262')]
    public function testGetTopicsForUserGrantsTheMiningOperationsTopicOfTheUser(): void
    {
        $this->assertContains('/user/user-uuid-123/mining-operations', MercurePublisherService::getTopicsForUser('user-uuid-123'));
    }

    #[Group('issue-273')]
    public function testGetTopicsForUserGrantsTheMoonTaxSyncTopicOfTheUser(): void
    {
        $this->assertContains('/user/user-uuid-123/sync/moon-tax', MercurePublisherService::getTopicsForUser('user-uuid-123'));
    }

    #[Group('issue-263')]
    public function testGetTopicsForUserGrantsTheMiningOperationSnapshotTopicOfTheUser(): void
    {
        $this->assertContains('/user/user-uuid-123/sync/mining-operation-snapshot', MercurePublisherService::getTopicsForUser('user-uuid-123'));
    }

    #[Group('issue-263')]
    public function testSyncStartedAndSyncErrorCarryTheGivenData(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();
        $snapshotData = ['operationId' => 'operation-o', 'characterName' => 'Brann II', 'kind' => 'start', 'settled' => 0, 'total' => 4];

        $this->service->syncStarted('user-brann', 'mining-operation-snapshot', 'Reading the mining ledger', $snapshotData);
        $this->service->syncError('user-brann', 'mining-operation-snapshot', 'Brann II needs reconnecting', ['status' => 'reconnect_required'] + $snapshotData);

        $this->assertSame(
            [
                ['/user/user-brann/sync/mining-operation-snapshot', 'started', $snapshotData],
                ['/user/user-brann/sync/mining-operation-snapshot', 'error', ['status' => 'reconnect_required'] + $snapshotData],
            ],
            array_map(static function (Update $update): array {
                $payload = json_decode($update->getData(), true);

                return [$update->getTopics()[0], $payload['status'], $payload['data']];
            }, $publishedUpdates->getArrayCopy()),
        );
    }

    #[Group('issue-262')]
    public function testPublishMiningOperationEventSendsOnePrivateMessagePerUserTopic(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishMiningOperationEvent(
            ['user-aria', 'user-brann', 'user-cyra'],
            '4d2f8a61-3b7c-4e95-a0d8-6c1e9f2b7a53',
            'member_joined',
            ['memberId' => 'member-cyra', 'status' => 'pending'],
        );

        $this->assertSame(
            [['/user/user-aria/mining-operations'], ['/user/user-brann/mining-operations'], ['/user/user-cyra/mining-operations']],
            array_map(static fn (Update $update): array => $update->getTopics(), $publishedUpdates->getArrayCopy()),
        );
        foreach ($publishedUpdates as $update) {
            $this->assertTrue($update->isPrivate());
            $payload = json_decode($update->getData(), true);
            $payloadKeys = array_keys($payload);
            sort($payloadKeys);
            $this->assertSame(['action', 'data', 'operationId', 'timestamp'], $payloadKeys);
            $this->assertSame('member_joined', $payload['action']);
            $this->assertSame('4d2f8a61-3b7c-4e95-a0d8-6c1e9f2b7a53', $payload['operationId']);
            $this->assertSame(['memberId' => 'member-cyra', 'status' => 'pending'], $payload['data']);
            $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $payload['timestamp']));
        }
    }

    #[Group('issue-262')]
    public function testPublishMiningOperationEventSendsASingleMessageToAUserListedTwice(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishMiningOperationEvent(['user-aria', 'user-brann', 'user-aria'], 'operation-o', 'member_removed', ['memberId' => 'member-brann']);

        $this->assertSame(
            [['/user/user-aria/mining-operations'], ['/user/user-brann/mining-operations']],
            array_map(static fn (Update $update): array => $update->getTopics(), $publishedUpdates->getArrayCopy()),
        );
    }

    #[Group('issue-262')]
    public function testPublishMiningOperationEventLogsAWarningWhenTheHubIsDown(): void
    {
        $this->hub->method('publish')->willThrowException(new \RuntimeException('Hub down'));

        $this->logger
            ->expects($this->atLeastOnce())
            ->method('warning')
            ->with($this->isString(), $this->callback(static fn (array $context): bool => $context['operationId'] === 'operation-o'
                && $context['action'] === 'join_code_renewed'
                && $context['error'] === 'Hub down'));

        $this->service->publishMiningOperationEvent(['user-aria'], 'operation-o', 'join_code_renewed', []);
    }

    /**
     * Issue #80: the public contracts sync is global and reports to the admin who triggered it
     * through admin-sync (SyncTracker). Nothing publishes on a dedicated topic, so none is granted.
     */
    public function testGetTopicsForUserNoLongerGrantsTheDeadPublicContractsTopic(): void
    {
        $topics = MercurePublisherService::getTopicsForUser('user-uuid-123');

        $this->assertNotContains('/user/user-uuid-123/sync/public-contracts', $topics);
        $this->assertContains('/user/user-uuid-123/sync/admin-sync', $topics);
    }

    // ===========================================
    // getGroupTopics() tests
    // ===========================================

    public function testGetGroupTopicsAlwaysIncludesPublicEscalations(): void
    {
        $topics = MercurePublisherService::getGroupTopics(null, null);

        $this->assertSame(['/public/escalations'], $topics);
    }

    #[Group('issue-1670')]
    public function testGetGroupTopicsIncludesCorpTopicWhenCorporationIdProvided(): void
    {
        $topics = MercurePublisherService::getGroupTopics(98000001, null);

        $this->assertSame([
            '/public/escalations',
            '/corp/98000001/escalations',
            '/corp/98000001/intel',
            '/corp/98000001/structure-timers',
        ], $topics);
    }

    public function testGetGroupTopicsIncludesAllianceTopicWhenAllianceIdProvided(): void
    {
        $topics = MercurePublisherService::getGroupTopics(null, 99000001);

        $this->assertContains('/public/escalations', $topics);
        $this->assertContains('/alliance/99000001/escalations', $topics);
        $this->assertCount(2, $topics);
    }

    #[Group('issue-1670')]
    public function testGetGroupTopicsGrantsOwnCorpAllianceAndApprovedGroupProjectTopicsOnly(): void
    {
        $topics = MercurePublisherService::getGroupTopics(98000001, 99000001, ['project-uuid-1', 'project-uuid-2']);

        $this->assertSame([
            '/public/escalations',
            '/corp/98000001/escalations',
            '/corp/98000001/intel',
            '/corp/98000001/structure-timers',
            '/alliance/99000001/escalations',
            '/group-project/project-uuid-1/events',
            '/group-project/project-uuid-2/events',
        ], $topics);
        $this->assertNotContains('/corp/98000002/escalations', $topics);
        $this->assertNotContains('/corp/98000002/intel', $topics);
        $this->assertNotContains('/corp/98000002/structure-timers', $topics);
        $this->assertNotContains('/alliance/99000002/escalations', $topics);
    }

    #[Group('issue-1670')]
    public function testGetGroupTopicsIncludesBothCorpAndAllianceTopics(): void
    {
        $topics = MercurePublisherService::getGroupTopics(98000001, 99000001);

        $this->assertSame([
            '/public/escalations',
            '/corp/98000001/escalations',
            '/corp/98000001/intel',
            '/corp/98000001/structure-timers',
            '/alliance/99000001/escalations',
        ], $topics);
    }

    #[Group('issue-1670')]
    public function testGetGroupTopicsGrantsNoIntelTopicWithoutACorporation(): void
    {
        $topics = MercurePublisherService::getGroupTopics(null, 99000001);

        $this->assertSame(['/public/escalations', '/alliance/99000001/escalations'], $topics);
    }

    #[Group('issue-2212')]
    public function testPublishStructureTimersChangedSendsAPrivateUpdateOnTheCorporationTimerTopicWithATimestamp(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishStructureTimersChanged(98000001);

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame(['/corp/98000001/structure-timers'], $publishedUpdates[0]->getTopics());
        $this->assertTrue($publishedUpdates[0]->isPrivate());
        $payload = json_decode($publishedUpdates[0]->getData(), true);
        $this->assertTrue($payload['structureTimers']);
        $this->assertArrayHasKey('timestamp', $payload);
    }

    #[Group('issue-1670')]
    public function testPublishIntelRelaySendsAPrivateUpdateOnTheCorporationIntelTopicWithTheReportsAndATimestamp(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();
        $reports = [
            ['solarSystemId' => 31685001, 'solarSystemName' => 'K7-MDS', 'status' => 'hostile', 'hostileCount' => 2, 'pilots' => ['Dras Okoye', 'Ilsa Verhoeven'], 'ships' => ['Loki'], 'channel' => 'aldarin.intel', 'at' => 1766577600000],
            ['solarSystemId' => 31685002, 'solarSystemName' => 'MJ-5F9', 'status' => 'clear', 'hostileCount' => null, 'pilots' => [], 'ships' => [], 'channel' => 'aldarin.intel', 'at' => 1766577660000],
        ];

        $this->service->publishIntelRelay(98000001, $reports);

        $this->assertCount(1, $publishedUpdates);
        $update = $publishedUpdates[0];
        $this->assertSame(['/corp/98000001/intel'], $update->getTopics());
        $this->assertTrue($update->isPrivate());
        $payload = json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['intelRelay', 'reports', 'timestamp'], array_keys($payload));
        $this->assertTrue($payload['intelRelay']);
        $this->assertSame($reports, $payload['reports']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $payload['timestamp']));
    }

    #[Group('issue-1670')]
    public function testPublishIntelRelayLogsAWarningWhenTheHubIsDownAndNeverRaises(): void
    {
        $this->hub->method('publish')->willThrowException(new \RuntimeException('Hub down'));

        $this->logger->expects($this->once())->method('warning');

        $this->service->publishIntelRelay(98000001, []);
    }

    #[Group('issue-813')]
    public function testPublishAdminHealthSendsAPrivateUpdateOnTheSharedAdminTopicWithTheScopeAndATimestamp(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishAdminHealth(AdminHealthScope::EsiErrorBudget);

        $this->assertCount(1, $publishedUpdates);
        $update = $publishedUpdates[0];
        $this->assertSame(['/admin/health'], $update->getTopics());
        $this->assertTrue($update->isPrivate());
        $payload = json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['adminHealth', 'timestamp'], array_keys($payload));
        $this->assertSame('esi-error-budget', $payload['adminHealth']);
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $payload['timestamp']));
    }

    #[Group('issue-813')]
    public function testPublishAdminHealthCarriesTheFailedMessagesScope(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishAdminHealth(AdminHealthScope::FailedMessages);

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame('failed-messages', json_decode($publishedUpdates[0]->getData(), true)['adminHealth']);
    }

    #[Group('issue-848')]
    public function testPublishAdminHealthCarriesTheSdeBuildScope(): void
    {
        $publishedUpdates = $this->capturePublishedUpdates();

        $this->service->publishAdminHealth(AdminHealthScope::SdeBuild);

        $this->assertCount(1, $publishedUpdates);
        $this->assertSame('sde-build', json_decode($publishedUpdates[0]->getData(), true)['adminHealth']);
    }

    #[Group('issue-813')]
    public function testPublishAdminHealthLogsAWarningWhenTheHubIsDownAndNeverRaises(): void
    {
        $this->hub->method('publish')->willThrowException(new \RuntimeException('Hub down'));

        $this->logger->expects($this->once())->method('warning');

        $this->service->publishAdminHealth(AdminHealthScope::FailedMessages);
    }

    #[Group('issue-813')]
    public function testTheAdminTopicsAreTheSharedAdminHealthTopicAlone(): void
    {
        $this->assertSame('/admin/health', MercurePublisherService::ADMIN_HEALTH_TOPIC);
        $this->assertSame(['/admin/health'], MercurePublisherService::getAdminTopics());
        $this->assertNotContains('/admin/health', MercurePublisherService::getTopicsForUser('user-uuid-123'));
    }

    /**
     * @return \ArrayObject<int, Update>
     */
    private function capturePublishedUpdates(): \ArrayObject
    {
        $publishedUpdates = new \ArrayObject();
        $this->hub
            ->method('publish')
            ->willReturnCallback(static function (Update $update) use ($publishedUpdates): string {
                $publishedUpdates[] = $update;

                return 'urn:uuid:published';
            });

        return $publishedUpdates;
    }
}
