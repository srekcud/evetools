<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Blueprint;

use App\Entity\Character;
use App\Entity\OwnedBlueprint;
use App\Entity\User;
use App\Service\Industry\Blueprint\BlueprintLibraryQuery;
use App\Service\Industry\Blueprint\BlueprintLibraryReader;
use App\Service\Industry\Blueprint\BlueprintLibraryRow;
use App\Service\TypeNameResolver;
use App\Tests\Unit\Service\ESI\BuildsCorporationDirectorAccess;
use App\Tests\Unit\Service\Industry\ResolvesTypeNamesFromSde;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(BlueprintLibraryReader::class)]
#[CoversClass(BlueprintLibraryQuery::class)]
#[Group('issue-2073')]
final class BlueprintLibraryReaderPageTest extends TestCase
{
    use BuildsBlueprintLibrary;
    use BuildsCorporationDirectorAccess;
    use ResolvesTypeNamesFromSde;

    private const int MANUFACTURING_ACTIVITY_ID = 1;
    private const int DRAKE_TYPE_ID = 24_698;
    private const int FIRST_ITEM_ID = 9_000;
    private const int COPY_RUNS = 10;
    private const int STACK_SIZE = 5;
    private const int ECLAIR_BLUEPRINT = 31_000;

    private Character $main;
    private User $user;

