<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\Sde\IndustryActivity;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Enum\IndustryActivityType;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\ProductionPlanning;
use App\Industry\Application\StructureTotalCostComparator;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Repository\IndustryProjectContributionRepository;
use App\Repository\IndustryUserSettingsRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivityRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\CreateProjectData;
use App\Service\Industry\InventorSkills;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectInventorSkills;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use App\Service\JitaMarketService;
use App\Tests\Unit\Industry\Application\Double\InMemoryAdjustedPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryItemVolumes;
use App\Tests\Unit\Industry\Application\Double\InMemoryJumpDistances;
use App\Tests\Unit\Industry\Application\Double\InMemoryMarketPrices;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Tests\Unit\Service\Industry\ProducerOfStub;

#[CoversClass(IndustryProjectService::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-411')]
final class IndustryProjectServiceOwnedEfficiencyTest extends TestCase
{
    private const int BLUEPRINT_TYPE_ID_OFFSET = 500_000;
    private const int BASE_TIME_SECONDS = 2_400;
    private const int MAX_PRODUCTION_LIMIT = 4;
    private const string OWNER_ID = '01890a5d-ac96-774b-bcce-b302099a8357';

    private const int TRITANIUM = 34;
    private const int PYERITE = 35;
    private const int SABRE = 22456;
    private const int THRASHER = 16242;
    private const int SABRE_RUNS = 10;

    private const array PRODUCT_NAMES = [self::SABRE => 'Sabre'];

    private const array BASE_QUANTITIES_PER_RUN = [self::SABRE => [self::TRITANIUM => 5_000]];

    private int $maxProductionLimit = self::MAX_PRODUCTION_LIMIT;

    #[Group('issue-2262')]
    public function testOwnedOriginalGivesItsEfficiencyToTheBomAndKeepsTheRunCap(): void
    {
        $project = $this->createSabreProject($this->finderOwning(self::use(9, 18, true)));

        self::assertSame(
            [['manufacturing', 4, 9, 18], ['manufacturing', 3, 9, 18], ['manufacturing', 3, 9, 18]],
            $this->manufacturingLines($project),
        );
    }

    public function testOwnedCopyGivesItsEfficiencyToTheBomButKeepsTheRunCap(): void
    {
        $project = $this->createSabreProject($this->finderOwning(self::use(8, 16, false)));

        self::assertSame(
            [['manufacturing', 4, 8, 16], ['manufacturing', 3, 8, 16], ['manufacturing', 3, 8, 16]],
            $this->manufacturingLines($project),
        );
    }

    public function testWithoutOwnedBlueprintTheBomKeepsTheEfficiencyOfTheItemAndTheRunCap(): void
    {
        $project = $this->createSabreProject($this->finderOwning(null));

        self::assertSame(
            [['manufacturing', 4, 2, 4], ['manufacturing', 3, 2, 4], ['manufacturing', 3, 2, 4]],
            $this->manufacturingLines($project),
        );
    }

    public function testTheItemOfTheProjectKeepsTheEfficiencyTheUserTyped(): void
    {
        $project = $this->createSabreProject($this->finderOwning(self::use(9, 18, true)));

        $item = $project->getItems()->first();
        self::assertSame([2, 4], [$item->getMeLevel(), $item->getTeLevel()]);
    }

    #[Group('issue-1450')]
    #[Group('issue-2262')]
    public function testOwnedOriginalVisibleToTheOwnerCapsTwentyEightRunsAndCopiesThemInLinesOfAtMostTheBlueprintCopyMaxRuns(): void
    {
        $this->maxProductionLimit = 10;

        $project = $this->createSabreProject($this->finderOwning(self::use(10, 20, true)), 28);

        self::assertSame(
            [['manufacturing', 10, 10, 20], ['manufacturing', 9, 10, 20], ['manufacturing', 9, 10, 20]],
            $this->manufacturingLines($project),
        );
        self::assertSame([[10, 10, 0, 0], [9, 9, 0, 0], [9, 9, 0, 0]], $this->copyLines($project));
    }

