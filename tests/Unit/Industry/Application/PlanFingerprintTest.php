<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Application;

use App\Industry\Application\FavoriteSystems;
use App\Industry\Application\OwnedBlueprintUse;
use App\Industry\Application\PlanFingerprint;
use App\Industry\Application\ProductionPlanRequest;
use App\Industry\Application\ProductionStructure;
use App\Industry\Application\StructureSelectionPolicy;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\BlueprintEfficiency;
use App\Industry\Domain\Isk;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\PlanTarget;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\SecurityClass;
use App\Industry\Domain\TimeEfficiency;
use App\Tests\Unit\Industry\Application\Double\InMemorySystemCostIndices;
use App\Tests\Unit\Industry\Application\Double\ProductionStructures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlanFingerprint::class)]
#[Group('issue-2187')]
final class PlanFingerprintTest extends TestCase
{
    private const int MANUFACTURING_SYSTEM = 30000142;
    private const int REACTION_SYSTEM = 30002187;

    public function testTheOrderOfUnorderedInputsDoesNotChangeTheFingerprintButTheOrderOfTargetsDoes(): void
    {
        $first = $this->target(16673, 196);
        $second = $this->target(4051, 25);
        $raitaru = ProductionStructures::raitaru('aaa', SecurityClass::NullSec, self::MANUFACTURING_SYSTEM);
        $tatara = ProductionStructures::tatara('bbb', SecurityClass::NullSec, self::REACTION_SYSTEM);
        $original = new OwnedBlueprintUse($this->efficiency(10, 20), true);
        $copy = new OwnedBlueprintUse($this->efficiency(4, 8), false);

        $reference = $this->fingerprintOf($this->request(
            targets: [$first, $second],
            structures: [$raitaru, $tatara],
            blacklist: [16660, 16656],
            startingStock: [16660 => new Quantity(500), 16656 => new Quantity(300)],
            ownedBlueprints: [4051 => $original, 4246 => $copy],
            workStructures: ['reactions' => $tatara, 'components' => $raitaru],
            inventedCopyRuns: [4051 => new Runs(10), 4246 => new Runs(3)],
        ));
        $reordered = $this->fingerprintOf($this->request(
            targets: [$this->target(16673, 196), $this->target(4051, 25)],
            structures: [$tatara, $raitaru],
            blacklist: [16656, 16660],
            startingStock: [16656 => new Quantity(300), 16660 => new Quantity(500)],
            ownedBlueprints: [4246 => $copy, 4051 => $original],
            workStructures: ['components' => $raitaru, 'reactions' => $tatara],
            inventedCopyRuns: [4246 => new Runs(3), 4051 => new Runs(10)],
        ));
        $swappedTargets = $this->fingerprintOf($this->request(
            targets: [$second, $first],
            structures: [$raitaru, $tatara],
            blacklist: [16660, 16656],
            startingStock: [16660 => new Quantity(500), 16656 => new Quantity(300)],
            ownedBlueprints: [4051 => $original, 4246 => $copy],
            workStructures: ['reactions' => $tatara, 'components' => $raitaru],
            inventedCopyRuns: [4051 => new Runs(10), 4246 => new Runs(3)],
        ));

        self::assertSame($reference, $reordered);
        self::assertNotSame($reference, $swappedTargets);
    }

    public function testAChangeInTheSecondEntryOfAMapChangesTheFingerprint(): void
    {
        $reference = $this->fingerprintOf($this->request(startingStock: [16656 => new Quantity(300), 16660 => new Quantity(500)]));
        $changed = $this->fingerprintOf($this->request(startingStock: [16656 => new Quantity(300), 16660 => new Quantity(501)]));

        self::assertNotSame($reference, $changed);
    }

    public function testAStructureWithoutSystemFollowsTheCopyIndexOfTheFavoriteManufacturingSystemOnly(): void
    {
        $request = $this->request(
            structures: [ProductionStructures::raitaru('aaa')],
            favoriteSystems: new FavoriteSystems(self::MANUFACTURING_SYSTEM, self::REACTION_SYSTEM),
        );

        $reference = $this->fingerprintOf($request, [self::MANUFACTURING_SYSTEM => ['Copying' => 0.04]]);
        $otherSystemAndActivityChanged = $this->fingerprintOf($request, [
            self::MANUFACTURING_SYSTEM => ['Copying' => 0.04, 'Manufacturing' => 0.09],
            self::REACTION_SYSTEM => ['Copying' => 0.07],
        ]);
        $copyIndexChanged = $this->fingerprintOf($request, [self::MANUFACTURING_SYSTEM => ['Copying' => 0.05]]);

        self::assertSame($reference, $otherSystemAndActivityChanged);
        self::assertNotSame($reference, $copyIndexChanged);
    }

