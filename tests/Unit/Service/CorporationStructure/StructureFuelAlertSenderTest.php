<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\CorporationStructure;

use App\Entity\CorporationStructure;
use App\Entity\Notification;
use App\Service\CorporationStructure\StructureFuelAlertSender;
use App\Tests\Unit\Service\Sync\CorporationMiningExtractionHarness;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(StructureFuelAlertSender::class)]
#[Group('issue-2210')]
final class StructureFuelAlertSenderTest extends TestCase
{
    use CorporationMiningExtractionHarness;

    private const string TICK = '2027-01-01 12:00:00';
    private const string STRUCTURES_ROUTE = '/mining/structures';
    private const string TICK_ATOM = '2027-01-01T12:00:00+00:00';
    private const int ILYRA_ID = 2_112_210_001;
    private const int ILYRA_ALT_ID = 2_112_210_002;
    private const int AUREL_ID = 2_112_210_003;
    private const int SORA_ID = 2_112_210_004;

    protected function setUp(): void
    {
        $this->setUpCorporationMiningHarness();
        $this->clock->modify(self::TICK);
        $this->addCharacter($this->userA, 'Ilyra Castell', self::ILYRA_ID, self::CORPORATION_A, [], []);
    }

    public function testNothingIsSentWhenTheFuelLastsEightDays(): void
    {
        $this->storeRockHollow('2027-01-09T12:00:00+00:00');

        $this->send();

        self::assertSame([], $this->dispatchedNotifications);
        self::assertSame([], $this->storedFuelAlertRows());
    }

    public function testSixDaysOfFuelSendOneInfoNotificationOfTheWeekStageNamingTheStructureItsSystemAndTheDaysLeft(): void
    {
        $this->storeRockHollow('2027-01-07T12:00:00+00:00');

        $this->send();

        $notifications = $this->notificationsTo($this->userA);
        self::assertCount(1, $notifications);
        self::assertSame(
            [Notification::CATEGORY_STRUCTURE_FUEL, Notification::LEVEL_INFO, self::STRUCTURES_ROUTE],
            [$notifications[0]['category'], $notifications[0]['level'], $notifications[0]['route']],
        );
        foreach ([self::ROCK_HOLLOW_NAME, self::NOL_M9_SYSTEM_NAME, '6.0', '12:00'] as $expectedText) {
            self::assertStringContainsString($expectedText, $notifications[0]['title'] . ' ' . $notifications[0]['message']);
        }
        self::assertSame(
            [['userId' => self::USER_A_ID, 'structureId' => self::ROCK_HOLLOW_ID, 'stage' => 'week', 'fuelExpiresAt' => '2027-01-07T12:00:00+00:00', 'sentAt' => self::TICK_ATOM]],
            $this->storedFuelAlertRows(),
        );
    }

    public function testTwoDaysOfFuelSendOneWarningNotificationAndTheNextTickWithTheSameExpiryNone(): void
    {
        $this->storeRockHollow('2027-01-03T12:00:00+00:00');

        $this->send();
        $this->clock->modify('2027-01-01 12:30:00');
        $this->send();

        self::assertSame([Notification::LEVEL_WARNING], array_column($this->dispatchedNotifications, 'level'));
        self::assertStringContainsString('2.0', $this->dispatchedNotifications[0]['title'] . ' ' . $this->dispatchedNotifications[0]['message']);
        self::assertSame(['three_days'], array_column($this->storedFuelAlertRows(), 'stage'));
    }

    public function testEightHoursOfFuelSendOneErrorNotificationOfTheDayStageWithoutCatchingUpTheHigherStages(): void
    {
        $this->storeRockHollow('2027-01-01T20:00:00+00:00');

        $this->send();

        self::assertSame([Notification::LEVEL_ERROR], array_column($this->dispatchedNotifications, 'level'));
        self::assertStringContainsString('0.3', $this->dispatchedNotifications[0]['title'] . ' ' . $this->dispatchedNotifications[0]['message']);
        self::assertSame(['day'], array_column($this->storedFuelAlertRows(), 'stage'));
    }

