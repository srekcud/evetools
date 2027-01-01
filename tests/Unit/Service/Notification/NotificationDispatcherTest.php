<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Notification;

use App\Entity\Notification;
use App\Entity\User;
use App\Entity\UserNotificationPreference;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\DiscordWebhookSender;
use App\Service\Notification\NotificationDispatcher;
use App\Service\Notification\WebPushService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(NotificationDispatcher::class)]
class NotificationDispatcherTest extends TestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private UserNotificationPreferenceRepository&Stub $preferenceRepository;
    private HubInterface&MockObject $hub;
    private WebPushService&MockObject $webPushService;
    private NotificationDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->preferenceRepository = $this->createStub(UserNotificationPreferenceRepository::class);
        $this->hub = $this->createMock(HubInterface::class);
        $this->webPushService = $this->createMock(WebPushService::class);

        $mercurePublisher = new MercurePublisherService($this->hub, new NullLogger());

        $this->dispatcher = new NotificationDispatcher(
            $this->entityManager,
            $this->preferenceRepository,
            $mercurePublisher,
            $this->webPushService,
            $this->createStub(DiscordWebhookSender::class),
            new NullLogger(),
        );
    }

    // ===========================================
    // dispatch — creates notification when enabled
    // ===========================================

    public function testCreatesNotificationWhenCategoryIsEnabled(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(true, false);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->entityManager->expects($this->once())->method('persist')
            ->with($this->isInstanceOf(Notification::class));
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_INFO,
            'Job completed',
            'Your manufacturing job has completed.',
        );
    }

    public function testCreatesNotificationWhenNoPreferenceExists(): void
    {
        $user = $this->createUserStub();

        // No preference = default enabled
        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn(null);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_INFO,
            'Job completed',
            'Your manufacturing job has completed.',
        );
    }

    #[Group('issue-848')]
    public function testSdeBuildCategoryNeedsNoPreferenceRowToBeDelivered(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);

        $this->entityManager->expects($this->once())->method('persist')
            ->with($this->callback(static fn (Notification $notification): bool => $notification->getCategory() === 'sde_build'));
        $this->entityManager->expects($this->once())->method('flush');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_SDE_BUILD,
            Notification::LEVEL_WARNING,
            'SDE build outdated',
            'CCP published SDE build 3693310.',
        );

        $this->assertSame('sde_build', Notification::CATEGORY_SDE_BUILD);
    }

    // ===========================================
    // dispatch — skips when disabled
    // ===========================================

    public function testSkipsNotificationWhenCategoryIsDisabled(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(false, false);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');
        $this->hub->expects($this->never())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_INFO,
            'Job completed',
            'Your manufacturing job has completed.',
        );
    }

    // ===========================================
    // dispatch — Mercure publish
    // ===========================================

    public function testMercurePublishIsCalledOnDispatch(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(true, false);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PRICE,
            Notification::LEVEL_WARNING,
            'Price alert',
            'Tritanium price dropped.',
        );
    }

    // ===========================================
    // dispatch — Web Push
    // ===========================================

    public function testWebPushIsCalledWhenPushEnabled(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(true, true);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->once())
            ->method('send')
            ->with(
                $this->equalTo($user),
                $this->isInstanceOf(Notification::class),
            );

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PLANETARY,
            Notification::LEVEL_WARNING,
            'Extractor expiring',
            'Your extractor heads will expire in 60 minutes.',
        );
    }

    public function testWebPushIsNotCalledWhenPushDisabled(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(true, false);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PLANETARY,
            Notification::LEVEL_WARNING,
            'Extractor expiring',
            'Your extractor heads will expire in 60 minutes.',
        );
    }

    public function testWebPushIsNotCalledWhenNoPreference(): void
    {
        $user = $this->createUserStub();

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn(null);

        // No preference means pushEnabled defaults to false
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_INFO,
            'Job done',
            'Test message.',
        );
    }

    // ===========================================
    // dispatch — Web Push failure is non-fatal
    // ===========================================

    public function testWebPushFailureDoesNotPreventNotification(): void
    {
        $user = $this->createUserStub();
        $preference = $this->createPreference(true, true);

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn($preference);

        $this->webPushService->expects($this->once())
            ->method('send')
            ->willThrowException(new \RuntimeException('Push failed'));

        // Notification should still be persisted and Mercure called
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');

        // Should not throw
        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_ESCALATION,
            Notification::LEVEL_WARNING,
            'Escalation expiring',
            'Your escalation is about to expire.',
        );
    }

    // ===========================================
    // dispatch — Discord webhook
    // ===========================================

    #[Group('issue-1392')]
    public function testPlanetaryNotificationIsSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);

        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->once())
            ->method('send')
            ->with($user, 'Launchpad empty', 'Your factory launchpad on Ishomilken IV is empty.');

        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PLANETARY,
            Notification::LEVEL_WARNING,
            'Launchpad empty',
            'Your factory launchpad on Ishomilken IV is empty.',
        );
    }

    #[Group('issue-2211')]
    public function testStructureAlertNotificationIsSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);

        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->once())
            ->method('send')
            ->with($user, 'Structure under attack', 'Astrahus in Jita');

        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_STRUCTURE_ALERT,
            Notification::LEVEL_CRITICAL,
            'Structure under attack',
            'Astrahus in Jita',
        );
    }

    #[Group('issue-2210')]
    public function testStructureFuelNotificationIsSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);

        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->once())
            ->method('send')
            ->with($user, 'Structure fuel low', 'Rock Hollow in NOL-M9 has 2.0 days of fuel left.');

        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_STRUCTURE_FUEL,
            Notification::LEVEL_WARNING,
            'Structure fuel low',
            'Rock Hollow in NOL-M9 has 2.0 days of fuel left.',
        );
    }

    #[Group('issue-2210')]
    public function testDisabledStructureFuelCategoryIsNotSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->createPreference(false, true));
        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->never())->method('send');

        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_STRUCTURE_FUEL,
            Notification::LEVEL_CRITICAL,
            'Structure out of fuel',
            'Rock Hollow in NOL-M9 is out of fuel.',
        );
    }

    #[Group('issue-1392')]
    #[Group('issue-2210')]
    public function testCategoriesOtherThanPlanetaryAndStructureFuelAreNeverSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);
        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->never())->method('send');
        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        foreach ([
            Notification::CATEGORY_INDUSTRY,
            Notification::CATEGORY_ESCALATION,
            Notification::CATEGORY_ESI,
            Notification::CATEGORY_PRICE,
            Notification::CATEGORY_MINING_OPERATION,
            Notification::CATEGORY_MOON_CHUNK,
        ] as $category) {
            $dispatcher->dispatch($user, $category, Notification::LEVEL_INFO, 'Title', 'Message');
        }
    }

    #[Group('issue-1392')]
    public function testDisabledPlanetaryCategoryIsNotSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->createPreference(false, true));
        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->never())->method('send');

        $dispatcher = $this->dispatcherWith($discordWebhookSender);

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PLANETARY,
            Notification::LEVEL_WARNING,
            'Launchpad empty',
            'Your factory launchpad is empty.',
        );
    }

    #[Group('issue-2208')]
    public function testIntelNotificationIsSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->createPreference(true, false));

        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->once())
            ->method('send')
            ->with($user, 'Hostile in K7-MDS', 'Reported in Fleet intel.');

        $this->dispatcherWith($discordWebhookSender)->dispatch(
            $user,
            Notification::CATEGORY_INTEL,
            Notification::LEVEL_WARNING,
            'Hostile in K7-MDS',
            'Reported in Fleet intel.',
        );
    }

    #[Group('issue-2208')]
    public function testDisabledIntelCategoryIsNotSentToTheDiscordWebhook(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->createPreference(false, true));

        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->never())->method('send');

        $this->dispatcherWith($discordWebhookSender)->dispatch(
            $user,
            Notification::CATEGORY_INTEL,
            Notification::LEVEL_WARNING,
            'Hostile in K7-MDS',
            'Reported in Fleet intel.',
        );
    }

    #[Group('issue-2208')]
    public function testIntelNotificationIsSentByWebPushWhenPushIsEnabled(): void
    {
        $user = $this->createUserStub();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->createPreference(true, true));
        $this->webPushService->expects($this->once())->method('send');

        $this->dispatcherWith($this->createStub(DiscordWebhookSender::class))->dispatch(
            $user,
            Notification::CATEGORY_INTEL,
            Notification::LEVEL_WARNING,
            'Hostile in K7-MDS',
            'Reported in Fleet intel.',
        );
    }

    #[Group('issue-1392')]
    public function testDiscordWebhookFailureDoesNotPreventNotificationAndIsLoggedWithoutTheUrl(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::fromString('0192a7c4-5e1f-7d3a-9b2c-4f6e8a1d3c57'));
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);
        $discordWebhookSender = $this->createMock(DiscordWebhookSender::class);
        $discordWebhookSender->expects($this->once())
            ->method('send')
            ->willThrowException(new \RuntimeException('Discord webhook answered HTTP 404'));
        $logger = new BufferingLogger();
        $dispatcher = $this->dispatcherWith($discordWebhookSender, $logger);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');
        $this->hub->expects($this->once())->method('publish');

        $dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PLANETARY,
            Notification::LEVEL_WARNING,
            'Launchpad empty',
            'Your factory launchpad is empty.',
        );

        $warnings = array_values(array_filter($logger->cleanLogs(), static fn (array $log): bool => $log[0] === 'warning'));
        self::assertCount(1, $warnings);
        self::assertSame('planetary', $warnings[0][2]['category']);
        self::assertSame('Discord webhook answered HTTP 404', $warnings[0][2]['error']);
        self::assertSame('0192a7c4-5e1f-7d3a-9b2c-4f6e8a1d3c57', $warnings[0][2]['userId']);
    }

    // ===========================================
    // dispatch — user without ID
    // ===========================================

    public function testSkipsWhenUserHasNoId(): void
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(null);

        $this->entityManager->expects($this->never())->method('persist');
        $this->hub->expects($this->never())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_INFO,
            'Test',
            'Test message.',
        );
    }

    // ===========================================
    // dispatch — with optional data and route
    // ===========================================

    public function testDispatchPassesDataAndRouteToNotification(): void
    {
        $user = $this->createUserStub();

        $this->preferenceRepository
            ->method('findByUserAndCategory')
            ->willReturn(null);

        $capturedNotification = null;
        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->callback(function (Notification $n) use (&$capturedNotification): bool {
                $capturedNotification = $n;
                return true;
            }));
        $this->hub->expects($this->once())->method('publish');
        $this->webPushService->expects($this->never())->method('send');

        $this->dispatcher->dispatch(
            $user,
            Notification::CATEGORY_PRICE,
            Notification::LEVEL_INFO,
            'Price alert',
            'Price changed',
            ['typeId' => 34, 'price' => 5.50],
            '/market/34',
        );

        $this->assertNotNull($capturedNotification);
        $this->assertSame(['typeId' => 34, 'price' => 5.50], $capturedNotification->getData());
        $this->assertSame('/market/34', $capturedNotification->getRoute());
    }

    // ===========================================
    // Helpers
    // ===========================================

    private function dispatcherWith(DiscordWebhookSender $discordWebhookSender, ?LoggerInterface $logger = null): NotificationDispatcher
    {
        return new NotificationDispatcher(
            $this->entityManager,
            $this->preferenceRepository,
            new MercurePublisherService($this->hub, new NullLogger()),
            $this->webPushService,
            $discordWebhookSender,
            $logger ?? new NullLogger(),
        );
    }

    private function createUserStub(): User&Stub
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::v4());

        return $user;
    }

    private function createPreference(bool $enabled, bool $pushEnabled): UserNotificationPreference
    {
        $pref = new UserNotificationPreference();
        $pref->setEnabled($enabled);
        $pref->setPushEnabled($pushEnabled);

        return $pref;
    }
}