    public function testAnUnknownCopyIndexIsNotAZeroIndex(): void
    {
        $request = $this->request(structures: [ProductionStructures::raitaru('aaa', SecurityClass::NullSec, self::MANUFACTURING_SYSTEM)]);

        self::assertNotSame(
            $this->fingerprintOf($request),
            $this->fingerprintOf($request, [self::MANUFACTURING_SYSTEM => [ActivityKind::Copying->name => 0.0]]),
        );
    }

    public function testEveryPropertyOfThePlanRequestChangesTheFingerprint(): void
    {
        $base = [
            'targets' => [$this->target(16673, 196)],
            'structures' => [],
            'favoriteSystems' => FavoriteSystems::none(),
            'blacklist' => [16660],
            'startingStock' => [16656 => new Quantity(300)],
            'selectionPolicy' => StructureSelectionPolicy::favoriteSystemOnly(),
            'ownedBlueprints' => [],
            'workStructures' => [],
            'inventedCopyRuns' => [4051 => new Runs(10)],
            'keepsEveryTarget' => false,
        ];
        $tatara = ProductionStructures::tatara('bbb', SecurityClass::NullSec, self::REACTION_SYSTEM);
        $changes = [
            'targets' => [$this->target(16673, 200)],
            'structures' => [$tatara],
            'favoriteSystems' => new FavoriteSystems(self::MANUFACTURING_SYSTEM, null),
            'blacklist' => [16656],
            'startingStock' => [16656 => new Quantity(500)],
            'selectionPolicy' => new StructureSelectionPolicy(false, new Isk(1_000_000.0)),
            'ownedBlueprints' => [4246 => new OwnedBlueprintUse($this->efficiency(4, 8), false)],
            'workStructures' => ['reactions' => $tatara],
            'inventedCopyRuns' => [4051 => new Runs(3)],
            'keepsEveryTarget' => true,
        ];
        $properties = array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            (new \ReflectionClass(ProductionPlanRequest::class))->getProperties(),
        );
        self::assertEqualsCanonicalizing($properties, array_keys($changes));
        $reference = $this->fingerprintOf(new ProductionPlanRequest(...$base));

        $unnoticed = array_keys(array_filter(
            $changes,
            fn (mixed $value, string $property): bool => $reference === $this->fingerprintOf(new ProductionPlanRequest(...array_replace($base, [$property => $value]))),
            \ARRAY_FILTER_USE_BOTH,
        ));

        self::assertSame([], $unnoticed);
    }

    private function fingerprintOf(ProductionPlanRequest $request, array $costIndices = []): string
    {
        return PlanFingerprint::of($request, new InMemorySystemCostIndices($costIndices));
    }

    private function request(
        array $targets = [],
        array $structures = [],
        ?FavoriteSystems $favoriteSystems = null,
        array $blacklist = [],
        array $startingStock = [],
        array $ownedBlueprints = [],
        array $workStructures = [],
        array $inventedCopyRuns = [],
    ): ProductionPlanRequest {
        return new ProductionPlanRequest(
            $targets,
            $structures,
            $favoriteSystems ?? FavoriteSystems::none(),
            $blacklist,
            $startingStock,
            ownedBlueprints: $ownedBlueprints,
            workStructures: $workStructures,
            inventedCopyRuns: $inventedCopyRuns,
            keepsEveryTarget: true,
        );
    }

    private function target(int $productTypeId, int $runs): PlanTarget
    {
        return new PlanTarget($productTypeId, new Runs($runs), $this->efficiency(0, 0));
    }

    private function efficiency(int $materialEfficiency, int $timeEfficiency): BlueprintEfficiency
    {
        return new BlueprintEfficiency(new MaterialEfficiency($materialEfficiency), new TimeEfficiency($timeEfficiency));
    }
}