    protected function setUp(): void
    {
        $this->main = $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE]);
        $this->user = $this->userOf(self::MAIN_USER_ID, $this->main);
    }

    public function testAPageHoldsAtMostThePageSizeAndReportsTheTotalAndThePageCount(): void
    {
        $reader = $this->readerOver($this->personalOriginals(self::DRAKE_BLUEPRINT, 250));

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(page: 3));

        self::assertCount(50, $library->rows);
        self::assertSame(250, $library->total);
        self::assertSame(3, $library->page);
        self::assertSame(3, $library->pageCount);
    }

    public function testAPageBeyondTheLastOneAnswersTheLastPage(): void
    {
        $reader = $this->readerOver($this->personalOriginals(self::DRAKE_BLUEPRINT, 101));

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(page: 9));

        self::assertSame(2, $library->page);
        self::assertCount(1, $library->rows);
    }

    public function testAnEmptyLibraryHasOneEmptyPage(): void
    {
        $library = $this->readerOver([])->readFor($this->user);

        self::assertSame([], $library->rows);
        self::assertSame(0, $library->total);
        self::assertSame(1, $library->page);
        self::assertSame(1, $library->pageCount);
        self::assertSame(['bpo' => 0, 'bpc' => 0, 'bpr' => 0], $library->countByKind);
    }

    public function testPagesFollowTheSortOrderOfTheWholeLibrary(): void
    {
        $blueprints = [
            ...$this->personalOriginals(self::VEXOR_BLUEPRINT, 100),
            $this->personalBlueprint($this->main, 8_000, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
        ];
        $reader = $this->readerOver($blueprints);

        $first = $reader->readFor($this->user, new BlueprintLibraryQuery(page: 1));
        $second = $reader->readFor($this->user, new BlueprintLibraryQuery(page: 2));

        self::assertSame('Drake Blueprint', $first->rows[0]->name);
        self::assertSame(['Vexor Blueprint'], array_values(array_unique(array_map(static fn (BlueprintLibraryRow $row): string => $row->name, $second->rows))));
    }

    public function testTheKindCountsIgnoreTheKindFilterAndCountTheStackedOriginals(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_001, self::DRAKE_BLUEPRINT, self::STACK_SIZE, -1, 10, 20),
            $this->personalBlueprint($this->main, 9_002, self::VEXOR_BLUEPRINT, -2, self::COPY_RUNS, 2, 4),
            $this->personalBlueprint($this->main, 9_003, self::RIFTER_BLUEPRINT, -2, self::COPY_RUNS, 2, 4),
            $this->personalBlueprint($this->main, 9_004, self::COMPOSITE_REACTION_FORMULA, -1, -1, 0, 0),
        ], [self::COMPOSITE_REACTION_FORMULA]);

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(kinds: ['bpc']));

        self::assertSame(['bpo' => self::STACK_SIZE, 'bpc' => 2, 'bpr' => 1], $library->countByKind);
        self::assertSame(['bpc'], array_values(array_unique(array_map(static fn (BlueprintLibraryRow $row): string => $row->kind, $library->rows))));
        self::assertSame(2, $library->total);
    }

    public function testTheSearchMatchesTheNameWithoutCaseAndNarrowsTheKindCounts(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_011, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
            $this->personalBlueprint($this->main, 9_012, self::VEXOR_BLUEPRINT, -2, self::COPY_RUNS, 2, 4),
        ]);

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(search: 'vEXo'));

        self::assertSame([self::VEXOR_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $library->rows));
        self::assertSame(['bpo' => 0, 'bpc' => 1, 'bpr' => 0], $library->countByKind);
    }

    public function testTheSearchIgnoresAccentsInTheNameAndInTheSearch(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_051, self::ECLAIR_BLUEPRINT, -1, -1, 3, 6),
            $this->personalBlueprint($this->main, 9_052, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
        ]);

        foreach (['eclair', 'ÉCLAIR', 'éclair'] as $search) {
            $library = $reader->readFor($this->user, new BlueprintLibraryQuery(search: $search));

            self::assertSame([self::ECLAIR_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $library->rows), $search);
        }
    }

    public function testTheScopeFilterKeepsOnlyThePersonalOrOnlyTheCorporationBlueprints(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_021, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
            $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 9_022, self::VEXOR_BLUEPRINT, -2, self::COPY_RUNS, 2, 4, 3),
        ]);

        $personal = $reader->readFor($this->user, new BlueprintLibraryQuery(scope: 'personal'));
        $corporation = $reader->readFor($this->user, new BlueprintLibraryQuery(scope: 'corporation'));

        self::assertSame([self::DRAKE_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $personal->rows));
        self::assertSame([self::VEXOR_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $corporation->rows));
    }

    public function testTheRunningJobFilterKeepsOnlyTheBlueprintsHeldByAJob(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_031, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
            $this->personalBlueprint($this->main, 9_032, self::VEXOR_BLUEPRINT, -1, -1, 4, 8),
        ], itemIdsWithJobInProgress: [9_032]);

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(usedByRunningJobOnly: true));

        self::assertSame([self::VEXOR_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $library->rows));
        self::assertTrue($library->rows[0]->usedByRunningJob);
    }

    public function testTheProductFilterKeepsTheBlueprintsOfTheRequestedProductsWithTheirProduct(): void
    {
        $reader = $this->readerOver([
            $this->personalBlueprint($this->main, 9_041, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
            $this->personalBlueprint($this->main, 9_042, self::DRAKE_BLUEPRINT, -2, self::COPY_RUNS, 6, 12),
            $this->personalBlueprint($this->main, 9_043, self::VEXOR_BLUEPRINT, -1, -1, 4, 8),
        ]);

        $library = $reader->readFor($this->user, new BlueprintLibraryQuery(productTypeIds: [self::DRAKE_TYPE_ID]));

        self::assertSame([self::DRAKE_BLUEPRINT, self::DRAKE_BLUEPRINT], array_map(static fn (BlueprintLibraryRow $row): int => $row->typeId, $library->rows));
        self::assertSame([self::DRAKE_TYPE_ID, self::DRAKE_TYPE_ID], array_map(static fn (BlueprintLibraryRow $row): ?int => $row->productTypeId, $library->rows));
        self::assertSame(2, $library->total);
    }

    public function testRowsOfThePageCarryTheirProductAndRowsOfOtherPagesAreNotResolved(): void
    {
        $reader = $this->readerOver($this->personalOriginals(self::DRAKE_BLUEPRINT, 3));

        $library = $reader->readFor($this->user);

        self::assertSame([self::DRAKE_TYPE_ID, self::DRAKE_TYPE_ID, self::DRAKE_TYPE_ID], array_map(static fn (BlueprintLibraryRow $row): ?int => $row->productTypeId, $library->rows));
        self::assertSame(['Drake', 'Drake', 'Drake'], array_map(static fn (BlueprintLibraryRow $row): ?string => $row->productName, $library->rows));
    }

    /** @return list<OwnedBlueprint> */
    private function personalOriginals(int $typeId, int $howMany): array
    {
        return array_map(
            fn (int $index): OwnedBlueprint => $this->personalBlueprint($this->main, self::FIRST_ITEM_ID + $index, $typeId, -1, -1, 10, 20),
            range(1, $howMany),
        );
    }

    /**
     * @param list<OwnedBlueprint> $blueprints
     * @param list<int> $reactionFormulaTypeIds
     * @param list<int> $itemIdsWithJobInProgress
     */
    private function readerOver(array $blueprints, array $reactionFormulaTypeIds = [], array $itemIdsWithJobInProgress = []): BlueprintLibraryReader
    {
        $this->corporationMember(self::MAIN_CORPORATION_ID, ['Director']);

        return new BlueprintLibraryReader(
            $this->repositoryHolding($blueprints),
            $this->visibilityOf([self::MAIN_CORPORATION_ID => [3]]),
            $this->corporationDirectorAccess(),
            new TypeNameResolver($this->sdeTypeRepositoryKnowing(self::BLUEPRINT_NAMES + [self::DRAKE_TYPE_ID => 'Drake', self::ECLAIR_BLUEPRINT => 'Éclair Blueprint'])),
            $this->jobsInProgressOn($itemIdsWithJobInProgress),
            $this->divisionsNamed(),
            $this->reactionFormulas($reactionFormulaTypeIds),
            $this->productsOf([
                self::DRAKE_BLUEPRINT . '-' . self::MANUFACTURING_ACTIVITY_ID => self::DRAKE_TYPE_ID,
            ]),
        );
    }
}
