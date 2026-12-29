<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectInventionInventorChoice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectInventionInventorChoice::class)]
#[Group('issue-1711')]
final class ProjectInventionInventorChoiceTest extends TestCase
{
    private const string INVENTOR_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8fbb';
    private const string OTHER_INVENTOR_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8fcc';
    private const string STRANGER_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8fdd';

    private IndustryProjectService&MockObject $projectService;
    private User $actor;
    private Character $inventor;
    private Character $otherInventor;

    protected function setUp(): void
    {
        $this->projectService = $this->createMock(IndustryProjectService::class);
        $this->actor = new User();
        $this->inventor = $this->characterWithId(self::INVENTOR_ID);
        $this->otherInventor = $this->characterWithId(self::OTHER_INVENTOR_ID);
        $this->actor->addCharacter($this->inventor);
        $this->actor->addCharacter($this->otherInventor);
    }

    public function testApplyingACharacterOfTheActorStoresItAndRebuildsTheBomOfADraft(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor);
        $this->projectService->expects(self::once())->method('buildBom')->with($project, $this->actor, false);

        $this->choice()->change($project, $this->actor, self::INVENTOR_ID);

        self::assertSame($this->inventor, $project->getInventionInventor());
    }

    #[DataProvider('statusesOfAProjectInProgressProvider')]
    public function testBomOfAProjectThatHasLeftTheDraftRefusesToDropWorkedLines(ProjectStatus $status): void
    {
        $project = (new IndustryProject())->setOwner($this->actor)->changeLifecycle(ProjectLifecycle::reaching($status));
        $this->projectService->expects(self::once())->method('buildBom')->with($project, $this->actor, true);

        $this->choice()->change($project, $this->actor, self::INVENTOR_ID);

        self::assertSame($this->inventor, $project->getInventionInventor());
    }

    public static function statusesOfAProjectInProgressProvider(): iterable
    {
        yield 'published' => [ProjectStatus::Published];
        yield 'in progress' => [ProjectStatus::InProgress];
    }

    public function testEmptyIdRemovesTheInventorAndRebuildsTheBom(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor)->setInventionInventor($this->inventor);
        $this->projectService->expects(self::once())->method('buildBom');

        $this->choice()->change($project, $this->actor, '');

        self::assertNull($project->getInventionInventor());
    }

    public function testSameInventorAndRemovalOfAMissingInventorSkipTheBom(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor)->setInventionInventor($this->inventor);
        $this->projectService->expects(self::never())->method('buildBom');

        $this->choice()->change($project, $this->actor, self::INVENTOR_ID);
        $this->choice()->change((new IndustryProject())->setOwner($this->actor), $this->actor, '');

        self::assertSame($this->inventor, $project->getInventionInventor());
    }

    public function testCharacterOfAnotherUserIsRefusedAndNothingIsChanged(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor)->setInventionInventor($this->inventor);
        $this->projectService->expects(self::never())->method('buildBom');

        try {
            $this->choice()->change($project, $this->actor, self::STRANGER_ID);
            self::fail('A character of another user is refused.');
        } catch (\InvalidArgumentException) {
            self::assertSame($this->inventor, $project->getInventionInventor());
        }
    }

    public function testIdThatIsNotAUuidIsRefused(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor);
        $this->projectService->expects(self::never())->method('buildBom');

        $this->expectException(\InvalidArgumentException::class);

        $this->choice()->change($project, $this->actor, 'not-a-uuid');
    }

    public function testBomThatRefusesTheChangeRestoresThePreviousInventorAndRaisesItsMessage(): void
    {
        $project = (new IndustryProject())->setOwner($this->actor)->setInventionInventor($this->inventor);
        $this->projectService->method('buildBom')->willThrowException(new \RuntimeException('A worked line would disappear.'));

        try {
            $this->choice()->change($project, $this->actor, self::OTHER_INVENTOR_ID);
            self::fail('A BOM that refuses the change makes the change fail.');
        } catch (\InvalidArgumentException $refusal) {
            self::assertSame('A worked line would disappear.', $refusal->getMessage());
            self::assertSame($this->inventor, $project->getInventionInventor());
        }
    }

    private function choice(): ProjectInventionInventorChoice
    {
        return new ProjectInventionInventorChoice($this->projectService);
    }

    private function characterWithId(string $id): Character
    {
        $character = $this->createStub(Character::class);
        $character->method('getId')->willReturn(Uuid::fromString($id));

        return $character;
    }
}
