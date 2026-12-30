<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Service\Industry\Project\ProjectContainerContent;
use App\Service\Industry\Project\ProjectContainerReading;
use App\Service\Industry\Project\ProjectContainerReadings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectContainerReadings::class)]
#[Group('issue-1293')]
#[Group('issue-1334')]
#[Group('issue-1713')]
final class ProjectContainerReadingsTest extends TestCase
{
    use BuildsProjectContainerAssetCache;

    private const string STOCK_Q = 'Stock Q';

    public function testContainerAtItsStationIsKnownWithItsContentsByType(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $this->cacheItem(self::PYERITE, 10, $ishtarA, 'Pyerite');
        $project = $this->project();
        $container = $project->placeContainerAt(self::ISHTAR_A, self::STATION_A);

        $readings = $this->readings->of($project);

        self::assertCount(1, $readings);
        self::assertSame(
            [$container->getId()->toRfc4122(), self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null],
            [$readings[0]->containerId, $readings[0]->containerName, $readings[0]->locationId, $readings[0]->status, $readings[0]->unknownReason],
        );
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50], [self::PYERITE, 'Pyerite', 10]], $this->articlesOf($readings[0]));
        self::assertEquals($this->assetsSyncedAt, $readings[0]->assetsSyncedAt);
    }

    public function testEmptyContainerAtItsStationIsKnownWithNoArticle(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_KNOWN, null, []], [$reading->status, $reading->unknownReason, $reading->contents]);
    }

    public function testSubContainerContentsCountButTheSubContainerIsNotAnArticle(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $bulk = $this->cacheItem(self::STATION_CONTAINER, 1, $ishtarA, 'Station Container', 'Vrac');
        $this->cacheItem(self::ZYDRINE, 5, $bulk, 'Zydrine');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::ZYDRINE, 'Zydrine', 5]], $this->articlesOf($reading));
    }

    public function testContainerAtAnotherStationIsUnknownWithoutAnyContents(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationB);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station', null, self::STATION_A],
            [$reading->status, $reading->unknownReason, $reading->contents, $reading->locationId],
        );
    }

    public function testOnlyTheContentsOfTheAssetAtTheContainerStationAreRead(): void
    {
        $atStationA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $atStationA, 'Tritanium');
        $atStationB = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationB);
        $this->cacheItem(self::PYERITE, 700, $atStationB, 'Pyerite');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50]], $this->articlesOf($reading));
    }

    public function testSameNamedAssetsOfSeveralVisibleDivisionsAtTheStationAreAddedUp(): void
    {
        $this->visibleDivisions = [2, 3];
        $inDivisionTwo = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA, 'CorpSAG2');
        $this->cacheItem(self::TRITANIUM, 10, $inDivisionTwo, 'Tritanium');
        $inDivisionThree = $this->cacheContainer('  ISHTAR a ', $this->officeAtStationA, 'CorpSAG3');
        $this->cacheItem(self::TRITANIUM, 5, $inDivisionThree, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 15]], $this->articlesOf($reading));
    }

    public function testContainerWhoseOfficeIsNotCachedHasAnUnresolvedStation(): void
    {
        $this->cacheContainer(self::ISHTAR_A, 1_129_399_999_999);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOfficeStoredInAnItemLeavesTheStationUnresolved(): void
    {
        $wrapper = $this->cacheItem(self::STATION_CONTAINER, 1, $this->officeAtStationA, 'Station Container', 'Wrapper', 'CorpSAG4');
        $officeInsideAnItem = $this->cacheOffice($wrapper, 'item');
        $this->cacheContainer(self::ISHTAR_A, $officeInsideAnItem);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testContainerInAnOfficeOfACorporationStructureIsReadAtTheStructure(): void
    {
        $structure = $this->cacheStructure();
        $office = $this->cacheOffice($structure, 'item');
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $office);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, $structure));

        self::assertSame(
            [ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
            [$reading->status, $reading->unknownReason, $this->articlesOf($reading)],
        );
    }

    public function testContainerInAnOfficeOfACorporationStructureIsNotReadAtAnotherStation(): void
    {
        $structure = $this->cacheStructure();
        $office = $this->cacheOffice($structure, 'item');
        $this->cacheContainer(self::ISHTAR_A, $office);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station'], [$reading->status, $reading->unknownReason]);
    }

    public function testOfficeInAStructureAbsentFromTheCorporationAssetsLeavesTheStationUnresolved(): void
    {
        $office = $this->cacheOffice(1_129_399_999_998, 'item');
        $this->cacheContainer(self::ISHTAR_A, $office);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, 1_129_399_999_998));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testStructureParentsOfOfficesAreReadInOneLookup(): void
    {
        $structure = $this->cacheStructure();
        $this->cacheContainer(self::ISHTAR_A, $this->cacheOffice($structure, 'item'));
        $this->cacheContainer(self::ISHTAR_B, $this->cacheOffice($structure, 'item'));
        $project = $this->project();
        $project->placeContainerAt(self::ISHTAR_A, $structure);
        $project->placeContainerAt(self::ISHTAR_B, self::STATION_B);
        $this->itemIdLookups = 0;

        $this->readings->of($project);

        self::assertLessThanOrEqual(2, $this->itemIdLookups);
    }

    public function testCyclicStorageChainLeavesTheStationUnresolved(): void
    {
        $first = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $second = $this->cacheContainer('Loop', $first);
        $this->relocate($first, $second);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved'], [$reading->status, $reading->unknownReason]);
    }

    public function testResolvedAssetAtTheStationWinsOverASameNamedAssetWithAnUnresolvedStation(): void
    {
        $resolved = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $resolved, 'Tritanium');
        $unresolved = $this->cacheContainer(self::ISHTAR_A, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 700, $unresolved, 'Pyerite');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(ProjectContainerReading::STATUS_KNOWN, $reading->status);
        self::assertSame([[self::TRITANIUM, 'Tritanium', 50]], $this->articlesOf($reading));
    }

    public function testArticleWithoutATypeNameKeepsANullTypeName(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::ZYDRINE, 8, $ishtarA, null);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame([[self::ZYDRINE, null, 8]], $this->articlesOf($reading));
    }

    public function testContainerWithoutAnyVisibleAssetOfThatNameIsNotFound(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_not_found', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testContainerInADivisionTheOwnerCannotSeeIsReportedAsHidden(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA, 'CorpSAG5');
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testMissingContainerIsReportedStaleWhenTheCorporationAssetsAreOlderThan48Hours(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'corporation_assets_stale', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOwnerWithoutCorporationMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->ownerHasCorporation = false;

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'owner_without_corporation', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testCorporationWithoutConnectedDirectorMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->directorConnected = false;

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'no_director', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testCorporationAssetsNeverSynchronizedMakeTheReadingUnknown(): void
    {
        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A, withoutAssets: true));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'corporation_assets_not_synced', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testOwnerSeeingNoDivisionMakesTheReadingUnknown(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->visibleDivisions = [];

        $reading = $this->soleReading($this->projectWithContainerAt(self::ISHTAR_A, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'no_visible_division', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
    }

    public function testEachContainerOfTheProjectIsReadAtItsOwnStationInNameOrder(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $ishtarB = $this->cacheContainer(self::ISHTAR_B, $this->officeAtStationB);
        $this->cacheItem(self::PYERITE, 12, $ishtarB, 'Pyerite');
        $project = $this->project();
        $project->placeContainerAt(self::ISHTAR_B, self::STATION_B);
        $project->placeContainerAt(self::ISHTAR_A, self::STATION_A);

        $readings = $this->readings->of($project);

        self::assertSame(
            [
                [self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::ISHTAR_B, self::STATION_B, ProjectContainerReading::STATUS_KNOWN, [[self::PYERITE, 'Pyerite', 12]]],
            ],
            array_map(fn (ProjectContainerReading $reading): array => [$reading->containerName, $reading->locationId, $reading->status, $this->articlesOf($reading)], $readings),
        );
    }

    public function testContainerWithoutLocationIsReadByNameWhateverTheStation(): void
    {
        $ishtarA = $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 50, $ishtarA, 'Tritanium');
        $bulk = $this->cacheContainer('Vrac', $this->officeAtStationA);
        $this->cacheItem(self::PYERITE, 3, $bulk, 'Pyerite');
        $project = $this->project();
        $project->placeContainerAt(self::ISHTAR_A, self::STATION_A);
        $project->declareContainers([self::ISHTAR_A, 'Vrac']);

        $readings = $this->readings->of($project);

        self::assertSame(
            [
                [self::ISHTAR_A, self::STATION_A, ProjectContainerReading::STATUS_KNOWN, [[self::TRITANIUM, 'Tritanium', 50]]],
                ['Vrac', null, ProjectContainerReading::STATUS_KNOWN, [[self::PYERITE, 'Pyerite', 3]]],
            ],
            array_map(fn (ProjectContainerReading $reading): array => [$reading->containerName, $reading->locationId, $reading->status, $this->articlesOf($reading)], $readings),
        );
    }

    public function testProjectWithoutContainerHasNoReading(): void
    {
        $this->cacheContainer(self::ISHTAR_A, $this->officeAtStationA);

        self::assertSame([], $this->readings->of($this->project()));
    }

    public function testUnlocatedContainerIsReadAtEachStationHoldingAssetsOfItsNameAndEmptyAtTheOtherPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
        self::assertSame([self::STOCK_P, self::STOCK_P, self::STOCK_P], array_map(static fn (ProjectContainerReading $reading): string => $reading->containerName, $readings));
    }

    public function testContainerReadingsEndpointKeepsOneReadingWithoutLocationForTheWholeStock(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);

        $readings = $this->readings->of($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 80]]]], $this->summaryOf($readings));
    }

    public function testStockOfAnUnlocatedContainerAtThreeStationsGivesOneReadingPerStationAndTheEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $this->cacheStockP(self::STATION_D, [self::TRITANIUM => 10], $this->cacheOffice(self::STATION_D));

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
                [self::STATION_D, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 10]]],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testSameNamedAssetsOfTwoVisibleDivisionsAtOneStationAreAddedUpInTheStationReading(): void
    {
        $this->visibleDivisions = [2, 3];
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10], null, 'CorpSAG2');
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 5], null, 'CorpSAG3');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 15]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testAssetWhoseStationIsUnresolvedGivesAnUnknownReadingWithoutLocationAndNoEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $unresolved = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $unresolved, 'Pyerite');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [null, ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testEmptyCopyWithAnUnresolvedStationLeavesTheOtherStationsKnownAndTheEmptyPlanStationFilled(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testOnlyEmptyCopyWithAnUnresolvedStationReadsEveryPlanStationAsEmpty(): void
    {
        $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, []],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testEmptyAndFilledCopiesWithUnresolvedStationsGiveOneUnknownReadingForTheFilledOne(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->cacheContainer(self::STOCK_P, 1_129_399_999_998);
        $filled = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $filled, 'Pyerite');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [null, ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testUnlocatedContainerWithoutAnyAssetOfItsNameGivesNoReading(): void
    {
        $this->cacheContainer('Spare', $this->officeAtStationA);

        self::assertSame([], $this->readings->byStation($this->projectWithUnlocatedStockP()));
    }

    public function testUnlocatedContainerIsStillUnknownWithoutLocationWhenNoDirectorIsConnected(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $this->directorConnected = false;

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'no_director', null]], $this->summaryOf($readings));
    }

    public function testUnlocatedContainerInAHiddenDivisionStaysUnknownWithoutLocation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30], null, 'CorpSAG5');
        $this->cacheContainer('Spare', $this->officeAtStationA);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null]], $this->summaryOf($readings));
    }

    public function testLocatedContainerAtAStationAddsUpTheUnlocatedContainerShareOfThatStation(): void
    {
        $magA = $this->cacheContainer(self::MAG_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 20, $magA, 'Tritanium');
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 50]);
        $project = $this->projectWithUnlocatedStockP();
        $project->placeContainerAt(self::MAG_A, self::STATION_A);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 50]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testStationOfALocatedContainerThatIsAtAnotherStationKeepsItsReasonWhateverTheUnlocatedShare(): void
    {
        $this->cacheContainer(self::MAG_A, $this->officeAtStationB);
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 10]);
        $project = $this->projectWithUnlocatedStockP();
        $project->placeContainerAt(self::MAG_A, self::STATION_A);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_UNKNOWN, 'container_at_another_station', null],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testProjectWithoutUnlocatedContainerIsReadByStationExactlyAsByContainer(): void
    {
        $magA = $this->cacheContainer(self::MAG_A, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 20, $magA, 'Tritanium');
        $project = $this->projectWithContainerAt(self::MAG_A, self::STATION_A);

        self::assertEquals($this->readings->of($project), $this->readings->byStation($project));
        self::assertSame([[self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 20]]]], $this->summaryOf($this->readings->byStation($project)));
    }

    public function testUnlocatedContainerNotFoundNextToOneFoundStillFillsTheEmptyPlanStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $project = $this->projectWithUnlocatedStockP();
        $project->declareContainers([self::STOCK_P, 'Absent']);

        $readings = $this->readings->byStation($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testStockArrivedAtTheStationIsReadAsTheWholeContentsOfThatStation(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 80]);

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 80]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
    }

    public function testTwoUnlocatedContainersAtTheSameStationAreAddedUpByTypeUnderTheFirstContainerInKeyOrder(): void
    {
        $stockP = $this->cacheContainer(self::STOCK_P, $this->officeAtStationA);
        $this->cacheItem(self::TRITANIUM, 30, $stockP, 'Tritanium');
        $this->cacheItem(self::PYERITE, 7, $stockP, 'Pyerite');
        $stockQ = $this->cacheContainer(self::STOCK_Q, $this->officeAtStationA);
        $this->cacheItem(self::ZYDRINE, 9, $stockQ, 'Zydrine');
        $this->cacheItem(self::PYERITE, 5, $stockQ, 'Pyerite');
        $this->cacheItem(self::TRITANIUM, 4, $stockQ, 'Tritanium');
        $project = $this->project();
        $project->declareContainers([self::STOCK_Q, self::STOCK_P]);

        $readings = $this->readings->byStation($project);

        $stationReading = $this->readingAt($readings, self::STATION_A);
        self::assertSame(
            [[self::TRITANIUM, 'Tritanium', 34], [self::PYERITE, 'Pyerite', 12], [self::ZYDRINE, 'Zydrine', 9]],
            array_map(static fn (ProjectContainerContent $content): array => [$content->typeId, $content->typeName, $content->quantity], $stationReading->contents),
        );
        self::assertSame(self::STOCK_P, $stationReading->containerName);
        self::assertSame($this->containerIdOf($project, self::STOCK_P), $stationReading->containerId);
    }

    public function testPlanStationWithoutLocationGetsNoEmptyReading(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $planStructureWithoutLocation = $this->structure('Structure N', null, 30_000_004);
        $readings = $this->readingsOver($this->stationsOf(
            [$this->planStructureA, $planStructureWithoutLocation],
            [$this->planStructureA->getId()->toRfc4122(), $planStructureWithoutLocation->getId()->toRfc4122()],
        ));

        self::assertSame(
            [[self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]]],
            $this->summaryOf($readings->byStation($this->projectWithUnlocatedStockP())),
        );
    }

    public function testUnlocatedContainerWithoutAssetIsReportedStaleWhenTheCorporationAssetsAreOlderThan48Hours(): void
    {
        $this->assetsSyncedAt = new \DateTimeImmutable('-'.self::STALE_HOURS.' hours');

        $readings = $this->readings->byStation($this->projectWithUnlocatedStockP());

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'corporation_assets_stale', null]], $this->summaryOf($readings));
    }

    public function testTwoUnlocatedContainersWithAnUnresolvedAssetGiveOneReadingWithoutLocation(): void
    {
        $unresolvedP = $this->cacheContainer(self::STOCK_P, 1_129_399_999_999);
        $this->cacheItem(self::PYERITE, 50, $unresolvedP, 'Pyerite');
        $unresolvedQ = $this->cacheContainer(self::STOCK_Q, 1_129_399_999_998);
        $this->cacheItem(self::ZYDRINE, 20, $unresolvedQ, 'Zydrine');
        $project = $this->project();
        $project->declareContainers([self::STOCK_P, self::STOCK_Q]);

        $readings = $this->readings->byStation($project);

        self::assertSame([[null, ProjectContainerReading::STATUS_UNKNOWN, 'station_unresolved', null]], $this->summaryOf($readings));
    }

    public function testStationShareAndEmptyPlanStationCarryTheContainerIdAndTheAssetsSynchronizationDate(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 30]);
        $project = $this->projectWithUnlocatedStockP();
        $containerId = $this->containerIdOf($project, self::STOCK_P);

        $readings = $this->readings->byStation($project);

        $stationShare = $this->readingAt($readings, self::STATION_A);
        $emptyPlanStation = $this->readingAt($readings, self::STATION_C);
        self::assertSame($containerId, $stationShare->containerId);
        self::assertSame($this->assetsSyncedAt, $stationShare->assetsSyncedAt);
        self::assertSame($containerId, $emptyPlanStation->containerId);
        self::assertSame($this->assetsSyncedAt, $emptyPlanStation->assetsSyncedAt);
    }

    private function readingAt(array $readings, int $locationId): ProjectContainerReading
    {
        foreach ($readings as $reading) {
            if ($reading->locationId === $locationId) {
                return $reading;
            }
        }

        self::fail(\sprintf('No reading at station %d.', $locationId));
    }

    private function containerIdOf(IndustryProject $project, string $name): string
    {
        foreach ($project->getContainers() as $container) {
            if ($container->getName() === $name) {
                return $container->getId()->toRfc4122();
            }
        }

        self::fail(\sprintf('No container named %s.', $name));
    }
}
