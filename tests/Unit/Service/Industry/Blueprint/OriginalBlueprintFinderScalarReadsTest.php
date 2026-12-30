<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Blueprint;

use App\Entity\Character;
use App\Entity\User;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OriginalBlueprintFinder::class)]
#[Group('issue-2070')]
final class OriginalBlueprintFinderScalarReadsTest extends TestCase
{
    use BuildsBlueprintLibrary;

    private Character $main;
    private User $user;

    protected function setUp(): void
    {
        $this->main = $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE, self::CORPORATION_SCOPE]);
        $this->user = $this->userOf(self::MAIN_USER_ID, $this->main);
    }

    public function testListsATypeOnceWhenItsOriginalsAreHeldByACharacterAndByTheCorporation(): void
    {
        $finder = new OriginalBlueprintFinder(
            $this->repositoryHolding([
                $this->personalBlueprint($this->main, 8_301, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_302, self::DRAKE_BLUEPRINT, -1, -1, 4, 8, 3),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_303, self::DRAKE_BLUEPRINT, -1, -1, 2, 4, 4),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_304, self::VEXOR_BLUEPRINT, -1, -1, 2, 4, 3),
            ]),
            $this->visibilityOf([self::MAIN_CORPORATION_ID => [3, 4]]),
        );

        self::assertSame([self::DRAKE_BLUEPRINT, self::VEXOR_BLUEPRINT], $finder->typeIdsOwnedBy($this->user));
    }

    public function testKeepsTheOriginalsOfTheCorporationWhenItConfiguredNoVisibility(): void
    {
        $finder = new OriginalBlueprintFinder(
            $this->repositoryHolding([
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_311, self::DRAKE_BLUEPRINT, -1, -1, 4, 8, null),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_312, self::VEXOR_BLUEPRINT, -1, -1, 6, 12, 2),
            ]),
            $this->visibilityOf([]),
        );

        self::assertSame([self::DRAKE_BLUEPRINT, self::VEXOR_BLUEPRINT], $finder->typeIdsOwnedBy($this->user));
        self::assertSame([self::DRAKE_BLUEPRINT, self::VEXOR_BLUEPRINT], array_keys($finder->bestUsesOwnedBy($this->user)));
    }

    public function testKeepsReadingTheVisibleDivisionsAfterAHiddenOne(): void
    {
        $finder = new OriginalBlueprintFinder(
            $this->repositoryHolding([
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_321, self::DRAKE_BLUEPRINT, -1, -1, 1, 2, 5),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_322, self::ATRON_BLUEPRINT, -1, -1, 9, 18, 3),
            ]),
            $this->visibilityOf([self::MAIN_CORPORATION_ID => [3]]),
        );

        self::assertSame([self::ATRON_BLUEPRINT], array_keys($finder->bestUsesOwnedBy($this->user)));
        self::assertSame([self::ATRON_BLUEPRINT], $finder->typeIdsOwnedBy($this->user));
    }

    public function testReadsOnlyTheCharactersWhenTheUserHasNoMainCharacter(): void
    {
        $user = new User();
        $user->addCharacter($this->main);
        $finder = new OriginalBlueprintFinder(
            $this->repositoryHolding([
                $this->personalBlueprint($this->main, 8_331, self::DRAKE_BLUEPRINT, -1, -1, 10, 20),
                $this->corporationBlueprint(self::MAIN_CORPORATION_ID, 8_332, self::VEXOR_BLUEPRINT, -1, -1, 6, 12, 2),
            ]),
            $this->visibilityOf([]),
        );

        self::assertSame([self::DRAKE_BLUEPRINT], $finder->typeIdsOwnedBy($user));
        self::assertSame([self::DRAKE_BLUEPRINT], array_keys($finder->bestUsesOwnedBy($user)));
    }
}
