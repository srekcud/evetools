<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Entity\Sde\DgmTypeAttribute;
use App\Entity\Sde\DgmTypeEffect;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\OutputPerRun;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Recipe;
use App\Industry\Domain\RecipeMaterial;
use App\Industry\Domain\Runs;
use App\Industry\Infrastructure\Sde\DogmaAttributeValues;
use App\Industry\Infrastructure\Sde\MemorizedBlueprintCatalog;
use App\Industry\Infrastructure\Sde\PooledSdeReadCache;
use App\Industry\Infrastructure\Sde\SdeCacheUsage;
use App\Industry\Infrastructure\Sde\SdeItemVolumes;
use App\Industry\Infrastructure\Sde\SdeJumpDistances;
use App\Industry\Infrastructure\Sde\SdeRigBonusReader;
use App\Industry\Infrastructure\Sde\SdeRigCategories;
use App\Repository\IndustryRigCategoryRepository;
use App\Repository\Sde\DgmTypeAttributeRepository;
use App\Repository\Sde\DgmTypeEffectRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Repository\Sde\MapSolarSystemJumpRepository;
use App\Repository\SdeBuildStateRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

#[CoversClass(MemorizedBlueprintCatalog::class)]
#[CoversClass(DogmaAttributeValues::class)]
#[CoversClass(SdeRigBonusReader::class)]
#[CoversClass(SdeRigCategories::class)]
#[CoversClass(SdeItemVolumes::class)]
#[CoversClass(SdeJumpDistances::class)]
#[Group('issue-1729')]
final class SdeReadsAcrossRequestsTest extends TestCase
{
    private const int HOBGOBLIN_II = 2456;
    private const int TRITANIUM = 34;
    private const int RIG = 37_000;
    private const int RIG_ATTRIBUTE = 2_593;
    private const int AMMO_GROUP_ID = 372;
    private const int FERNITE_CARBIDE = 16_673;
    private const int FERNITE_CARBIDE_FORMULA = 46_206;
    private const int REACTION_FORMULAS_GROUP_ID = 1_888;
    private const int ACTIVITY_REACTION = 11;
    private const int FIRST_SYSTEM = 30_002_187;
    private const int SECOND_SYSTEM = 30_002_188;

    private ArrayAdapter $pool;
    private string $containerFile;

    protected function setUp(): void
    {
        $this->pool = new ArrayAdapter();
        $this->containerFile = tempnam(sys_get_temp_dir(), 'container');
    }

    protected function tearDown(): void
    {
        @unlink($this->containerFile);
    }

    public function testRecipeOfAProductIsReadOnceForTwoRequests(): void
    {
        $catalog = new CountingBlueprintCatalog([self::HOBGOBLIN_II => $this->hobgoblinRecipe()]);

        $first = new MemorizedBlueprintCatalog($catalog, $this->requestCache());
        $second = new MemorizedBlueprintCatalog($catalog, $this->requestCache());

        self::assertEquals($this->hobgoblinRecipe(), $first->recipeFor(self::HOBGOBLIN_II));
        self::assertEquals($this->hobgoblinRecipe(), $second->recipeFor(self::HOBGOBLIN_II));
        self::assertNull($second->recipeFor(self::TRITANIUM));
        self::assertNull((new MemorizedBlueprintCatalog($catalog, $this->requestCache()))->recipeFor(self::TRITANIUM));
        self::assertSame(1, $catalog->readsOf(self::HOBGOBLIN_II));
        self::assertSame(1, $catalog->readsOf(self::TRITANIUM));
    }

    public function testDogmaAttributesOfATypeAreReadOnceForTwoRequests(): void
    {
        $attribute = (new DgmTypeAttribute())->setTypeId(self::RIG)->setAttributeId(self::RIG_ATTRIBUTE)->setValueFloat(-24.5);
        $repository = $this->createMock(DgmTypeAttributeRepository::class);
        $repository->expects(self::once())->method('findBy')->willReturn([$attribute]);

        $first = (new DogmaAttributeValues($repository, $this->requestCache()))->of(self::RIG, [self::RIG_ATTRIBUTE]);
        $second = (new DogmaAttributeValues($repository, $this->requestCache()))->of(self::RIG, [self::RIG_ATTRIBUTE]);

        self::assertSame([self::RIG_ATTRIBUTE => -24.5], $first);
        self::assertSame($first, $second);
    }

