<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Repository\CachedAssetRepository;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryStructureConfigRepository;
use App\Service\Industry\Project\ChainRecipeIngredients;
use App\Service\Industry\Project\IntermediateStockProposalLine;
use App\Service\Industry\Project\IntermediateStockProposer;
use App\Service\Industry\Project\OwnStockSupplyGuard;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectContainerService;
use App\Service\Industry\Project\ProjectContainerStock;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Industry\Project\ProjectStockNetting;
use App\Service\Industry\Project\StartedJobConsumptionReader;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Support\LocatedQuantities;
use App\Tests\Unit\Support\StubsPersonalStockReader;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntermediateStockProposer::class)]
#[CoversClass(OwnStockSupplyGuard::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1829')]
final class IntermediateStockProposerNettedPlanTest extends TestCase
{
    use BuildsLaunchedJobNeeds;
    use BuildsProjectServiceOnGoldenSde;
    use StubsPersonalStockReader;

    private const int PROJECT_MATERIAL_EFFICIENCY = 10;
    private const int PROJECT_TIME_EFFICIENCY = 20;

    private IndustryProject $project;
    private array $containerQuantitiesByTypeId = [];
    private array $personalQuantitiesByTypeId = [];

    protected function setUp(): void
    {
        $this->setUpGoldenSde();
        $this->project = $this->soloProjectOf([[self::FERNITE_CARBIDE, 10, self::PROJECT_MATERIAL_EFFICIENCY, self::PROJECT_TIME_EFFICIENCY]]);
        $this->project->declareContainers(['Fernite stock']);
        $this->projectService->buildBom($this->project, $this->owner);
    }

    public function testInputOfAnIntermediateCoveredByTheContainerIsProposedForItsNettedRequirementAndTheCoveredIntermediateIsNotListed(): void
    {
        $this->containerQuantitiesByTypeId = [self::FERNITE_ALLOY => 1_000];
        $this->personalQuantitiesByTypeId = [self::HYDROGEN_FUEL_BLOCK => 500];

        self::assertSame([], $this->proposedFiguresOf(self::FERNITE_ALLOY));
        self::assertSame([[80, 80, 500, 80]], $this->proposedFiguresOf(self::HYDROGEN_FUEL_BLOCK));
        self::assertSame([1_000, 120], [$this->ferniteAlloy()->getRequiredQuantity(), $this->hydrogenFuelBlock()->getRequiredQuantity()]);
    }

    #[DataProvider('ferniteAlloyStocks')]
    public function testFerniteAlloyProposalFollowsTheNettedPlanOfTheContainer(int $containerQuantity, int $personalQuantity, array $expectedDemandRemainingStockAndProposed): void
    {
        $this->containerQuantitiesByTypeId = [self::FERNITE_ALLOY => $containerQuantity];
        $this->personalQuantitiesByTypeId = [self::FERNITE_ALLOY => $personalQuantity];

        self::assertSame($expectedDemandRemainingStockAndProposed, $this->proposedFiguresOf(self::FERNITE_ALLOY));
    }

    public static function ferniteAlloyStocks(): array
    {
        return [
            'container covers the line' => [1_000, 500, []],
            'partial container alone' => [300, 0, [[1_100, 800, 300, 300]]],
            'partial container and hangar' => [300, 500, [[1_100, 800, 800, 800]]],
            'total stock above the netted remaining quantity' => [600, 100, [[1_000, 400, 700, 700]]],
            'proposed quantity capped at the persisted remaining quantity' => [300, 900, [[1_100, 800, 1_200, 1_000]]],
        ];
    }

    public function testQuantityAlreadyFulfilledIsDeductedFromTheNettedRequirementOfTheProposal(): void
    {
        $this->containerQuantitiesByTypeId = [self::FERNITE_ALLOY => 1_000];
        $this->personalQuantitiesByTypeId = [self::HYDROGEN_FUEL_BLOCK => 500];
        $this->hydrogenFuelBlock()->setFulfilledQuantity(30);

        self::assertSame([[80, 50, 500, 50]], $this->proposedFiguresOf(self::HYDROGEN_FUEL_BLOCK));
    }

    public function testSupplyOfAnIntermediateCoveredByTheContainerIsRefused(): void
    {
        $this->containerQuantitiesByTypeId = [self::FERNITE_ALLOY => 1_000];
        $this->personalQuantitiesByTypeId = [self::FERNITE_ALLOY => 500];
        $guard = new OwnStockSupplyGuard($this->proposer());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('This line cannot be supplied from your own stock.');

        $guard->assertWithin($this->ferniteAlloy(), $this->owner, 1);
    }

    private function proposedFiguresOf(int $typeId): array
    {
        $proposal = $this->proposer()->proposalOf($this->project, $this->owner);

        self::assertSame('ready', $proposal->state);

        return array_values(array_map(
            static fn (IntermediateStockProposalLine $line): array => [$line->demandQuantity, $line->remainingQuantity, $line->stockQuantity, $line->proposedQuantity],
            array_filter($proposal->lines, static fn (IntermediateStockProposalLine $line): bool => $line->typeId === $typeId),
        ));
    }

    private function proposer(): IntermediateStockProposer
    {
        $assetRepository = $this->createStub(CachedAssetRepository::class);
        $assetRepository->method('hasPersonalAssetsOf')->willReturn(true);
        $assetRepository->method('getQuantitiesByUserWithLocations')->willReturnCallback(fn (User $user): array => LocatedQuantities::ofTotals($this->personalQuantitiesByTypeId));

        $containerService = $this->createStub(ProjectContainerService::class);
        $containerService->method('containerStockOf')->willReturnCallback(fn (): ProjectContainerStock => new ProjectContainerStock(null, $this->containerQuantitiesByTypeId));

        $chainRecipeIngredients = $this->createStub(ChainRecipeIngredients::class);
        $chainRecipeIngredients->method('producedIngredientsOf')->willReturnCallback(
            static fn (array $productTypeIds): array => (new InMemoryChainRecipeIngredients([]))->producedIngredientsOf($productTypeIds),
        );

        $structureConfigRepository = $this->createStub(IndustryStructureConfigRepository::class);
        $structureConfigRepository->method('findByUser')->willReturn([]);

        $bomLineRepository = $this->createStub(IndustryProjectBomLineRepository::class);
        $bomLineRepository->method('findJobLinesWithMatchesByProject')->willReturnCallback(fn (): array => $this->jobLinesOf($this->project));
        $memory = new ReadScopeMemory();
        $needsLoader = new ProjectJobMaterialNeedsLoader($this->projectService, $memory, $this->launchedJobNeeds($this->blueprintCatalog));

        return new IntermediateStockProposer(
            $assetRepository,
            $containerService,
            $this->contributionRepository,
            $chainRecipeIngredients,
            $this->personalStockReaderOn($assetRepository),
            $structureConfigRepository,
            new ProjectContainerFulfillment(
                $containerService,
                new StartedJobConsumptionReader($bomLineRepository, $this->launchedJobNeeds($this->blueprintCatalog)),
                $memory,
                new ProjectStockNetting($this->projectService, $needsLoader),
            ),
        );
    }

    private function ferniteAlloy(): IndustryProjectBomLine
    {
        return $this->lineOf($this->project, self::FERNITE_ALLOY, 'reaction', 'component');
    }

    private function hydrogenFuelBlock(): IndustryProjectBomLine
    {
        return $this->lineOf($this->project, self::HYDROGEN_FUEL_BLOCK, 'manufacturing', 'component');
    }
}