    public function testAnExpiryInThePastSendsOneCriticalNotificationOfTheEmptyStageNamingTheOutageTime(): void
    {
        $this->storeRockHollow('2027-01-01T11:00:00+00:00');

        $this->send();

        self::assertSame([Notification::LEVEL_CRITICAL], array_column($this->dispatchedNotifications, 'level'));
        foreach ([self::ROCK_HOLLOW_NAME, self::NOL_M9_SYSTEM_NAME, '11:00'] as $expectedText) {
            self::assertStringContainsString($expectedText, $this->dispatchedNotifications[0]['title'] . ' ' . $this->dispatchedNotifications[0]['message']);
        }
        self::assertSame(['empty'], array_column($this->storedFuelAlertRows(), 'stage'));
    }

    public function testAStructureWithoutFuelExpiryIsNeverAlerted(): void
    {
        $this->storeRockHollow(null);

        $this->send();

        self::assertSame([], $this->dispatchedNotifications);
        self::assertSame([], $this->storedFuelAlertRows());
    }

    public function testARefuelledStructureThatRunsLowAgainIsAlertedAgainAndTheSameAlertRowIsUpdated(): void
    {
        $structure = $this->storeRockHollow('2027-01-03T12:00:00+00:00');
        $this->send();

        $structure->setFuelExpiresAt(new \DateTimeImmutable('2027-01-12T12:00:00+00:00'));
        $this->send();
        $notificationsAfterRefuel = count($this->dispatchedNotifications);

        $this->clock->modify('2027-02-01 12:00:00');
        $structure->setFuelExpiresAt(new \DateTimeImmutable('2027-02-03T12:00:00+00:00'));
        $this->send();

        self::assertSame(1, $notificationsAfterRefuel);
        self::assertSame([Notification::LEVEL_WARNING, Notification::LEVEL_WARNING], array_column($this->dispatchedNotifications, 'level'));
        self::assertSame(
            [['userId' => self::USER_A_ID, 'structureId' => self::ROCK_HOLLOW_ID, 'stage' => 'three_days', 'fuelExpiresAt' => '2027-02-03T12:00:00+00:00', 'sentAt' => '2027-02-01T12:00:00+00:00']],
            $this->storedFuelAlertRows(),
        );
    }

    public function testAnExpiryShiftedByFiftyNineMinutesBetweenTwoReadsIsNotAlertedAgain(): void
    {
        $structure = $this->storeRockHollow('2027-01-03T12:00:00+00:00');
        $this->send();

        $structure->setFuelExpiresAt(new \DateTimeImmutable('2027-01-03T12:59:00+00:00'));
        $this->send();

        self::assertCount(1, $this->dispatchedNotifications);
    }

    public function testAnExpiryShiftedBySixtyOneMinutesIsAlertedAgain(): void
    {
        $structure = $this->storeRockHollow('2027-01-03T12:00:00+00:00');
        $this->send();

        $structure->setFuelExpiresAt(new \DateTimeImmutable('2027-01-03T13:01:00+00:00'));
        $this->send();

        self::assertCount(2, $this->dispatchedNotifications);
        self::assertSame(
            [['userId' => self::USER_A_ID, 'structureId' => self::ROCK_HOLLOW_ID, 'stage' => 'three_days', 'fuelExpiresAt' => '2027-01-03T13:01:00+00:00', 'sentAt' => self::TICK_ATOM]],
            $this->storedFuelAlertRows(),
        );
    }

    public function testAStructureThatCrossesTheThreeDaysThresholdAfterTheWeekIsAlertedOnceMoreWithTheCurrentStageOnly(): void
    {
        $this->storeRockHollow('2027-01-04T12:00:00+00:00');
        $this->send();

        $this->clock->modify('2027-01-01 13:00:00');
        $this->send();
        $this->send();

        self::assertSame([Notification::LEVEL_INFO, Notification::LEVEL_WARNING], array_column($this->dispatchedNotifications, 'level'));
        self::assertSame(['three_days', 'week'], array_column($this->storedFuelAlertRows(), 'stage'));
    }

