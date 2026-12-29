<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\Sde\IndustryActivityProduct;
use App\Entity\Sde\InvType;
use App\Entity\User;
use App\Industry\Application\InventionCatalog;
use App\Industry\Application\InventionRecipe;
use App\Industry\Domain\CharacterSkills;
use App\Industry\Domain\Runs;
use App\Repository\Sde\IndustryActivityProductRepository;
use App\Repository\Sde\IndustryActivitySkillRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\Industry\Project\ChainSkillGaps;
use App\Service\Industry\Project\ChainSkillHolders;
use App\Service\Industry\Project\ProjectChainNode;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChainSkillGaps::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1753')]
final class ChainSkillGapsTest extends TestCase
{
    private const int MANUFACTURING_ACTIVITY = 1;
    private const int COPYING_ACTIVITY = 5;
    private const int INVENTION_ACTIVITY = 8;
    private const int REACTION_ACTIVITY = 11;
    private const int ISHTAR = 12005;
    private const int ISHTAR_BLUEPRINT = 12006;
    private const int NOCXIUM_ATOMS = 16637;
    private const int NOCXIUM_FORMULA = 46170;
    private const int HAMMERHEAD_II = 2205;
    private const int HAMMERHEAD_I_BLUEPRINT = 2204;
    private const int MECHANICAL_ENGINEERING = 3392;
    private const int ADVANCED_INDUSTRY = 3380;
    private const int REACTIONS = 45746;
    private const int SCIENCE = 3402;
    private const int UNKNOWN_SKILL = 99999;

