<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Industry\Application\InventionCatalog;
use App\Industry\Application\ProductionPlanning;
use App\Repository\IndustryUserSettingsRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\ProjectProductionPlanning;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProjectProductionPlanning::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-2185')]
final class ProjectProductionPlanningSdeReadsTest extends TestCase
{
    use BuildsProjectServiceOnGoldenSde;

    private const int CAPITAL_PROPULSION_ENGINE = 21009;
    private const int CAPITAL_ARMOR_PLATES = 21017;

    private InventionCatalog&MockObject $inventions;
    private ReadScopeMemory $memory;
    private ProjectProductionPlanning $planning;

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
        $this->inventions = $this->createMock(InventionCatalog::class);
        $this->memory = new ReadScopeMemory();
        $this->planning = new ProjectProductionPlanning(
            new ProductionPlanning($this->blueprintCatalog, InMemorySystemCostIndices::none(), new InMemoryRigCategories()),
            new InMemoryUserProductionStructures([self::OWNER_ID => []]),
            $this->entityManager,
            $this->inventions,
            $this->productRepositoryOnGoldenSde(),
            $this->contributionRepository,
            $this->createStub(IndustryUserSettingsRepository::class),
            $this->createStub(OriginalBlueprintFinder::class),
            InMemoryDecryptors::none(),
            $this->memory,
        );
    }

    public function testManyItemsOfOneProductWithoutInventionAskTheInventionOfThatProductOnce(): void
    {
        $this->inventions->expects(self::once())->method('inventionOf')->with(self::CAPITAL_PROPULSION_ENGINE, null)->willReturn(null);
        $project = $this->soloProjectOf([
            [self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10],
            [self::CAPITAL_PROPULSION_ENGINE, 2, 5, 10],
            [self::CAPITAL_PROPULSION_ENGINE, 3, 8, 10],
        ]);

        $this->planning->planOf($project, $this->owner);
    }

    public function testEachDistinctProductAsksItsInventionOnce(): void
    {
        $asked = [];
        $this->inventions->method('inventionOf')->willReturnCallback(function (int $typeId) use (&$asked): null {
            $asked[] = $typeId;

            return null;
        });
        $project = $this->soloProjectOf([
            [self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10],
            [self::CAPITAL_ARMOR_PLATES, 1, 4, 8],
            [self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10],
            [self::CAPITAL_ARMOR_PLATES, 1, 4, 8],
        ]);

        $this->planning->planOf($project, $this->owner);

        self::assertSame([self::CAPITAL_PROPULSION_ENGINE, self::CAPITAL_ARMOR_PLATES], $asked);
    }

    public function testTwoPlansOfTheSameReadScopeAskTheInventionOfTheProductOnce(): void
    {
        $this->inventions->expects(self::once())->method('inventionOf')->with(self::CAPITAL_PROPULSION_ENGINE, null)->willReturn(null);
        $project = $this->soloProjectOf([[self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10]]);

        $this->memory->within(function () use ($project): void {
            $this->planning->planOf($project, $this->owner);
            $this->planning->planOf($project, $this->owner);
        });
    }

    public function testTheInventionOfAProductIsAskedAgainInANewReadScope(): void
    {
        $this->inventions->expects(self::exactly(2))->method('inventionOf')->willReturn(null);
        $project = $this->soloProjectOf([[self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10]]);

        $this->memory->within(fn (): mixed => $this->planning->planOf($project, $this->owner));
        $this->memory->within(fn (): mixed => $this->planning->planOf($project, $this->owner));
    }

    public function testTheSameProductFromAnotherRelicAsksItsOwnInventionInTheReadScope(): void
    {
        $asked = [];
        $this->inventions->method('inventionOf')->willReturnCallback(function (int $typeId, ?int $source) use (&$asked): null {
            $asked[] = [$typeId, $source];

            return null;
        });
        $firstRelic = $this->soloProjectOf([[self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10]]);
        $firstRelic->getItems()->first()->setInventionSourceTypeId(11);
        $secondRelic = $this->soloProjectOf([[self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10]]);
        $secondRelic->getItems()->first()->setInventionSourceTypeId(12);
        $withoutRelic = $this->soloProjectOf([[self::CAPITAL_PROPULSION_ENGINE, 1, 5, 10]]);

        $this->memory->within(function () use ($firstRelic, $secondRelic, $withoutRelic): void {
            foreach ([$firstRelic, $secondRelic, $withoutRelic, $firstRelic] as $project) {
                $this->planning->planOf($project, $this->owner);
            }
        });

        self::assertSame([[self::CAPITAL_PROPULSION_ENGINE, 11], [self::CAPITAL_PROPULSION_ENGINE, 12], [self::CAPITAL_PROPULSION_ENGINE, null]], $asked);
    }
}
