<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Service\Industry\Project\ProjectContainerReading;
use App\Service\Industry\Project\ProjectContainerReadings;
use App\Service\Industry\Project\ProjectContainerService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectContainerReadings::class)]
#[CoversClass(ProjectContainerService::class)]
#[Group('issue-1569')]
final class ProjectContainerNamedReadTest extends TestCase
{
    use BuildsProjectContainerAssetCache;

    private const int NOISE_CONTAINERS = 12;
    private const string GHOST = 'Ghost box';
    private const string SUB_CONTAINER_NAME = 'Sub';

    public function testReadingOfTheProjectContainerSumsItsContentsAndThoseOfItsSubContainerWithoutReadingTheHangar(): void
    {
        $this->cacheNoise();
        $stockP = $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100, self::PYERITE => 50]);
        $sub = $this->cacheItem(self::STATION_CONTAINER, 1, $stockP, 'Station Container', self::SUB_CONTAINER_NAME);
        $this->cacheItem(self::TRITANIUM, 20, $sub, 'Tritanium');

        $reading = $this->soleReading($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame(
            [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 120], [self::PYERITE, 'Pyerite', 50]]],
            [$reading->locationId, $reading->status, $reading->unknownReason, $this->articlesOf($reading)],
        );
        self::assertSame([0, 1], [$this->hangarReads, $this->namedReads]);
    }

    public function testContainerStockSumsTheTypesAndListsTheFourContentItemIdsWithoutReadingTheHangar(): void
    {
        $this->cacheNoise();
        $stockP = $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100, self::PYERITE => 50]);
        $sub = $this->cacheItem(self::STATION_CONTAINER, 1, $stockP, 'Station Container', self::SUB_CONTAINER_NAME);
        $this->cacheItem(self::TRITANIUM, 20, $sub, 'Tritanium');

        $stock = $this->containerService->containerStockOf($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertNull($stock->unknownReason);
        self::assertSame([self::TRITANIUM => 120, self::PYERITE => 50], $stock->quantitiesByTypeId);
        self::assertCount(4, $stock->contentItemIds);
        self::assertSame([], $stock->missingContainerNames);
        self::assertSame(0, $this->hangarReads);
    }

    public function testContainerWithoutStationIsReadAtEachStationAndItsStockAddsUpWithoutReadingTheHangar(): void
    {
        $this->cacheNoise();
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100]);
        $this->cacheStockP(self::STATION_B, [self::TRITANIUM => 30]);
        $project = $this->projectWithUnlocatedStockP();

        $readings = $this->readings->byStation($project);
        $stock = $this->containerService->containerStockOf($project);

        self::assertSame(
            [
                [self::STATION_A, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 100]]],
                [self::STATION_B, ProjectContainerReading::STATUS_KNOWN, null, [[self::TRITANIUM, 'Tritanium', 30]]],
                [self::STATION_C, ProjectContainerReading::STATUS_KNOWN, null, []],
            ],
            $this->summaryOf($readings),
        );
        self::assertSame([self::TRITANIUM => 130], $stock->quantitiesByTypeId);
        self::assertSame(0, $this->hangarReads);
    }

    public function testContainerStoredUnderAnUpperCaseNameWithBorderSpacesIsFoundByTheProjectName(): void
    {
        $container = $this->cacheItem(self::STATION_CONTAINER, 1, $this->officeAtStationA, 'Station Container', ' STOCK P ', 'CorpSAG2');
        $this->cacheItem(self::PYERITE, 15, $container, 'Pyerite');

        $reading = $this->soleReading($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_KNOWN, [[self::PYERITE, 'Pyerite', 15]]], [$reading->status, $this->articlesOf($reading)]);
        self::assertSame(0, $this->hangarReads);
    }

    public function testContainerNamedOnlyInAHiddenDivisionIsReportedHiddenWithoutReadingTheHangar(): void
    {
        $this->cacheNoise();
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100], null, 'CorpSAG5');

        $reading = $this->soleReading($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame(
            [ProjectContainerReading::STATUS_UNKNOWN, 'container_in_hidden_division', null],
            [$reading->status, $reading->unknownReason, $reading->contents],
        );
        self::assertSame(0, $this->hangarReads);
    }

    public function testContainerNamedInAVisibleAndInAHiddenDivisionCountsOnlyTheVisibleOne(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100]);
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 7_000], null, 'CorpSAG5');

        $reading = $this->soleReading($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_KNOWN, [[self::TRITANIUM, 'Tritanium', 100]]], [$reading->status, $this->articlesOf($reading)]);
        self::assertSame(0, $this->hangarReads);
    }

    public function testStockNamesTheMissingContainerAmongTwoDeclaredNames(): void
    {
        $this->cacheNoise();
        $this->cacheStockP(self::STATION_A, [self::PYERITE => 50]);
        $project = $this->projectWithUnlocatedStockP();
        $project->setContainerNames([self::STOCK_P, self::GHOST]);

        $stock = $this->containerService->containerStockOf($project);

        self::assertSame([self::PYERITE => 50], $stock->quantitiesByTypeId);
        self::assertSame([self::GHOST], $stock->missingContainerNames);
        self::assertSame(0, $this->hangarReads);
    }

    public function testWithoutConnectedDirectorNoNamedAssetIsRead(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100]);
        $this->directorConnected = false;

        $reading = $this->soleReading($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame([ProjectContainerReading::STATUS_UNKNOWN, 'no_director'], [$reading->status, $reading->unknownReason]);
        self::assertSame([0, 0], [$this->hangarReads, $this->namedReads]);
    }

    public function testOwnerWithoutCorporationReadsNoAsset(): void
    {
        $this->cacheStockP(self::STATION_A, [self::TRITANIUM => 100]);
        $this->ownerHasCorporation = false;

        $stock = $this->containerService->containerStockOf($this->projectWithContainerAt(self::STOCK_P, self::STATION_A));

        self::assertSame('owner_without_corporation', $stock->unknownReason);
        self::assertSame([0, 0], [$this->hangarReads, $this->namedReads]);
    }

    private function cacheNoise(): void
    {
        for ($index = 0; $index < self::NOISE_CONTAINERS; ++$index) {
            $noise = $this->cacheContainer('Noise '.$index, $this->officeAtStationA);
            $this->cacheItem(self::ZYDRINE, 900 + $index, $noise, 'Zydrine');
        }
    }
}