    #[Group('issue-2262')]
    public function testOwnedOriginalPlansTheSameCopyLinesAsNoOwnedBlueprint(): void
    {
        $withOriginal = $this->createSabreProject($this->finderOwning(self::use(9, 18, true)));
        $withoutBlueprint = $this->createSabreProject($this->finderOwning(null));

        self::assertSame($this->copyLines($withoutBlueprint), $this->copyLines($withOriginal));
        self::assertNotSame([], $this->copyLines($withOriginal));
    }

    #[Group('issue-1450')]
    public function testOwnedCopyVisibleToTheOwnerCapsTwentyEightRunsAndCopiesThemInLinesOfAtMostTheBlueprintCopyMaxRuns(): void
    {
        $this->maxProductionLimit = 10;

        $project = $this->createSabreProject($this->finderOwning(self::use(10, 20, false)), 28);

        self::assertSame(
            [['manufacturing', 10, 10, 20], ['manufacturing', 9, 10, 20], ['manufacturing', 9, 10, 20]],
            $this->manufacturingLines($project),
        );
        self::assertSame([[10, 10, 0, 0], [9, 9, 0, 0], [9, 9, 0, 0]], $this->copyLines($project));
    }

    private static function use(int $materialEfficiency, int $timeEfficiency, bool $original): OwnedBlueprintUse
    {
        return new OwnedBlueprintUse(new BlueprintEfficiency(new MaterialEfficiency($materialEfficiency), new TimeEfficiency($timeEfficiency)), $original);
    }

    private function finderOwning(?OwnedBlueprintUse $use): OriginalBlueprintFinder
    {
        $blueprintTypeId = self::SABRE + self::BLUEPRINT_TYPE_ID_OFFSET;
        $finder = $this->createStub(OriginalBlueprintFinder::class);
        $finder->method('bestUsesOwnedBy')->willReturn(null === $use ? [] : [$blueprintTypeId => $use]);

        return $finder;
    }

    private function createSabreProject(OriginalBlueprintFinder $originalBlueprintFinder, int $runs = self::SABRE_RUNS): IndustryProject
    {
        return $this->service($originalBlueprintFinder)->createProject($this->createUser(), new CreateProjectData(
            name: 'Owned efficiency',
            items: [['typeId' => self::SABRE, 'typeName' => 'Sabre', 'meLevel' => 2, 'teLevel' => 4, 'runs' => $runs]],
        ));
    }

    private function copyLines(IndustryProject $project): array
    {
        $copyLines = array_values(array_map(
            static fn (IndustryProjectBomLine $line): array => [$line->getRuns(), $line->getRequiredQuantity(), $line->getMeLevel(), $line->getTeLevel()],
            array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => $line->isJob() && $line->getActivityType() === 'copy'),
        ));
        rsort($copyLines);