    public function testEachLowStructureOfTheCorporationIsAlertedWithItsOwnStageAndAlertRow(): void
    {
        $this->storeRockHollow('2027-01-07T12:00:00+00:00');
        $this->storeStructure(self::CORPORATION_A, self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', '2027-01-01T20:00:00+00:00', [], '2027-01-01T11:30:00+00:00');

        $this->send();

        $levels = array_column($this->dispatchedNotifications, 'level');
        sort($levels);
        self::assertSame([Notification::LEVEL_ERROR, Notification::LEVEL_INFO], $levels);
        $texts = implode(' | ', array_map(static fn (array $notification): string => $notification['title'] . ' ' . $notification['message'], $this->dispatchedNotifications));
        self::assertStringContainsString(self::ROCK_HOLLOW_NAME, $texts);
        self::assertStringContainsString(self::DEEP_CORE_NAME, $texts);
        self::assertStringContainsString(self::IHAKANA_SYSTEM_NAME, $texts);
        self::assertSame(
            [[self::ROCK_HOLLOW_ID, 'week'], [self::DEEP_CORE_ID, 'day']],
            array_map(static fn (array $row): array => [$row['structureId'], $row['stage']], $this->storedFuelAlertRows()),
        );
    }

    public function testTwoUsersOfTheCorporationEachGetTheirOwnNotificationAndAlertRow(): void
    {
        $this->addCharacter($this->userB, 'Aurel Keth', self::AUREL_ID, self::CORPORATION_A, [], []);
        $this->storeRockHollow('2027-01-03T12:00:00+00:00');

        $this->send();

        self::assertCount(1, $this->notificationsTo($this->userA));
        self::assertCount(1, $this->notificationsTo($this->userB));
        self::assertSame([self::USER_A_ID, self::USER_B_ID], array_column($this->storedFuelAlertRows(), 'userId'));
    }

    public function testAUserWithTwoCharactersInTheCorporationGetsOneNotification(): void
    {
        $this->addCharacter($this->userA, 'Ilyra Alt', self::ILYRA_ALT_ID, self::CORPORATION_A, [], []);
        $this->storeRockHollow('2027-01-03T12:00:00+00:00');

        $this->send();

        self::assertCount(1, $this->dispatchedNotifications);
        self::assertSame([self::USER_A_ID], array_column($this->storedFuelAlertRows(), 'userId'));
    }

    public function testAUserWhoDisabledTheStructureFuelCategoryGetsNeitherNotificationNorAlertRow(): void
    {
        $this->addCharacter($this->userB, 'Aurel Keth', self::AUREL_ID, self::CORPORATION_A, [], []);
        $this->disableNotificationCategory($this->userB, Notification::CATEGORY_STRUCTURE_FUEL);
        $this->storeRockHollow('2027-01-03T12:00:00+00:00');

        $this->send();

        self::assertSame([], $this->notificationsTo($this->userB));
        self::assertCount(1, $this->notificationsTo($this->userA));
        self::assertSame([self::USER_A_ID], array_column($this->storedFuelAlertRows(), 'userId'));
    }

    public function testAnotherCorporationAndItsStructuresAreNeverAlertedForTheSyncedCorporation(): void
    {
        $this->addCharacter($this->userC, 'Sora Vantel', self::SORA_ID, self::CORPORATION_C, [], []);
        $this->storeRockHollow('2027-01-09T12:00:00+00:00');
        $this->storeStructure(self::CORPORATION_C, self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', '2027-01-01T11:00:00+00:00', [], '2027-01-01T11:30:00+00:00');

        $this->send();

        self::assertSame([], $this->dispatchedNotifications);
        self::assertSame([], $this->storedFuelAlertRows());
    }

    private function storeRockHollow(?string $fuelExpiresAt): CorporationStructure
    {
        return $this->storeStructure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', $fuelExpiresAt, [], '2027-01-01T11:30:00+00:00');
    }

    private function send(): void
    {
        $this->build(StructureFuelAlertSender::class)->sendFor(self::CORPORATION_A);
    }
}
