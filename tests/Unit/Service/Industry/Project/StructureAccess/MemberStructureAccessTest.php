<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\StructureAccess;

use App\Enum\StructureAccessSource;
use App\Enum\StructureAccessStatus;
use App\Service\Industry\Project\StructureAccess\MemberStructureAccess;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(MemberStructureAccess::class)]
#[Group('issue-1299')]
final class MemberStructureAccessTest extends TestCase
{
    use BuildsStructureAccess;

    /**
     * @param list<?StructureAccessStatus> $characterStatuses
     */
    #[DataProvider('characterStatusesWithTheMemberStatus')]
    public function testMemberStatusIsGrantedIfOneCharacterIsGrantedAndDeniedOnlyIfAllAre(array $characterStatuses, StructureAccessStatus $expected): void
    {
        $characters = [];
        $rows = [];
        foreach ($characterStatuses as $characterStatus) {
            $character = $this->characterOf();
            $characters[] = $character;
            if (null !== $characterStatus) {
                $rows[] = $this->accessRowOf($character, self::KEEPSTAR_STRUCTURE_ID, $characterStatus, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00');
            }
        }

        $status = $this->memberAccessHolding($rows)->of($this->pilotOf(...$characters), self::KEEPSTAR_STRUCTURE_ID);

        self::assertSame($expected, $status);
    }

    public static function characterStatusesWithTheMemberStatus(): iterable
    {
        yield 'one character without proof' => [[null], StructureAccessStatus::Unknown];
        yield 'one denied character' => [[StructureAccessStatus::Denied], StructureAccessStatus::Denied];
        yield 'every character denied' => [[StructureAccessStatus::Denied, StructureAccessStatus::Denied], StructureAccessStatus::Denied];
        yield 'denied and unknown' => [[StructureAccessStatus::Denied, null], StructureAccessStatus::Unknown];
        yield 'denied and granted' => [[StructureAccessStatus::Denied, StructureAccessStatus::Granted], StructureAccessStatus::Granted];
        yield 'unknown and granted' => [[null, StructureAccessStatus::Granted], StructureAccessStatus::Granted];
        yield 'no character at all' => [[], StructureAccessStatus::Unknown];
    }

    #[DataProvider('characterProofsWithTheMemberStatus')]
    public function testMemberStatusFollowsTheLatestProofOfEachCharacter(array $characterProofs, StructureAccessStatus $expected): void
    {
        $characters = [];
        $rows = [];
        $endDates = [];
        foreach ($characterProofs as [$rowStatus, $checkedAt, $jobEnd]) {
            $character = $this->characterOf();
            $characters[] = $character;
            if (null !== $rowStatus) {
                $rows[] = $this->accessRowOf($character, self::KEEPSTAR_STRUCTURE_ID, $rowStatus, StructureAccessSource::Esi, (string) $checkedAt);
            }
            if (null !== $jobEnd) {
                $endDates[$this->proofKeyOf($character, self::KEEPSTAR_STRUCTURE_ID)] = new \DateTimeImmutable($jobEnd);
            }
        }

        $status = $this->memberAccessHolding($rows, $endDates)->of($this->pilotOf(...$characters), self::KEEPSTAR_STRUCTURE_ID);

        self::assertSame($expected, $status);
    }

    public static function characterProofsWithTheMemberStatus(): iterable
    {
        yield 'a finished job and no row' => [[[null, null, '2026-11-20T10:00:00+00:00']], StructureAccessStatus::Granted];
        yield 'a granted row and no job' => [[[StructureAccessStatus::Granted, '2026-11-20T08:00:00+00:00', null]], StructureAccessStatus::Granted];
        yield 'a denied row and no job' => [[[StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', null]], StructureAccessStatus::Denied];
        yield 'a denied row and an older job' => [[[StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', '2026-11-20T10:00:00+00:00']], StructureAccessStatus::Denied];
        yield 'a denied row and a later job' => [[[StructureAccessStatus::Denied, '2026-11-20T08:00:00+00:00', '2026-11-20T10:00:00+00:00']], StructureAccessStatus::Granted];
        yield 'a denied row checked at the end of the job' => [[[StructureAccessStatus::Denied, '2026-11-20T10:00:00+00:00', '2026-11-20T10:00:00+00:00']], StructureAccessStatus::Granted];
        yield 'one denied character and one with a finished job' => [
            [[StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', null], [null, null, '2026-11-20T10:00:00+00:00']],
            StructureAccessStatus::Granted,
        ];
        yield 'one denied character and one without proof' => [
            [[StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', null], [null, null, null]],
            StructureAccessStatus::Unknown,
        ];
        yield 'three denied characters' => [
            [
                [StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', null],
                [StructureAccessStatus::Denied, '2026-11-20T12:00:00+00:00', '2026-11-20T09:00:00+00:00'],
                [StructureAccessStatus::Denied, '2026-11-19T12:00:00+00:00', null],
            ],
            StructureAccessStatus::Denied,
        ];
    }

    public function testProofOfAnotherStructureDoesNotCountForTheAskedStructure(): void
    {
        $character = $this->characterOf();
        $rows = [$this->accessRowOf($character, self::AZBEL_STRUCTURE_ID, StructureAccessStatus::Granted, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00')];
        $endDates = [$this->proofKeyOf($character, self::AZBEL_STRUCTURE_ID) => new \DateTimeImmutable('2026-11-20T10:00:00+00:00')];

        $status = $this->memberAccessHolding($rows, $endDates)->of($this->pilotOf($character), self::KEEPSTAR_STRUCTURE_ID);

        self::assertSame(StructureAccessStatus::Unknown, $status);
    }

    public function testMemberWithoutCharacterIsUnknownOnAStructureWithoutAnyQuery(): void
    {
        $status = $this->memberAccessHolding()->of($this->pilotOf(), self::KEEPSTAR_STRUCTURE_ID);

        self::assertSame(StructureAccessStatus::Unknown, $status);
        self::assertSame(0, $this->accessQueryCount);
    }

    #[Group('issue-1543')]
    public function testWithinAScopeTwelveStructuresOfTheSameMemberCostTwoQueriesInTotal(): void
    {
        $memory = new ReadScopeMemory();
        $pilot = $this->pilotOf($this->characterOf(), $this->characterOf(), $this->characterOf());
        $memberAccess = $this->memberAccessHolding([], [], $memory);

        $statuses = $memory->within(function () use ($memberAccess, $pilot): array {
            $statuses = [];
            for ($index = 0; $index < 12; ++$index) {
                $statuses[] = $memberAccess->of($pilot, self::KEEPSTAR_STRUCTURE_ID + $index);
            }

            return $statuses;
        });

        self::assertSame(array_fill(0, 12, StructureAccessStatus::Unknown), $statuses);
        self::assertSame(2, $this->accessQueryCount);
    }

    #[Group('issue-1543')]
    public function testWithinAScopeEachMemberCostsTwoQueriesAndKeepsItsOwnProofPerStructure(): void
    {
        $memory = new ReadScopeMemory();
        $grantedHere = $this->characterOf();
        $deniedHere = $this->characterOf();
        $rows = [
            $this->accessRowOf($grantedHere, self::KEEPSTAR_STRUCTURE_ID, StructureAccessStatus::Granted, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00'),
            $this->accessRowOf($grantedHere, self::AZBEL_STRUCTURE_ID, StructureAccessStatus::Denied, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00'),
            $this->accessRowOf($deniedHere, self::KEEPSTAR_STRUCTURE_ID, StructureAccessStatus::Denied, StructureAccessSource::Esi, '2026-11-21T10:00:00+00:00'),
        ];
        $memberAccess = $this->memberAccessHolding($rows, [], $memory);
        $firstPilot = $this->pilotOf($grantedHere);
        $secondPilot = $this->pilotOf($deniedHere);

        $statuses = $memory->within(fn (): array => [
            $memberAccess->of($firstPilot, self::KEEPSTAR_STRUCTURE_ID),
            $memberAccess->of($firstPilot, self::AZBEL_STRUCTURE_ID),
            $memberAccess->of($secondPilot, self::KEEPSTAR_STRUCTURE_ID),
            $memberAccess->of($secondPilot, self::AZBEL_STRUCTURE_ID),
        ]);

        self::assertSame([StructureAccessStatus::Granted, StructureAccessStatus::Denied, StructureAccessStatus::Denied, StructureAccessStatus::Unknown], $statuses);
        self::assertSame(4, $this->accessQueryCount);
    }

    #[Group('issue-1543')]
    public function testOutsideAScopeEveryCallReadsTheProofsAgain(): void
    {
        $pilot = $this->pilotOf($this->characterOf(), $this->characterOf(), $this->characterOf());
        $memberAccess = $this->memberAccessHolding();

        $memberAccess->of($pilot, self::KEEPSTAR_STRUCTURE_ID);
        $memberAccess->of($pilot, self::KEEPSTAR_STRUCTURE_ID);

        self::assertSame(4, $this->accessQueryCount);
    }

    #[Group('issue-1543')]
    public function testMemberWithoutCharacterInAScopeIsUnknownWithoutAnyQuery(): void
    {
        $memory = new ReadScopeMemory();
        $memberAccess = $this->memberAccessHolding([], [], $memory);

        $status = $memory->within(fn (): StructureAccessStatus => $memberAccess->of($this->pilotOf(), self::KEEPSTAR_STRUCTURE_ID));

        self::assertSame(StructureAccessStatus::Unknown, $status);
        self::assertSame(0, $this->accessQueryCount);
    }

    public function testNpcStationIsGrantedEvenToAMemberWithoutCharacter(): void
    {
        $status = $this->memberAccessHolding()->of($this->pilotOf(), self::JITA_FORTIZAR_STATION_ID);

        self::assertSame(StructureAccessStatus::Granted, $status);
        self::assertSame(0, $this->accessQueryCount);
    }
}
