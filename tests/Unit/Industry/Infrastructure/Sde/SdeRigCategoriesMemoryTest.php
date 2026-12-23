<?php

declare(strict_types=1);

namespace App\Tests\Unit\Industry\Infrastructure\Sde;

use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvGroup;
use App\Entity\Sde\InvType;
use App\Industry\Domain\ActivityKind;
use App\Industry\Infrastructure\Sde\SdeRigCategories;
use App\Repository\IndustryRigCategoryRepository;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\InvTypeRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Service\ResetInterface;

#[CoversClass(SdeRigCategories::class)]
#[Group('issue-1569')]
final class SdeRigCategoriesMemoryTest extends TestCase
{
    private const int HAIL_L = 12779;
    private const int RAM_AMMUNITION_TECH = 11476;
    private const int TOOL_GROUP_ID = 332;
    private const int AMMO_GROUP_ID = 372;
    private const int FERNITE_CARBIDE = 16673;
    private const int COMPOSITE_GROUP_ID = 429;
    private const int FERNITE_CARBIDE_REACTION_FORMULA = 46206;
    private const int REACTION_FORMULAS_GROUP_ID = 1888;
    private const int ACTIVITY_REACTION = 11;

    private const array GROUP_CATEGORIES = [
        self::AMMO_GROUP_ID => 'ammunition',
        self::COMPOSITE_GROUP_ID => 'equipment',
        self::REACTION_FORMULAS_GROUP_ID => 'composite_reaction',
    ];

    public function testTheFormulaAndItsTypeAreReadOnceForThreeLookupsOfTheSameProductAndActivity(): void
    {
        $rigCategories = new SdeRigCategories($this->categoryRepository(1), $this->formulaRepository(1), $this->typeRepository(1));

        self::assertSame(
            ['composite_reaction', 'composite_reaction', 'composite_reaction'],
            [
                $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction),
                $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction),
                $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction),
            ],
        );
    }

    public function testResetForgetsTheCategoriesAndTheGroupMapSoTheNextLookupReadsThemAgain(): void
    {
        $rigCategories = new SdeRigCategories($this->categoryRepository(2), $this->formulaRepository(2), $this->typeRepository(2));

        self::assertInstanceOf(ResetInterface::class, $rigCategories);
        $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction);
        $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction);
        $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction);
        $rigCategories->reset();

        self::assertSame('composite_reaction', $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction));
    }

    public function testEachProductAndActivityPairIsRememberedSeparately(): void
    {
        $rigCategories = new SdeRigCategories($this->categoryRepository(1), $this->formulaRepository(1), $this->typeRepository(3));

        $lookups = [
            [self::HAIL_L, ActivityKind::Manufacturing],
            [self::FERNITE_CARBIDE, ActivityKind::Reaction],
            [self::FERNITE_CARBIDE, ActivityKind::Manufacturing],
        ];
        $categories = [];
        foreach ([...$lookups, ...$lookups] as [$typeId, $activity]) {
            $categories[] = $rigCategories->categoryOf($typeId, $activity);
        }

        self::assertSame(['ammunition', 'composite_reaction', 'equipment', 'ammunition', 'composite_reaction', 'equipment'], $categories);
    }

    public function testAProductWithoutCategoryIsReadOnce(): void
    {
        $rigCategories = new SdeRigCategories($this->categoryRepository(1), $this->formulaRepository(0), $this->typeRepository(1));

        self::assertSame(
            [null, null],
            [
                $rigCategories->categoryOf(self::RAM_AMMUNITION_TECH, ActivityKind::Manufacturing),
                $rigCategories->categoryOf(self::RAM_AMMUNITION_TECH, ActivityKind::Manufacturing),
            ],
        );
    }

    public function testReactionWithoutFormulaThrowsAtEveryCallAndIsNeverRemembered(): void
    {
        $formulaRepository = $this->createMock(IndustryActivityProductRepository::class);
        $formulaRepository->expects(self::exactly(2))->method('findBlueprintForProduct')->willReturn(null);
        $rigCategories = new SdeRigCategories($this->categoryRepository(0), $formulaRepository, $this->typeRepository(0));

        $messages = [];
        foreach ([1, 2] as $attempt) {
            try {
                $rigCategories->categoryOf(self::FERNITE_CARBIDE, ActivityKind::Reaction);
            } catch (\UnexpectedValueException $exception) {
                $messages[$attempt] = $exception->getMessage();
            }
        }

        self::assertSame(
            [1 => 'Reaction product 16673 has no formula in the SDE.', 2 => 'Reaction product 16673 has no formula in the SDE.'],
            $messages,
        );
    }

    private function categoryRepository(int $expectedReads): IndustryRigCategoryRepository
    {
        $repository = $this->createMock(IndustryRigCategoryRepository::class);
        $repository->expects(self::exactly($expectedReads))->method('buildGroupCategoryMap')->willReturn(self::GROUP_CATEGORIES);

        return $repository;
    }

    private function formulaRepository(int $expectedReads): IndustryActivityProductRepository
    {
        $formula = (new IndustryActivityProduct())
            ->setTypeId(self::FERNITE_CARBIDE_REACTION_FORMULA)
            ->setActivityId(self::ACTIVITY_REACTION)
            ->setProductTypeId(self::FERNITE_CARBIDE)
            ->setQuantity(10000);
        $repository = $this->createMock(IndustryActivityProductRepository::class);
        $repository->expects(self::exactly($expectedReads))->method('findBlueprintForProduct')->willReturn($formula);

        return $repository;
    }

    private function typeRepository(int $expectedReads): InvTypeRepository
    {
        $types = [];
        foreach ([
            self::HAIL_L => self::AMMO_GROUP_ID,
            self::RAM_AMMUNITION_TECH => self::TOOL_GROUP_ID,
            self::FERNITE_CARBIDE => self::COMPOSITE_GROUP_ID,
            self::FERNITE_CARBIDE_REACTION_FORMULA => self::REACTION_FORMULAS_GROUP_ID,
        ] as $typeId => $groupId) {
            $types[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName('Type '.$typeId)->setGroup((new InvGroup())->setGroupId($groupId));
        }
        $repository = $this->createMock(InvTypeRepository::class);
        $repository->expects(self::exactly($expectedReads))->method('find')->willReturnCallback(static fn (mixed $typeId): ?InvType => $types[$typeId] ?? null);

        return $repository;
    }
}
