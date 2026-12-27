<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureRig;
use App\Industry\Application\StructureType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Multiplier;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\RigBonus;
use App\Industry\Domain\RigSecurityModifiers;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Service\Industry\Project\LaunchedJobNeeds;
use App\Service\Industry\Project\LaunchedNeeds;
use App\Tests\Unit\Industry\Application\Double\InMemoryRigCategories;
use App\Tests\Unit\Industry\Application\Double\InMemoryUserProductionStructures;
use App\Tests\Unit\Industry\Domain\Double\InMemoryBlueprintCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(LaunchedJobNeeds::class)]
#[Group('issue-1825')]
final class LaunchedJobNeedsTest extends TestCase
{
    use BuildsChainBomLines;

    private const string OWNER_ID = '01970000-0000-7000-8000-000000001825';
    private const string STRUCTURE_ID = '01970000-0000-7000-8000-00000000a825';
    private const string REMOVED_STRUCTURE_ID = '01970000-0000-7000-8000-00000000b825';
    private const int REACTION_PRODUCT = 1_825_101;
    private const int MANUFACTURED_PRODUCT = 1_825_102;
    private const int PRODUCT_WITHOUT_RECIPE = 1_825_103;
    private const int CADMIUM = 16_647;
    private const int SILICON = 16_636;
    private const int TRITANIUM = 34;
    private const string RIG_CATEGORY = 'composite_reaction';

    private int $nextEsiJobId = 1_825_000;

    private InMemoryUserProductionStructures $structures;

    public function testAReactionNeedsItsRecipeTimesTheRunsOfTheLineWhateverItsMeAndItsStartedRuns(): void
    {
        $line = $this->started($this->reactionLine(runs: 10), startedRuns: 4);

        $needs = $this->needsOf([$line]);

        self::assertSame([self::lineId($line) => [self::CADMIUM => 1_000, self::SILICON => 500]], $needs->needsByLineId);
        self::assertSame([], $needs->materialTypeIdsByUnderivableLineId);
    }

    public function testAManufacturingJobAppliesTheMeOfTheLine(): void
    {
        $line = $this->started($this->manufacturingLine(meLevel: 10));

        $needs = $this->needsOf([$line]);

        self::assertSame([self::lineId($line) => [self::TRITANIUM => 900]], $needs->needsByLineId);
    }

    public function testQuantitiesAreRoundedUpOncePerJobAndNotOncePerRun(): void
    {
        $line = $this->started($this->manufacturingLine(meLevel: 10)->setRuns(3), startedRuns: 3);

        $needs = $this->needsOf([$line], materialPerRun: 7);

        self::assertSame([self::lineId($line) => [self::TRITANIUM => 19]], $needs->needsByLineId);
    }

    public function testThePlannedStructureOfTheLineAppliesItsMaterialRoleBonus(): void
    {
        $line = $this->started($this->manufacturingLine(meLevel: 10)->setPlannedStructureId(self::STRUCTURE_ID));

        $needs = $this->needsOf([$line], [$this->structure(StructureType::EngineeringComplex, 0.99)]);

        self::assertSame([self::lineId($line) => [self::TRITANIUM => 891]], $needs->needsByLineId);
        self::assertSame([self::OWNER_ID], $this->structures->requestedUserIds);
    }

    public function testAReactionAppliesTheRigsOfThePlannedStructureAndNoRoleBonus(): void
    {
        $line = $this->started($this->reactionLine(runs: 10)->setPlannedStructureId(self::STRUCTURE_ID));
        $rig = new StructureRig(new RigBonus(2.0, new RigSecurityModifiers(null, 1.0, 1.1)), [self::RIG_CATEGORY]);

        $needs = $this->needsOf([$line], [$this->structure(StructureType::Refinery, 0.99, [$rig])]);

        self::assertSame([self::lineId($line) => [self::CADMIUM => 980, self::SILICON => 490]], $needs->needsByLineId);
    }

    public function testAPlannedStructureNoLongerConfiguredMakesTheMaterialsOfTheRecipeUnderivable(): void
    {
        $line = $this->started($this->reactionLine(runs: 10)->setPlannedStructureId(self::REMOVED_STRUCTURE_ID));

        $needs = $this->needsOf([$line], [$this->structure(StructureType::Refinery, 1.0)]);

        self::assertSame([], $needs->needsByLineId);
        self::assertSame([self::lineId($line) => [self::CADMIUM, self::SILICON]], $needs->materialTypeIdsByUnderivableLineId);
    }