    public function testStepNoCandidateCanRunIsFlaggedWithTheSkillsItLacks(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 3, self::ADVANCED_INDUSTRY => 5])]))
            ->of(new IndustryProject(new User()), [$this->node('node-ishtar', 'manufacturing', self::ISHTAR)]);

        self::assertSame(
            ['node-ishtar' => [['skillId' => self::MECHANICAL_ENGINEERING, 'skillName' => 'Mechanical Engineering', 'requiredLevel' => 5, 'heldLevel' => 3]]],
            $gaps,
        );
    }

    public function testStepOneCandidateCanRunIsNotFlagged(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [
            CharacterSkills::synchronised([]),
            CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 5, self::ADVANCED_INDUSTRY => 4]),
        ]))->of(new IndustryProject(new User()), [$this->node('node-ishtar', 'manufacturing', self::ISHTAR)]);

        self::assertSame([], $gaps);
    }

    public function testTheCharactersAssignedToAStepDecideInsteadOfTheCandidates(): void
    {
        $holders = new InMemoryChainSkillHolders(
            ['node-ishtar' => [CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 1, self::ADVANCED_INDUSTRY => 4])]],
            [CharacterSkills::synchronised([self::MECHANICAL_ENGINEERING => 5, self::ADVANCED_INDUSTRY => 5])],
        );

        $gaps = $this->gaps($holders)->of(new IndustryProject(new User()), [
            $this->node('node-ishtar', 'manufacturing', self::ISHTAR),
            $this->node('node-ishtar-other', 'manufacturing', self::ISHTAR),
        ]);

        self::assertSame(['node-ishtar'], array_keys($gaps));
        self::assertSame(1, $gaps['node-ishtar'][0]['heldLevel']);
    }

    public function testSkillsOfACharacterNeverSynchronisedAreUnknownNotZero(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::neverSynchronised()]))
            ->of(new IndustryProject(new User()), [$this->node('node-ishtar', 'manufacturing', self::ISHTAR)]);

        self::assertSame(
            [
                ['skillId' => self::MECHANICAL_ENGINEERING, 'skillName' => 'Mechanical Engineering', 'requiredLevel' => 5, 'heldLevel' => null],
                ['skillId' => self::ADVANCED_INDUSTRY, 'skillName' => 'Advanced Industry', 'requiredLevel' => 4, 'heldLevel' => null],
            ],
            $gaps['node-ishtar'],
        );
    }

    public function testSkillAbsentFromASynchronisedCharacterIsHeldAtLevelZero(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([self::ADVANCED_INDUSTRY => 4])]))
            ->of(new IndustryProject(new User()), [$this->node('node-ishtar', 'manufacturing', self::ISHTAR)]);

        self::assertSame(0, $gaps['node-ishtar'][0]['heldLevel']);
    }

    public function testNoCandidateAndNoAssignedCharacterMeansNothingToFlag(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders())->of(new IndustryProject(new User()), [$this->node('node-ishtar', 'manufacturing', self::ISHTAR)]);

        self::assertSame([], $gaps);
    }

    public function testReactionStepReadsTheSkillsOfItsFormula(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([self::REACTIONS => 2])]))
            ->of(new IndustryProject(new User()), [$this->node('node-nocxium', 'reaction', self::NOCXIUM_ATOMS)]);

        self::assertSame([['skillId' => self::REACTIONS, 'skillName' => 'Reactions', 'requiredLevel' => 3, 'heldLevel' => 2]], $gaps['node-nocxium']);
    }

    public function testCopyStepReadsTheCopyingSkillsOfTheBlueprintItCopies(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([])]))
            ->of(new IndustryProject(new User()), [$this->node('node-ishtar-copy', 'copy', self::ISHTAR)]);

        self::assertSame([['skillId' => self::SCIENCE, 'skillName' => 'Science', 'requiredLevel' => 1, 'heldLevel' => 0]], $gaps['node-ishtar-copy']);
    }

    public function testInventionStepReadsTheInventionSkillsOfTheT1BlueprintItStartsFrom(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([])]))
            ->of(new IndustryProject(new User()), [$this->node('node-hammerhead-invention', 'invention', self::HAMMERHEAD_II)]);

        self::assertSame([['skillId' => self::SCIENCE, 'skillName' => 'Science', 'requiredLevel' => 2, 'heldLevel' => 0]], $gaps['node-hammerhead-invention']);
    }

    public function testNodesWithoutJobAreNeverFlagged(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([])]))->of(new IndustryProject(new User()), [
            $this->node('node-tritanium', null, 34),
            $this->node('sale', null, null),
        ]);

        self::assertSame([], $gaps);
    }

    public function testStepWithoutKnownBlueprintIsNotFlagged(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([])]))
            ->of(new IndustryProject(new User()), [$this->node('node-raw', 'manufacturing', 99001)]);

        self::assertSame([], $gaps);
    }

    public function testSkillWithoutNameInTheSdeKeepsItsIdentifier(): void
    {
        $gaps = $this->gaps(new InMemoryChainSkillHolders([], [CharacterSkills::synchronised([])]))
            ->of(new IndustryProject(new User()), [$this->node('node-mystery', 'manufacturing', 77001)]);

        self::assertSame([['skillId' => self::UNKNOWN_SKILL, 'skillName' => null, 'requiredLevel' => 1, 'heldLevel' => 0]], $gaps['node-mystery']);
    }

    private function gaps(ChainSkillHolders $holders): ChainSkillGaps
    {
        $products = $this->createStub(IndustryActivityProductRepository::class);
        $products->method('findBlueprintForProduct')->willReturnCallback(
            static fn (int $productTypeId, int $activityId): ?IndustryActivityProduct => match ([$productTypeId, $activityId]) {
                [self::ISHTAR, self::MANUFACTURING_ACTIVITY] => (new IndustryActivityProduct())->setTypeId(self::ISHTAR_BLUEPRINT),
                [self::NOCXIUM_ATOMS, self::REACTION_ACTIVITY] => (new IndustryActivityProduct())->setTypeId(self::NOCXIUM_FORMULA),
                [77001, self::MANUFACTURING_ACTIVITY] => (new IndustryActivityProduct())->setTypeId(77002),
                default => null,
            },
        );

        $skills = $this->createStub(IndustryActivitySkillRepository::class);
        $skills->method('findSkillsForBlueprints')->willReturnCallback(
            static function (array $blueprintTypeIds, int $activityId): array {
                $all = [
                    self::MANUFACTURING_ACTIVITY => [
                        self::ISHTAR_BLUEPRINT => [['skillId' => self::MECHANICAL_ENGINEERING, 'level' => 5], ['skillId' => self::ADVANCED_INDUSTRY, 'level' => 4]],
                        77002 => [['skillId' => self::UNKNOWN_SKILL, 'level' => 1]],
                    ],
                    self::REACTION_ACTIVITY => [self::NOCXIUM_FORMULA => [['skillId' => self::REACTIONS, 'level' => 3]]],
                    self::COPYING_ACTIVITY => [self::ISHTAR_BLUEPRINT => [['skillId' => self::SCIENCE, 'level' => 1]]],
                    self::INVENTION_ACTIVITY => [self::HAMMERHEAD_I_BLUEPRINT => [['skillId' => self::SCIENCE, 'level' => 2]]],
                ];

                return array_intersect_key($all[$activityId] ?? [], array_flip($blueprintTypeIds));
            },
        );

        $types = $this->createStub(InvTypeRepository::class);
        $types->method('findByTypeIds')->willReturnCallback(
            static function (array $typeIds): array {
                $known = [self::MECHANICAL_ENGINEERING => 'Mechanical Engineering', self::ADVANCED_INDUSTRY => 'Advanced Industry', self::REACTIONS => 'Reactions', self::SCIENCE => 'Science'];
                $found = [];
                foreach ($typeIds as $typeId) {
                    if (isset($known[$typeId])) {
                        $found[$typeId] = (new InvType())->setTypeId($typeId)->setTypeName($known[$typeId]);
                    }
                }

                return $found;
            },
        );

        $inventions = $this->createStub(InventionCatalog::class);
        $inventions->method('inventionOf')->willReturnCallback(
            static fn (int $productTypeId): ?InventionRecipe => self::HAMMERHEAD_II === $productTypeId
                ? new InventionRecipe(self::HAMMERHEAD_I_BLUEPRINT, 2203, 0.3, new Runs(10), [])
                : null,
        );

        return new ChainSkillGaps($products, $skills, $types, $inventions, $holders);
    }

    private function node(string $id, ?string $activity, ?int $typeId): ProjectChainNode
    {
        return new ProjectChainNode($id, 'component', null, $typeId, null, $activity, 1, null, null, null, null, 'todo', 'none', null, [], [], [], null, null, null, null);
    }
}
