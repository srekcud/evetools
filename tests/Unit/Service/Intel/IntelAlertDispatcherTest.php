<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Intel;

use App\Entity\Notification;
use App\Entity\Sde\MapSolarSystem;
use App\Entity\User;
use App\Entity\UserNotificationPreference;
use App\Repository\Sde\MapSolarSystemRepository;
use App\Repository\UserNotificationPreferenceRepository;
use App\Service\Intel\IntelAlertDispatcher;
use App\Service\Notification\NotificationDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(IntelAlertDispatcher::class)]
#[Group('issue-2208')]
final class IntelAlertDispatcherTest extends TestCase
{
    private const int K7_MDS = 31_220_801;
    private const int MJ_5F9 = 31_220_802;
    private const int UNKNOWN_SYSTEM = 31_220_999;

    private MockClock $clock;
    private NotificationDispatcher&MockObject $notificationDispatcher;
    private UserNotificationPreferenceRepository&MockObject $preferenceRepository;
    private IntelAlertDispatcher $alerts;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2027-01-01 12:00:00');
        $this->notificationDispatcher = $this->createMock(NotificationDispatcher::class);
        $this->preferenceRepository = $this->createMock(UserNotificationPreferenceRepository::class);

        $systems = $this->createStub(MapSolarSystemRepository::class);
        $systems->method('findBySolarSystemId')->willReturnCallback(fn (int $id): ?MapSolarSystem => match ($id) {
            self::K7_MDS => (new MapSolarSystem())->setSolarSystemId($id)->setSolarSystemName('K7-MDS'),
            self::MJ_5F9 => (new MapSolarSystem())->setSolarSystemId($id)->setSolarSystemName('MJ-5F9'),
            default => null,
        });

        $this->alerts = new IntelAlertDispatcher(
            $systems,
            $this->preferenceRepository,
            $this->notificationDispatcher,
            new ArrayAdapter(clock: $this->clock),
        );
    }

    public function testTheDebounceWindowIsSixtySeconds(): void
    {
        self::assertSame(60, IntelAlertDispatcher::DEBOUNCE_SECONDS);
    }

    public function testAnOptedInPilotGetsTheHostileReportThroughTheIntelCategory(): void
    {
        $user = $this->user();
        $this->preferenceRepository->method('findByUserAndCategory')->with($user, Notification::CATEGORY_INTEL)->willReturn($this->preference(true));

        $this->notificationDispatcher->expects(self::once())->method('dispatch')->with(
            $user,
            Notification::CATEGORY_INTEL,
            Notification::LEVEL_WARNING,
            'Hostile in K7-MDS',
            self::stringContains('K7-MDS'),
            self::callback(static fn (array $data): bool => 31_220_801 === $data['solarSystemId'] && 'Fleet intel' === $data['channel']),
            self::anything(),
        );

        self::assertTrue($this->alerts->alert($user, self::K7_MDS, 4, 'Fleet intel'));
    }

    public function testTheSameSystemAgainWithinSixtySecondsSendsNothingAndAnotherSystemStillAlerts(): void
    {
        $user = $this->user();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->preference(true));
        $this->notificationDispatcher->expects(self::exactly(2))->method('dispatch');

        self::assertTrue($this->alerts->alert($user, self::K7_MDS, null, 'Fleet intel'));
        $this->clock->sleep(59);
        self::assertFalse($this->alerts->alert($user, self::K7_MDS, null, 'Fleet intel'));
        self::assertTrue($this->alerts->alert($user, self::MJ_5F9, null, 'Fleet intel'));
    }

    public function testTheSameSystemAlertsAgainOnceTheWindowIsOver(): void
    {
        $user = $this->user();
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->preference(true));
        $this->notificationDispatcher->expects(self::exactly(2))->method('dispatch');

        self::assertTrue($this->alerts->alert($user, self::K7_MDS, null, 'Fleet intel'));
        $this->clock->sleep(61);
        self::assertTrue($this->alerts->alert($user, self::K7_MDS, null, 'Fleet intel'));
    }

    public function testTheDebounceIsPerPilot(): void
    {
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->preference(true));
        $this->notificationDispatcher->expects(self::exactly(2))->method('dispatch');

        self::assertTrue($this->alerts->alert($this->user(), self::K7_MDS, null, 'Fleet intel'));
        self::assertTrue($this->alerts->alert($this->user(), self::K7_MDS, null, 'Fleet intel'));
    }

    public function testACategoryTurnedOffSendsNothing(): void
    {
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->preference(false));
        $this->notificationDispatcher->expects(self::never())->method('dispatch');

        self::assertFalse($this->alerts->alert($this->user(), self::K7_MDS, 4, 'Fleet intel'));
    }

    public function testAPilotWhoNeverSetTheCategoryIsNotAlerted(): void
    {
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn(null);
        $this->notificationDispatcher->expects(self::never())->method('dispatch');

        self::assertFalse($this->alerts->alert($this->user(), self::K7_MDS, 4, 'Fleet intel'));
    }

    public function testAnUnknownSolarSystemIsRefused(): void
    {
        $this->preferenceRepository->method('findByUserAndCategory')->willReturn($this->preference(true));
        $this->notificationDispatcher->expects(self::never())->method('dispatch');

        $this->expectException(UnprocessableEntityHttpException::class);

        $this->alerts->alert($this->user(), self::UNKNOWN_SYSTEM, 4, 'Fleet intel');
    }

    private function user(): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::v4());

        return $user;
    }

    private function preference(bool $enabled): UserNotificationPreference
    {
        return (new UserNotificationPreference())->setEnabled($enabled);
    }
}
