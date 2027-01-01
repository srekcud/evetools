<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sync;

use App\Entity\CorporationMiningSyncState;
use App\Entity\Notification;
use App\Service\Sync\CorporationMiningExtractionSyncService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(CorporationMiningExtractionSyncService::class)]
#[Group('issue-2210')]
final class CorporationStructureSyncTest extends TestCase
{
    use CorporationMiningExtractionHarness;

    private const int ILYRA_ID = 2_112_210_101;
    private const int SORA_ID = 2_112_210_102;
    private const int KEEPSTAR_ID = 1_035_000_000_199;
    private const int STALE_STRUCTURE_ID = 1_035_000_000_300;
    private const string NOW_ATOM = '2026-11-05T19:00:00+00:00';
    private const string EARLIER_SYNC = '2026-11-05T18:30:00+00:00';
    private const string ROCK_HOLLOW_FUEL_EXPIRES = '2026-11-20T08:30:00+00:00';

    protected function setUp(): void
    {
        $this->setUpCorporationMiningHarness();
        $this->stationManager($this->userA, 'Ilyra Castell', self::ILYRA_ID, self::CORPORATION_A);
        $this->stationManager($this->userC, 'Sora Vantel', self::SORA_ID, self::CORPORATION_C);
        $this->esiResponses[self::extractionsEndpoint(self::CORPORATION_A)] = [];
    }

