<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Overview;

use App\Enum\ProjectStatus;
use App\Service\Industry\Project\Action\UserActionReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserActionReader::class)]
#[Group('issue-1543')]
final class UserActionReaderOfProjectReadCountsTest extends TestCase
{
    use BuildsOverviewReadGraph;

    private const int JOB_LINE_COUNT = 12;
    private const int EXTRA_MATERIAL_LINE_COUNT = 8;

    public function testTwelveJobLinesInAStructureForAParticipantOfThreeCharactersCostTwoAccessQueriesForOneProject(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $project = $this->worldProject($owner, 'Batch 1', [], ProjectStatus::InProgress, self::JOB_LINE_COUNT);
        $this->buildReadGraph($owner);

        $actions = $this->actionReader->ofProject($owner, $project);

        self::assertCount(13, $actions);
        self::assertSame(2, $this->accessQueryCount);
        self::assertSame(1, $this->placeReads['structureConfigs']);
    }

    public function testLinesBoughtInJitaReadTheStationOfJitaOnceForOneProject(): void
    {
        $this->resetWorld();
        $this->stockOfCorporation(self::CORPORATION_ID, [self::TRITANIUM_TYPE_ID => 120, self::PYERITE_TYPE_ID => 40]);
        $owner = $this->pilotWorldNamed('Pilot A', self::CORPORATION_ID);
        $project = $this->worldProject($owner, 'Batch 1', [], ProjectStatus::InProgress, self::JOB_LINE_COUNT, 500, 900, self::EXTRA_MATERIAL_LINE_COUNT);
        $this->buildReadGraph($owner);

        $actions = $this->actionReader->ofProject($owner, $project);

        self::assertCount(self::JOB_LINE_COUNT + 1 + self::EXTRA_MATERIAL_LINE_COUNT, $actions);
        self::assertSame(1, $this->placeReads['jitaStation']);
        self::assertSame(2, $this->accessQueryCount);
        self::assertSame(1, $this->reads['assets']);
        self::assertSame(1, $this->reads['plans']);
        self::assertSame(1, $this->reads['reservations']);
    }
}