        return $copyLines;
    }

    /**
     * @return list<array{string, int, int, int}> activity, runs, material efficiency, time efficiency
     */
    private function manufacturingLines(IndustryProject $project): array
    {
        return array_values(array_map(
            static fn (IndustryProjectBomLine $line): array => [$line->getActivityType(), $line->getRuns(), $line->getMeLevel(), $line->getTeLevel()],
            array_filter($project->getBomItems()->toArray(), static fn (IndustryProjectBomLine $line): bool => $line->isJob() && $line->getActivityType() === 'manufacturing'),
        ));
    }

    private function service(OriginalBlueprintFinder $originalBlueprintFinder): IndustryProjectService
    {
        $recipes = [];
        foreach (self::BASE_QUANTITIES_PER_RUN as $productTypeId => $baseQuantities) {
            $materials = [];
            foreach ($baseQuantities as $materialTypeId => $baseQuantityPerRun) {
                $materials[] = new RecipeMaterial($materialTypeId, new Quantity($baseQuantityPerRun));
            }
            $recipes[] = new Recipe(
                $productTypeId,
                ActivityKind::Manufacturing,
                new OutputPerRun(1),
                $materials,
                new Runs($this->maxProductionLimit),
                self::BASE_TIME_SECONDS,
            );
        }

        $settingsRepository = $this->createStub(IndustryUserSettingsRepository::class);
        $settingsRepository->method('findOneBy')->willReturn(null);

        $blueprintCatalog = new InMemoryBlueprintCatalog(...$recipes);

        return ProjectServiceFactory::create(
            new ProductionPlanning(
                $blueprintCatalog,
                InMemorySystemCostIndices::none(),
                new InMemoryRigCategories(),
                new StructureTotalCostComparator(new InMemoryMarketPrices([]), new InMemoryAdjustedPrices([]), InMemorySystemCostIndices::none(), new InMemoryJumpDistances(), new InMemoryItemVolumes()),
            ),
            new InMemoryUserProductionStructures([self::OWNER_ID => []]),
            $this->createMock(JitaMarketService::class),
            $this->entityManager(),
            $this->createStub(InventionCatalog::class),
            $this->activityProductRepository(),
            $this->activityRepository(),
            $this->createStub(IndustryProjectContributionRepository::class),
            $settingsRepository,
            $originalBlueprintFinder,
            InMemoryDecryptors::none(),
            $blueprintCatalog,
            new ProjectInventorSkills($this->createStub(InventorSkills::class)),
        );
    }

    private function entityManager(): EntityManagerInterface
    {
        $typeRepository = $this->createStub(InvTypeRepository::class);
        $typeRepository->method('findBy')->willReturnCallback(static fn (array $criteria): array => array_values(array_map(
            static fn (int $typeId): InvType => (new InvType())->setTypeId($typeId)->setTypeName(self::PRODUCT_NAMES[$typeId] ?? 'Material ' . $typeId),
            (array) $criteria['typeId'],
        )));

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($this->createStub(Connection::class));
        $entityManager->method('getRepository')->willReturnCallback(
            static fn (string $className): ?InvTypeRepository => $className === InvType::class ? $typeRepository : null,
        );

        return $entityManager;
    }

    private function activityProductRepository(): IndustryActivityProductRepository
    {
        $repository = $this->createStub(IndustryActivityProductRepository::class);
        ProducerOfStub::from($repository);
        $repository->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $productTypeId, int $activityId = 1): ?IndustryActivityProduct => isset(self::BASE_QUANTITIES_PER_RUN[$productTypeId]) && $activityId === IndustryActivityType::Manufacturing->value
                ? (new IndustryActivityProduct())
                    ->setTypeId($productTypeId + self::BLUEPRINT_TYPE_ID_OFFSET)
                    ->setActivityId($activityId)
                    ->setProductTypeId($productTypeId)
                    ->setQuantity(1)
                : null,
        );
        $repository->method('findProductsForBlueprints')->willReturnCallback(
            static function (array $blueprintTypeIds, array $activityIds): array {
                $products = [];
                foreach ($blueprintTypeIds as $blueprintTypeId) {
                    $products[$blueprintTypeId . '-' . IndustryActivityType::Manufacturing->value] = (new IndustryActivityProduct())
                        ->setTypeId($blueprintTypeId)
                        ->setActivityId(IndustryActivityType::Manufacturing->value)
                        ->setProductTypeId($blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET)
                        ->setQuantity(1);
                }

                return $products;
            },
        );

        return $repository;
    }

    private function activityRepository(): IndustryActivityRepository
    {
        $repository = $this->createStub(IndustryActivityRepository::class);
        $repository->method('findByTypeIdsAndActivityIds')->willReturnCallback(
            static function (array $blueprintTypeIds, array $activityIds): array {
                $activities = [];
                foreach ($blueprintTypeIds as $blueprintTypeId) {
                    if (!isset(self::BASE_QUANTITIES_PER_RUN[$blueprintTypeId - self::BLUEPRINT_TYPE_ID_OFFSET])) {
                        continue;
                    }
                    foreach ($activityIds as $activityId) {
                        $activities[$blueprintTypeId . '-' . $activityId] = (new IndustryActivity())
                            ->setTypeId($blueprintTypeId)
                            ->setActivityId($activityId)
                            ->setTime(self::BASE_TIME_SECONDS);
                    }
                }

                return $activities;
            },
        );

        return $repository;
    }

    private function createUser(): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(Uuid::fromString(self::OWNER_ID));

        return $user;
    }
}