    public function testASuccessfulSyncStoresEveryStructureOfTheCorporationWithItsFuelExpiryStateAndOfflineServices(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-20T08:30:00Z', [
                ['name' => 'Moon Drilling', 'state' => 'online'],
                ['name' => 'Reprocessing', 'state' => 'offline'],
                ['name' => 'Market', 'state' => 'cleanup'],
            ]),
            $this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'armor_reinforce', null, null),
            $this->esiStructure(self::KEEPSTAR_ID, 'NOL-M9 - Market Keepstar', 35834, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-12-01T00:00:00Z', []),
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [
                $this->row(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', self::ROCK_HOLLOW_FUEL_EXPIRES, ['Reprocessing', 'Market'], self::NOW_ATOM),
                $this->row(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'armor_reinforce', null, [], self::NOW_ATOM),
                $this->row(self::KEEPSTAR_ID, 'NOL-M9 - Market Keepstar', 35834, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-12-01T00:00:00+00:00', [], self::NOW_ATOM),
            ],
            $this->storedStructureRows(),
        );
    }

    public function testASecondSyncUpdatesTheStoredStructuresInPlaceDeletesTheAbsentOnesAndLeavesOtherCorporationsAlone(): void
    {
        $this->storeStructure(self::CORPORATION_A, self::DEEP_CORE_ID, 'Old name', 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', '2026-11-19T00:00:00+00:00', ['Market'], self::EARLIER_SYNC);
        $this->storeStructure(self::CORPORATION_A, self::STALE_STRUCTURE_ID, 'Decommissioned', 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [], self::EARLIER_SYNC);
        $this->storeStructure(self::CORPORATION_C, self::KEEPSTAR_ID, 'Other corporation keepstar', 35834, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [], self::EARLIER_SYNC);
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'armor_reinforce', '2026-11-25T10:00:00Z', []),
        ];

        $this->sync(self::CORPORATION_A);
        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [
                $this->row(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'armor_reinforce', '2026-11-25T10:00:00+00:00', [], self::NOW_ATOM),
                array_replace($this->row(self::KEEPSTAR_ID, 'Other corporation keepstar', 35834, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [], self::EARLIER_SYNC), ['corporationId' => self::CORPORATION_C]),
            ],
            $this->storedStructureRows(),
        );
    }

    public function testAStructureTransferredFromAnotherCorporationBecomesOneRowOfTheSyncedCorporation(): void
    {
        $this->storeStructure(self::CORPORATION_C, self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [], self::EARLIER_SYNC);
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-20T08:30:00Z', []),
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [$this->row(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', self::ROCK_HOLLOW_FUEL_EXPIRES, [], self::NOW_ATOM)],
            $this->storedStructureRows(),
        );
    }

    #[DataProvider('unreadableStructuresStatusCodes')]
    public function testUnreadableStructuresKeepTheStoredRowsSendNoAlertAndLeaveTheSyncStateToTheExtractions(int $statusCode): void
    {
        $lowFuelRow = $this->storeStructure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-05T20:00:00+00:00', [], self::EARLIER_SYNC);
        $this->failEsi(self::structuresEndpoint(self::CORPORATION_A), $statusCode);

        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [$this->row(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-05T20:00:00+00:00', [], self::EARLIER_SYNC)],
            $this->storedStructureRows(),
        );
        self::assertSame([], $this->removedEntities);
        self::assertSame([], $this->dispatchedNotifications);
        self::assertSame([], $this->storedFuelAlertRows());
        self::assertSame(
            ['lastSuccessAt' => self::NOW_ATOM, 'lastAttemptAt' => self::NOW_ATOM, 'lastFailure' => null],
            $this->syncStateSummaryOf(self::CORPORATION_A),
        );
        self::assertCount(1, $this->loggedWarnings);
        self::assertSame(self::CORPORATION_A, $this->loggedWarnings[0]['corporation_id']);
        self::assertSame(self::EARLIER_SYNC, $lowFuelRow->getSyncedAt()->format(\DateTimeInterface::ATOM));
    }

    public static function unreadableStructuresStatusCodes(): iterable
    {
        yield 'denied' => [403];
        yield 'server error' => [500];
    }

    public function testAnEmptyStructureListIsASuccessfulReadThatDeletesEveryStoredStructureOfTheCorporation(): void
    {
        $this->storeStructure(self::CORPORATION_A, self::STALE_STRUCTURE_ID, 'Decommissioned', 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [], self::EARLIER_SYNC);
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [];

        $this->sync(self::CORPORATION_A);

        self::assertSame([], $this->storedStructureRows());
    }

    public function testAMalformedOrMistypedServicesListIsStoredAsNoOfflineServiceAndOnlyValidOfflineEntriesAreKept(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, null),
            array_replace($this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', null, null), ['services' => 'offline']),
            $this->esiStructure(self::KEEPSTAR_ID, 'NOL-M9 - Market Keepstar', 35834, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', null, [
                ['name' => 'Market'],
                ['state' => 'offline'],
                'Reprocessing',
                ['name' => 42, 'state' => 'offline'],
                ['name' => 'Reprocessing', 'state' => 'offline'],
            ]),
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [[], [], ['Reprocessing']],
            array_column($this->storedStructureRows(), 'offlineServiceNames'),
        );
    }

    public function testAnUnparsableFuelExpiryIsStoredAsUnknownWithOneWarningAndAWrongTypeIsStoredAsUnknownToo(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', 'next tuesday', []),
            array_replace($this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', null, []), ['fuel_expires' => 1_789_000_000]),
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame([null, null], array_column($this->storedStructureRows(), 'fuelExpiresAt'));
        self::assertSame([self::ROCK_HOLLOW_ID, self::DEEP_CORE_ID], array_column($this->storedStructureRows(), 'structureId'));
        self::assertSame([], $this->dispatchedNotifications);
        self::assertGreaterThanOrEqual(1, count($this->loggedWarnings));
        self::assertSame(self::ROCK_HOLLOW_ID, $this->loggedWarnings[0]['structure_id']);
    }

    public function testAbsentOrMistypedNameTypeSystemAndStateAreStoredAsUnknownNotAsDefaults(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            ['structure_id' => self::ROCK_HOLLOW_ID, 'name' => 42, 'type_id' => '35835', 'system_id' => 30_004_712.5],
            ['structure_id' => self::DEEP_CORE_ID, 'name' => null, 'type_id' => null, 'system_id' => null, 'state' => 7],
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame(
            [
                $this->row(self::ROCK_HOLLOW_ID, null, null, null, null, null, [], self::NOW_ATOM),
                $this->row(self::DEEP_CORE_ID, null, null, null, null, null, [], self::NOW_ATOM),
            ],
            $this->storedStructureRows(),
        );
    }

    public function testAnEntryWithoutAnIntegerStructureIdIsIgnored(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            ['name' => 'No identifier', 'type_id' => 35835],
            ['structure_id' => '1035000000101', 'name' => 'String identifier', 'type_id' => 35835],
            ['structure_id' => null, 'name' => 'Null identifier', 'type_id' => 35835],
            'not a structure',
            $this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', null, []),
        ];

        $this->sync(self::CORPORATION_A);

        self::assertSame([self::DEEP_CORE_ID], array_column($this->storedStructureRows(), 'structureId'));
    }

    public function testASuccessfulSyncAlertsTheCorporationMembersOnceOfAStructureLowOnFuelAndNotAgainOnTheNextSync(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-07T19:00:00Z', []),
            $this->esiStructure(self::DEEP_CORE_ID, self::DEEP_CORE_NAME, 35836, self::IHAKANA_SYSTEM_ID, 'shield_vulnerable', '2026-11-20T19:00:00Z', []),
        ];

        $this->sync(self::CORPORATION_A);
        $this->sync(self::CORPORATION_A);

        self::assertCount(1, $this->dispatchedNotifications);
        self::assertSame(
            [$this->userA, Notification::CATEGORY_STRUCTURE_FUEL, Notification::LEVEL_WARNING],
            [$this->dispatchedNotifications[0]['user'], $this->dispatchedNotifications[0]['category'], $this->dispatchedNotifications[0]['level']],
        );
        self::assertStringContainsString(self::ROCK_HOLLOW_NAME, $this->dispatchedNotifications[0]['title'] . ' ' . $this->dispatchedNotifications[0]['message']);
        self::assertSame(
            [['userId' => self::USER_A_ID, 'structureId' => self::ROCK_HOLLOW_ID, 'stage' => 'three_days', 'fuelExpiresAt' => '2026-11-07T19:00:00+00:00', 'sentAt' => self::NOW_ATOM]],
            $this->storedFuelAlertRows(),
        );
    }

    public function testNoAlertIsSentWhenTheExtractionsCannotBeReadAndTheStoredStructuresAreKept(): void
    {
        $this->esiResponses[sprintf('/characters/%d/roles/', self::ILYRA_ID)] = ['roles' => ['Accountant']];
        $this->storeStructure(self::CORPORATION_A, self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-05T20:00:00+00:00', [], self::EARLIER_SYNC);

        $this->sync(self::CORPORATION_A);

        self::assertSame([], $this->dispatchedNotifications);
        self::assertSame([], $this->storedFuelAlertRows());
        self::assertSame([self::EARLIER_SYNC], array_column($this->storedStructureRows(), 'syncedAt'));
        self::assertSame('no_station_manager_token', $this->syncStateSummaryOf(self::CORPORATION_A)['lastFailure']);
    }

    public function testAFailingAlertDoesNotMarkTheExtractionsInErrorAndTheStructuresAreAlreadyStored(): void
    {
        $this->esiResponses[self::structuresEndpoint(self::CORPORATION_A)] = [
            $this->esiStructure(self::ROCK_HOLLOW_ID, self::ROCK_HOLLOW_NAME, 35835, self::NOL_M9_SYSTEM_ID, 'shield_vulnerable', '2026-11-07T19:00:00Z', []),
        ];
        $this->notificationFailure = new \RuntimeException('Notification channel down');

        try {
            $this->sync(self::CORPORATION_A);
        } catch (\RuntimeException) {
        }

        self::assertSame(
            ['lastSuccessAt' => self::NOW_ATOM, 'lastAttemptAt' => self::NOW_ATOM, 'lastFailure' => null],
            $this->syncStateSummaryOf(self::CORPORATION_A),
        );
        self::assertSame([self::ROCK_HOLLOW_ID], array_column($this->storedStructureRows(), 'structureId'));
        self::assertNotContains('error', array_column($this->publishedSyncEvents(), 1));
    }

    private function row(int $structureId, ?string $name, ?int $typeId, ?int $systemId, ?string $state, ?string $fuelExpiresAt, array $offlineServiceNames, string $syncedAt): array
    {
        return [
            'corporationId' => self::CORPORATION_A,
            'structureId' => $structureId,
            'name' => $name,
            'typeId' => $typeId,
            'systemId' => $systemId,
            'state' => $state,
            'fuelExpiresAt' => $fuelExpiresAt,
            'offlineServiceNames' => $offlineServiceNames,
            'syncedAt' => $syncedAt,
        ];
    }

    private function sync(int $corporationId): CorporationMiningSyncState
    {
        return $this->build(CorporationMiningExtractionSyncService::class)->sync($corporationId);
    }
}