    public function testEffectsOfARigAreReadOnceForTwoRequests(): void
    {
        $effects = $this->createMock(DgmTypeEffectRepository::class);
        $effects->expects(self::once())->method('findByTypeId')->willReturn([(new DgmTypeEffect())->setTypeId(self::RIG)->setEffectId(2_000)]);
        $dogma = $this->createStub(DgmTypeAttributeRepository::class);

        $first = new SdeRigBonusReader(new DogmaAttributeValues($dogma), $effects, $this->requestCache());
        $second = new SdeRigBonusReader(new DogmaAttributeValues($dogma), $effects, $this->requestCache());

        self::assertSame([], $first->scienceRigsOf(self::RIG));
        self::assertSame([], $second->scienceRigsOf(self::RIG));
    }

    public function testRigCategoryOfAProductIsReadOnceForTwoRequests(): void
    {
        $categories = $this->createMock(IndustryRigCategoryRepository::class);
        $categories->expects(self::once())->method('buildGroupCategoryMap')->willReturn([self::REACTION_FORMULAS_GROUP_ID => 'composite_reaction']);
        $formula = (new IndustryActivityProduct())->setTypeId(self::FERNITE_CARBIDE_FORMULA)->setActivityId(self::ACTIVITY_REACTION)->setProductTypeId(self::FERNITE_CARBIDE)->setQuantity(10_000);
        $formulas = $this->createMock(IndustryActivityProductRepository::class);
        $formulas->expects(self::once())->method('findBlueprintForProduct')->willReturn($formula);
        $types = $this->createMock(InvTypeRepository::class);
        $types->expects(self::once())->method('find')->willReturn((new InvType())->setTypeId(self::FERNITE_CARBIDE_FORMULA)->setTypeName('Formula')->setGroup((new InvGroup())->setGroupId(self::REACTION_FORMULAS_GROUP_ID)));

        $first = new SdeRigCategories($categories, $formulas, $types, $this->requestCache());
        $second = new SdeRigCategories($categories, $formulas, $types, $this->requestCache());

        self::assertSame('composite_reaction', $first->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction));
        self::assertSame('composite_reaction', $second->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction));
    }

    public function testVolumeOfATypeIsReadOnceForTwoRequests(): void
    {
        $types = $this->createMock(InvTypeRepository::class);
        $types->expects(self::exactly(2))->method('find')->willReturnCallback(
            static fn (int $typeId): ?InvType => self::TRITANIUM === $typeId ? (new InvType())->setTypeId($typeId)->setTypeName('Tritanium')->setGroup((new InvGroup())->setGroupId(self::AMMO_GROUP_ID))->setVolume(0.01) : null,
        );

        $first = new SdeItemVolumes($types, $this->requestCache());
        $second = new SdeItemVolumes($types, $this->requestCache());

        self::assertSame(0.01, $first->volumeOf(self::TRITANIUM));
        self::assertSame(0.01, $second->volumeOf(self::TRITANIUM));
        self::assertNull($first->volumeOf(self::HOBGOBLIN_II));
        self::assertNull($second->volumeOf(self::HOBGOBLIN_II));
    }

    public function testJumpGraphIsReadOnceForTwoRequests(): void
    {
        $jumps = $this->createMock(MapSolarSystemJumpRepository::class);
        $jumps->expects(self::once())->method('getAdjacencyList')->willReturn([
            self::FIRST_SYSTEM => [self::SECOND_SYSTEM],
            self::SECOND_SYSTEM => [self::FIRST_SYSTEM],
        ]);

        $first = new SdeJumpDistances($jumps, $this->requestCache());
        $second = new SdeJumpDistances($jumps, $this->requestCache());

        self::assertSame(1, $first->jumpsBetween(self::FIRST_SYSTEM, self::SECOND_SYSTEM));
        self::assertSame(1, $second->jumpsBetween(self::SECOND_SYSTEM, self::FIRST_SYSTEM));
    }

    private function requestCache(): PooledSdeReadCache
    {
        $state = $this->createStub(SdeBuildStateRepository::class);
        $state->method('importedBuildNumber')->willReturn(3_100_000);

        return new PooledSdeReadCache($this->pool, $state, $this->containerFile, new SdeCacheUsage(new InMemoryApcuAccess()));
    }

    private function hobgoblinRecipe(): Recipe
    {
        return new Recipe(self::HOBGOBLIN_II, ActivityKind::Manufacturing, new OutputPerRun(1), [new RecipeMaterial(self::TRITANIUM, new Quantity(1500))], new Runs(30), 6000);
    }
}
