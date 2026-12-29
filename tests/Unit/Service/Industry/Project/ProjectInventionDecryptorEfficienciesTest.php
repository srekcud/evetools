<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectProduct;
use App\Entity\ProjectProductionSettings;
use App\Entity\User;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\Runs;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectInventionDecryptorChoices;
use App\Tests\Unit\Industry\Application\Double\InMemoryDecryptors;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1705')]
final class ProjectInventionDecryptorEfficienciesTest extends TestCase
{
    private const int HAIL_L = 12_779;
    private const int PROTOTYPE_AMMUNITION_L = 990_003;
    private const int RIFTER = 587;

    private IndustryProjectService&MockObject $projectService;
    private User $owner;

    protected function setUp(): void
    {
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->owner = new User();
    }

    public function testChoosingAttainmentOnHailLGivesItTheEfficienciesOfTheInventedBlueprintAndLeavesTheOtherProductsAlone(): void
    {
        $project = $this->projectOf([
            [self::HAIL_L, 5, 10, null],
            [self::PROTOTYPE_AMMUNITION_L, 7, 14, null],
            [self::RIFTER, 9, 18, null],
        ]);

        $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::ATTAINMENT]);

        self::assertSame(
            [[self::HAIL_L, 1, 8], [self::PROTOTYPE_AMMUNITION_L, 7, 14], [self::RIFTER, 9, 18]],
            $this->efficienciesOf($project),
        );
    }

    public function testChoosingAugmentationAfterAttainmentMovesTheEfficienciesToTheOnesOfTheNewDecryptor(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 1, 8, InMemoryDecryptors::ATTAINMENT]]);

        $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::AUGMENTATION]);

        self::assertSame([[self::HAIL_L, 0, 6]], $this->efficienciesOf($project));
    }

    public function testRemovingTheChoiceGoesBackToTheEfficienciesOfAnInventionWithoutDecryptorAndKeepsTheOnesOfAProductNeverDecrypted(): void
    {
        $project = $this->projectOf([
            [self::HAIL_L, 0, 6, InMemoryDecryptors::AUGMENTATION],
            [self::PROTOTYPE_AMMUNITION_L, 7, 14, null],
        ]);

        $this->choices()->change($project, [self::HAIL_L => null, self::PROTOTYPE_AMMUNITION_L => null]);

        self::assertSame([[self::HAIL_L, 2, 4], [self::PROTOTYPE_AMMUNITION_L, 7, 14]], $this->efficienciesOf($project));
    }

    #[Group('issue-1752')]
    public function testTheInventionOfAProductIsAlwaysReadFromTheRelicChosenOnItsLine(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 5, 10, null]]);
        $project->getItems()->first()->setInventionSourceTypeId(990_002);
        $sourcesRead = [];
        $inventions = $this->createMock(InventionCatalog::class);
        $inventions->method('inventionOf')->willReturnCallback(
            static function (int $typeId, ?int $sourceTypeId = null) use (&$sourcesRead): InventionRecipe {
                $sourcesRead[] = $sourceTypeId;

                return new InventionRecipe(1_000 + $typeId, null, 0.34, new Runs(10), []);
            },
        );

        (new ProjectInventionDecryptorChoices($this->projectService, $inventions, InMemoryDecryptors::ofTheSde()))
            ->change($project, [self::HAIL_L => InMemoryDecryptors::ATTAINMENT]);

        self::assertSame([990_002], array_values(array_unique($sourcesRead)));
    }

    public function testEveryLineOfTheProductGetsTheEfficienciesOfTheInventedBlueprint(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 5, 10, null], [self::HAIL_L, 3, 6, null]]);

        $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::ATTAINMENT]);

        self::assertSame([[self::HAIL_L, 1, 8], [self::HAIL_L, 1, 8]], $this->efficienciesOf($project));
    }

    public function testChoiceOnAProjectThatExcludesTheInventionLeavesTheEfficienciesAlone(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 5, 10, null]])->changeProductionSettings(ProjectProductionSettings::defaults()->withExcludesInvention(true));

        $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::ATTAINMENT]);

        self::assertSame([[self::HAIL_L, 5, 10]], $this->efficienciesOf($project));
    }

    public function testBomThatRefusesTheChangeRestoresTheDecryptorsAndTheEfficienciesOfEveryProduct(): void
    {
        $project = $this->projectOf([
            [self::HAIL_L, 1, 8, InMemoryDecryptors::ATTAINMENT],
            [self::PROTOTYPE_AMMUNITION_L, 7, 14, null],
        ]);
        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('A worked line would disappear.'));

        try {
            $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::AUGMENTATION, self::PROTOTYPE_AMMUNITION_L => InMemoryDecryptors::OPTIMIZED_ATTAINMENT]);
            self::fail('A BOM that refuses the change makes the change fail.');
        } catch (\InvalidArgumentException) {
            self::assertSame([self::HAIL_L => InMemoryDecryptors::ATTAINMENT], $project->inventionDecryptorsByProductTypeId());
            self::assertSame([[self::HAIL_L, 1, 8], [self::PROTOTYPE_AMMUNITION_L, 7, 14]], $this->efficienciesOf($project));
        }
    }

    public function testSameDecryptorAskedAgainChangesNothingAndSkipsTheBom(): void
    {
        $project = $this->projectOf([[self::HAIL_L, 5, 10, InMemoryDecryptors::ATTAINMENT]]);
        $this->projectService->expects(self::never())->method('buildBom');

        $this->choices()->change($project, [self::HAIL_L => InMemoryDecryptors::ATTAINMENT]);

        self::assertSame([[self::HAIL_L, 5, 10]], $this->efficienciesOf($project));
    }

    private function choices(): ProjectInventionDecryptorChoices
    {
        $inventions = $this->createStub(InventionCatalog::class);
        $inventions->method('inventionOf')->willReturnCallback(
            static fn (int $typeId): ?InventionRecipe => match ($typeId) {
                self::HAIL_L => new InventionRecipe(1_000 + $typeId, 2_000 + $typeId, 0.34, new Runs(10), []),
                self::PROTOTYPE_AMMUNITION_L => new InventionRecipe(1_000 + $typeId, 2_000 + $typeId, 0.5, new Runs(2), []),
                default => null,
            },
        );

        return new ProjectInventionDecryptorChoices($this->projectService, $inventions, InMemoryDecryptors::ofTheSde());
    }

    private function projectOf(array $items): IndustryProject
    {
        $names = [self::HAIL_L => 'Hail L', self::PROTOTYPE_AMMUNITION_L => 'Prototype Ammunition L', self::RIFTER => 'Rifter'];
        $project = (new IndustryProject())->setOwner($this->owner);
        foreach ($items as [$typeId, $meLevel, $teLevel, $decryptorTypeId]) {
            $project->addItem(
                (new IndustryProjectProduct())
                    ->setTypeId($typeId)
                    ->setTypeName($names[$typeId])
                    ->setRuns(10)
                    ->setMeLevel($meLevel)
                    ->setTeLevel($teLevel)
                    ->setInventionDecryptorTypeId($decryptorTypeId),
            );
        }

        return $project;
    }

    private function efficienciesOf(IndustryProject $project): array
    {
        return array_map(
            static fn (IndustryProjectProduct $product): array => [$product->getTypeId(), $product->getMeLevel(), $product->getTeLevel()],
            $project->getItems()->toArray(),
        );
    }
}