    public function testAManufacturingLineWithoutMeIsUnderivable(): void
    {
        $line = $this->started($this->manufacturingLine(meLevel: null));

        $needs = $this->needsOf([$line]);

        self::assertSame([], $needs->needsByLineId);
        self::assertSame([self::lineId($line) => [self::TRITANIUM]], $needs->materialTypeIdsByUnderivableLineId);
    }

    public function testAProductWithoutRecipeHasNeitherNeedsNorMaterials(): void
    {
        $unknownProduct = $this->started($this->jobLine(self::PRODUCT_WITHOUT_RECIPE, 'Product without recipe', 'final', null));
        $known = $this->started($this->manufacturingLine(meLevel: 10));

        $needs = $this->needsOf([$unknownProduct, $known]);

        self::assertSame([self::lineId($known) => [self::TRITANIUM => 900]], $needs->needsByLineId);
        self::assertSame([], $needs->materialTypeIdsByUnderivableLineId);
    }

    public function testOnlyComponentAndFinalLinesWithRunsAndAStartedJobAreConsidered(): void
    {
        $withoutJob = $this->manufacturingLine(meLevel: 10);
        $cancelled = $this->manufacturingLine(meLevel: 10);
        $cancelled->addJobMatch($this->match(CachedIndustryJob::STATUS_CANCELLED, 10));
        $coveredByStock = $this->started($this->manufacturingLine(meLevel: 10)->setRuns(0));
        $copy = $this->started($this->jobLine(self::MANUFACTURED_PRODUCT, 'Manufactured product', 'blueprint', null, activityType: 'copy'));

        $needs = $this->needsOf([$withoutJob, $cancelled, $coveredByStock, $copy]);

        self::assertSame([], $needs->needsByLineId);
        self::assertSame([], $needs->materialTypeIdsByUnderivableLineId);
        self::assertSame([], $this->structures->requestedUserIds);
    }

    private function needsOf(array $lines, array $structures = [], int $materialPerRun = 100): LaunchedNeeds
    {
        $owner = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($owner, Uuid::fromString(self::OWNER_ID));
        $this->structures = new InMemoryUserProductionStructures([self::OWNER_ID => $structures]);
        $catalog = new InMemoryBlueprintCatalog(
            $this->recipe(self::REACTION_PRODUCT, ActivityKind::Reaction, [self::CADMIUM => 100, self::SILICON => 50]),
            $this->recipe(self::MANUFACTURED_PRODUCT, ActivityKind::Manufacturing, [self::TRITANIUM => $materialPerRun]),
        );
        $rigCategories = new InMemoryRigCategories(reaction: [self::REACTION_PRODUCT => self::RIG_CATEGORY]);

        return (new LaunchedJobNeeds($catalog, $this->structures, $rigCategories))->of((new IndustryProject())->setOwner($owner), $lines);
    }

    private function recipe(int $productTypeId, ActivityKind $activity, array $baseQuantitiesByTypeId): Recipe
    {
        $materials = [];
        foreach ($baseQuantitiesByTypeId as $typeId => $quantity) {
            $materials[] = new RecipeMaterial($typeId, new Quantity($quantity));
        }

        return new Recipe($productTypeId, $activity, new OutputPerRun(1), $materials, new Runs(1_000), 3_600);
    }

    private function structure(StructureType $type, float $materialRoleBonus, array $rigs = []): ProductionStructure
    {
        return new ProductionStructure(
            self::STRUCTURE_ID,
            $type,
            SecurityClass::LowSec,
            null,
            new \DateTimeImmutable('2026-01-01 00:00:00'),
            new Multiplier($materialRoleBonus),
            $rigs,
            Multiplier::one(),
            null,
        );
    }

    private function reactionLine(int $runs): IndustryProjectBomLine
    {
        return $this->jobLine(self::REACTION_PRODUCT, 'Reaction product', 'component', null, $runs, 'reaction', 10, 0);
    }

    private function manufacturingLine(?int $meLevel): IndustryProjectBomLine
    {
        return $this->jobLine(self::MANUFACTURED_PRODUCT, 'Manufactured product', 'final', null, 10, 'manufacturing', $meLevel);
    }

    private function started(IndustryProjectBomLine $line, int $startedRuns = 10): IndustryProjectBomLine
    {
        $line->addJobMatch($this->match(CachedIndustryJob::STATUS_ACTIVE, $startedRuns));

        return $line;
    }

    private function match(string $status, int $runs): IndustryProjectJobMatch
    {
        return (new IndustryProjectJobMatch())->setEsiJobId(++$this->nextEsiJobId)->setStatus($status)->setRuns($runs);
    }
}
