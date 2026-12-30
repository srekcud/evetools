<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Blueprint;

use App\Repository\OwnedBlueprintRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OriginalBlueprintFinder::class)]
#[Group('issue-1569')]
final class OriginalBlueprintFinderMemoryTest extends TestCase
{
    use BuildsBlueprintLibrary;

    public function testBlueprintsOfAUserAreReadOncePerReadScope(): void
    {
        $repository = $this->createMock(OwnedBlueprintRepository::class);
        $repository->expects(self::once())->method('findBestUsesByCharacters')->willReturn([]);
        $repository->method('findBestUsesByCorporationId')->willReturn([]);
        $finder = new OriginalBlueprintFinder($repository, $this->visibilityOf([]), $memory = new ReadScopeMemory());
        $user = $this->userOf(self::MAIN_USER_ID, $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE]));

        $memory->within(function () use ($finder, $user): void {
            self::assertSame([], $finder->bestUsesOwnedBy($user));
            self::assertSame([], $finder->bestUsesOwnedBy($user));
        });
    }

    public function testBlueprintsAreReadAgainForAnotherUserAndOutsideAReadScope(): void
    {
        $repository = $this->createMock(OwnedBlueprintRepository::class);
        $repository->expects(self::exactly(4))->method('findBestUsesByCharacters')->willReturn([]);
        $repository->method('findBestUsesByCorporationId')->willReturn([]);
        $finder = new OriginalBlueprintFinder($repository, $this->visibilityOf([]), $memory = new ReadScopeMemory());
        $user = $this->userOf(self::MAIN_USER_ID, $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE]));
        $other = $this->userOf(self::MAIN_USER_ID, $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE]));

        $memory->within(function () use ($finder, $user, $other): void {
            $finder->bestUsesOwnedBy($user);
            $finder->bestUsesOwnedBy($other);
        });
        $finder->bestUsesOwnedBy($user);
        $finder->bestUsesOwnedBy($user);
    }
}
