<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project\Action;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\User;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\LaunchJobGroup;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\RawMaterialSafetyMargin;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\Action\LaunchSplitOverhead;
use App\Service\Industry\Project\Action\LaunchSplitOverheads;
use App\Service\Industry\Project\LaunchedJobNeeds;
use App\Service\Industry\Project\ProjectRawMaterialSafetyMargins;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use App\Tests\Unit\Service\Industry\Project\BuildsChainBomLines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(LaunchSplitOverheads::class)]
#[CoversClass(LaunchSplitOverhead::class)]
#[Group('issue-2214')]
final class LaunchSplitOverheadsTest extends TestCase
{
    use BuildsChainBomLines;

    private const string OWNER_ID = '01970000-0000-7000-8000-000000002214';
    private const int PRODUCT = 2_214_201;
    private const int TRITANIUM = 34;
    private const int PYERITE = 35;

    private InMemoryUserProductionStructures $structures;

    public function testLineSplitOverFreeSlotsAnnouncesTheExtraUnitsOfTheMeRoundingPerJob(): void
    {
        $overhead = $this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3]);

        self::assertEquals(new LaunchSplitOverhead(10, 1, [['typeId' => self::TRITANIUM, 'typeName' => 'Tritanium', 'extraQuantity' => 3, 'bomQuantity' => 27, 'coveredBySafetyMargin' => false]]), $overhead);
    }

    public function testTheBomJobCountIsTheSplitUnderTheMaxRunsOfTheBlueprint(): void
    {
        $overhead = $this->overheadOf(10, 4, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3]);

        self::assertEquals(new LaunchSplitOverhead(10, 3, [['typeId' => self::TRITANIUM, 'typeName' => 'Tritanium', 'extraQuantity' => 1, 'bomQuantity' => 29, 'coveredBySafetyMargin' => false]]), $overhead);
    }

    public function testOnlyTheMaterialsWithExtraUnitsAreListedSortedByRelativeOverhead(): void
    {
        $overhead = $this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::PYERITE => 1, self::TRITANIUM => 3]);

        self::assertSame([self::TRITANIUM], array_column($overhead?->materials ?? [], 'typeId'));
    }

    public function testLaunchInASingleJobAnnouncesNothing(): void
    {
        self::assertNull($this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 10, 1)], [self::TRITANIUM => 3]));
        self::assertSame([], $this->structures->requestedUserIds);
    }

    public function testSplitNoFinerThanTheBlueprintCapAnnouncesNothing(): void
    {
        self::assertNull($this->overheadOf(10, 5, [new LaunchJobGroup('Alpha', 5, 2)], [self::TRITANIUM => 3]));
        self::assertSame([], $this->structures->requestedUserIds);
    }

    public function testProductWithoutRecipeAnnouncesNothing(): void
    {
        self::assertNull($this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3], recipeProduct: self::PRODUCT + 1));
    }

    public function testEveryListedMaterialCarriesItsName(): void
    {
        $overhead = $this->overheadOf(20, 1_000, [new LaunchJobGroup('Alpha', 1, 20)], [self::TRITANIUM => 3, self::PYERITE => 7]);

        self::assertSame([self::TRITANIUM => 'Tritanium', self::PYERITE => 'Pyerite'], array_column($overhead?->materials ?? [], 'typeName', 'typeId'));
    }

    #[Group('issue-2245')]
    public function testExtraUnitsWithinTheSafetyMarginOfTheRawMaterialAreCovered(): void
    {
        $overhead = $this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3], safetyMarginPercent: 10);

        self::assertSame([true], array_column($overhead?->materials ?? [], 'coveredBySafetyMargin'));
    }

    #[Group('issue-2245')]
    public function testExtraUnitsBeyondTheSafetyMarginOfTheRawMaterialAreNotCovered(): void
    {
        $overhead = $this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3], safetyMarginPercent: 5);

        self::assertSame([false], array_column($overhead?->materials ?? [], 'coveredBySafetyMargin'));
    }

    #[Group('issue-2245')]
    public function testAManufacturedComponentIsNeverCoveredByTheSafetyMargin(): void
    {
        $overhead = $this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3], safetyMarginPercent: 50, tritaniumIsManufactured: true);

        self::assertSame([false], array_column($overhead?->materials ?? [], 'coveredBySafetyMargin'));
    }

    public function testSplitWithoutAnyExtraUnitAnnouncesNothing(): void
    {
        self::assertNull($this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 1]));
    }

    public function testLineWithoutMeAnnouncesNothing(): void
    {
        self::assertNull($this->overheadOf(10, 1_000, [new LaunchJobGroup('Alpha', 1, 10)], [self::TRITANIUM => 3], meLevel: null));
    }

    /**
     * @param list<LaunchJobGroup> $groups
     * @param array<int, int>      $baseQuantities
     */
    private function overheadOf(int $runs, int $maxRuns, array $groups, array $baseQuantities, ?int $meLevel = 10, ?int $recipeProduct = null, int $safetyMarginPercent = 0, bool $tritaniumIsManufactured = false): ?LaunchSplitOverhead
    {
        $owner = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::fromString(self::OWNER_ID));
        $line = $this->jobLine(self::PRODUCT, 'Product', 'final', null, $runs, 'manufacturing', $meLevel);
        $materials = [];
        foreach ($baseQuantities as $typeId => $quantity) {
            $materials[] = new RecipeMaterial($typeId, new Quantity($quantity));
        }
        $catalog = new InMemoryBlueprintCatalog(new Recipe($recipeProduct ?? self::PRODUCT, ActivityKind::Manufacturing, new OutputPerRun(1), $materials, new Runs($maxRuns), 3_600));
        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findNamesByTypeIds')->willReturnCallback(static fn (array $typeIds): array => array_intersect_key([self::TRITANIUM => 'Tritanium', self::PYERITE => 'Pyerite'], array_flip($typeIds)));
        $this->structures = new InMemoryUserProductionStructures([self::OWNER_ID => []]);
        $jobNeeds = new LaunchedJobNeeds($catalog, $this->structures, new InMemoryRigCategories());

        $project = new IndustryProject($owner);
        $tritaniumLine = $tritaniumIsManufactured
            ? $this->jobLine(self::TRITANIUM, 'Tritanium', 'component', self::PRODUCT, 27, 'manufacturing', 10)
            : (new IndustryProjectBomLine())->setTypeId(self::TRITANIUM)->setTypeName('Tritanium')->setRequiredQuantity(27)->setIsJob(false);
        $project->addBomLine($tritaniumLine);
        ProjectRawMaterialSafetyMargins::applyToLine($tritaniumLine, new RawMaterialSafetyMargin($safetyMarginPercent));

        return (new LaunchSplitOverheads($catalog, $jobNeeds, $types))->of($project, $line, $runs, $groups);
    }
}
