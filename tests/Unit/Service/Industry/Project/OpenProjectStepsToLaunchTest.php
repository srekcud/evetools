<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectBomLineMark;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\BomLineMarkState;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Industry\Project\OpenProjectStepsToLaunch;
use App\Industry\Application\PlannedCopyDurations;
use App\Service\Industry\Project\ProjectChainBuilder;
use App\Service\Industry\Project\ProjectChainLoader;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Industry\Project\StepToLaunch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenProjectStepsToLaunch::class)]
#[CoversClass(ProjectChainBuilder::class)]
#[CoversClass(StepToLaunch::class)]
#[Group('issue-1207')]
#[Group('issue-2041')]
final class OpenProjectStepsToLaunchTest extends TestCase
{
    use BuildsChainBomLines;

    private const array EVERY_CATEGORY = ['manufacturing', 'reaction', 'science'];
    private const int RIFTER_HULL = 1_207_001;
    private const int RIFTER = 1_207_002;
    private const int MAELSTROM_HULL = 1_207_003;
    private const int RIFTER_BLUEPRINT = 1_207_004;
    private const int FUEL_BLOCK = 1_207_006;
    private const int TRITANIUM = 34;

    /** @var list<IndustryProject> */
    private array $openProjects = [];

    /** @var list<string> */
    private array $plannedProjectNames = [];

    /** @var list<string> */
    private array $fulfillmentReadProjectNames = [];

    /** @var array<string, array<int, int>> */
    private array $materialNeedsByLineId = [];

    private OpenProjectStepsToLaunch $openProjectSteps;

    private IndustryProjectBomLineRepository&MockObject $bomLineRepository;

    protected function setUp(): void
    {
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturnCallback(fn (): array => $this->openProjects);

        $fulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $fulfillment->method('of')->willReturnCallback(function (IndustryProject $project): ProjectLineFulfillments {
            $this->fulfillmentReadProjectNames[] = (string) $project->getName();

            return ProjectLineFulfillments::none();
        });

        $builder = $this->chainBuilder();
        $chainLoader = $this->createStub(ProjectChainLoader::class);
        $chainLoader->method('todoJobLinesOf')->willReturnCallback(fn (IndustryProject $project, array $bomLines, ProjectLineFulfillments $fulfillments, \Closure $isWanted): \Generator => $builder->todoJobLinesOf($bomLines, function () use ($project): array {
            $this->plannedProjectNames[] = (string) $project->getName();

            return $this->materialNeedsByLineId;
        }, $fulfillments, $isWanted));

        $this->bomLineRepository = $this->createMock(IndustryProjectBomLineRepository::class);
        $this->openProjectSteps = new OpenProjectStepsToLaunch($projectRepository, $this->bomLineRepository, $fulfillment, $chainLoader);
    }

    public function testOldestProjectGivesTheStepAndTheNextOnesAreNotPlanned(): void
    {
        $recentProject = $this->openProject('Rifter wave two', ProjectStatus::InProgress, '2026-11-20 10:00:00', [$this->readyJob(self::MAELSTROM_HULL, 'Maelstrom Hull', 7)]);
        $oldProject = $this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [$this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4)]);
        $this->openProjects = [$recentProject, $oldProject];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing']);

        self::assertEquals(['manufacturing' => new StepToLaunch('manufacturing', $oldProject->getId()->toRfc4122(), 'Rifter wave one', self::RIFTER_HULL, 'Rifter Hull', 4)], $steps);
        self::assertSame(['Rifter wave one'], $this->plannedProjectNames);
        self::assertSame(['Rifter wave one'], $this->fulfillmentReadProjectNames);
    }

    public function testFirstStepOfEachCategoryFollowsTheChainOrder(): void
    {
        $project = $this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
            $this->readyJob(self::RIFTER, 'Rifter', 11, 'final'),
            $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4),
            $this->readyJob(self::MAELSTROM_HULL, 'Maelstrom Hull', 9),
            $this->readyJob(self::FUEL_BLOCK, 'Helium Fuel Block', 3, 'component', 'reaction'),
            $this->readyJob(self::RIFTER_BLUEPRINT, 'Rifter Blueprint', 20, 'blueprint', 'copy'),
        ]);
        $this->openProjects = [$project];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), self::EVERY_CATEGORY);

        self::assertSame(self::MAELSTROM_HULL, $steps['manufacturing']->typeId);
        self::assertSame(self::FUEL_BLOCK, $steps['reaction']->typeId);
        self::assertSame(self::RIFTER_BLUEPRINT, $steps['science']->typeId);
    }

    public function testCategoryMissingFromTheFirstProjectIsReadInTheNextOne(): void
    {
        $firstProject = $this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [$this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4)]);
        $secondProject = $this->openProject('Rifter wave two', ProjectStatus::InProgress, '2026-11-18 10:00:00', [
            $this->readyJob(self::MAELSTROM_HULL, 'Maelstrom Hull', 9),
            $this->readyJob(self::FUEL_BLOCK, 'Helium Fuel Block', 3, 'component', 'reaction'),
        ]);
        $this->openProjects = [$firstProject, $secondProject];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing', 'reaction']);

        self::assertSame('Rifter wave one', $steps['manufacturing']->projectName);
        self::assertSame('Rifter wave two', $steps['reaction']->projectName);
        self::assertSame(['Rifter wave one', 'Rifter wave two'], $this->plannedProjectNames);
    }

    public function testScienceStepsNeedNoPlan(): void
    {
        $this->openProjects = [$this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
            $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4),
            $this->readyJob(self::RIFTER_BLUEPRINT, 'Rifter Blueprint', 20, 'blueprint', 'invention'),
        ])];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['science']);

        self::assertSame(self::RIFTER_BLUEPRINT, $steps['science']->typeId);
        self::assertSame([], $this->plannedProjectNames);
    }

    public function testProjectWithoutJobOfAWantedCategoryIsNotRead(): void
    {
        $this->openProjects = [$this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
            $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4),
            $this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0),
        ])];

        self::assertSame([], $this->openProjectSteps->firstStepsOf(new User(), ['reaction', 'science']));
        self::assertSame([], $this->fulfillmentReadProjectNames);
    }

    public function testDraftProjectIsIgnored(): void
    {
        $this->openProjects = [$this->openProject('Rifter draft', ProjectStatus::Draft, '2026-11-10 10:00:00', [$this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4)])];

        self::assertSame([], $this->openProjectSteps->firstStepsOf(new User(), self::EVERY_CATEGORY));
        self::assertSame([], $this->fulfillmentReadProjectNames);
    }

    public function testJobShortOfMaterialsIsNotAStepAndTheNextSuppliedOneIs(): void
    {
        $shortJob = $this->readyJob(self::MAELSTROM_HULL, 'Maelstrom Hull', 9);
        $suppliedJob = $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4);
        $this->materialNeedsByLineId[self::lineId($shortJob)] = [self::TRITANIUM => 100];
        $this->openProjects = [$this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
            $shortJob,
            $suppliedJob,
            $this->materialLine(self::TRITANIUM, 'Tritanium', 100, 0),
        ])];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing']);

        self::assertSame(self::RIFTER_HULL, $steps['manufacturing']->typeId);
        self::assertSame(['Rifter wave one'], $this->plannedProjectNames);
    }

    public function testJobWaitingForItsComponentIsNotAStepAndTheComponentIs(): void
    {
        $product = $this->readyJob(self::RIFTER, 'Rifter', 1, 'final');
        $component = $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4, parentTypeId: self::RIFTER);
        $this->openProjects = [$this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [$product, $component])];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing']);

        self::assertSame(self::RIFTER_HULL, $steps['manufacturing']->typeId);
    }

    public function testUnknownActivityIsIgnored(): void
    {
        $this->openProjects = [$this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
            $this->readyJob(self::RIFTER_BLUEPRINT, 'Rifter Blueprint', 12, 'blueprint', 'research_me'),
            $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4),
        ])];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), self::EVERY_CATEGORY);

        self::assertSame(['manufacturing'], array_keys($steps));
    }

    public function testCategoryAlreadyCoveredIsNeitherReplacedNorSearchedAgain(): void
    {
        $this->openProjects = [
            $this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [
                $this->readyJob(self::MAELSTROM_HULL, 'Maelstrom Hull', 9),
                $this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4),
            ]),
            $this->openProject('Rifter wave two', ProjectStatus::InProgress, '2026-11-18 10:00:00', [$this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4)]),
            $this->openProject('Rifter wave three', ProjectStatus::InProgress, '2026-11-19 10:00:00', [$this->readyJob(self::FUEL_BLOCK, 'Helium Fuel Block', 3, 'component', 'reaction')]),
        ];

        $steps = $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing', 'reaction']);

        self::assertSame(self::MAELSTROM_HULL, $steps['manufacturing']->typeId);
        self::assertSame(self::FUEL_BLOCK, $steps['reaction']->typeId);
        self::assertSame(['Rifter wave one', 'Rifter wave three'], $this->fulfillmentReadProjectNames);
    }

    public function testLineCollectionsOfAReadProjectAreLoadedInOneGo(): void
    {
        $project = $this->openProject('Rifter wave one', ProjectStatus::InProgress, '2026-11-17 10:00:00', [$this->readyJob(self::RIFTER_HULL, 'Rifter Hull', 4)]);
        $this->openProjects = [$project];
        $this->bomLineRepository->expects($this->once())->method('loadLineCollectionsOfProject')->with($project);

        $this->openProjectSteps->firstStepsOf(new User(), ['manufacturing']);
    }

    public function testTodoJobLinesFollowStageThenComponentLevelThenName(): void
    {
        $doneChild = $this->readyJob(self::TRITANIUM, 'Done child', 1);
        $doneChild->setMark((new IndustryProjectBomLineMark(BomLineMarkState::Done, 1, new \DateTimeImmutable('2026-11-17 00:00:00')))->setLine($doneChild));
        $lines = [
            $this->readyJob(self::RIFTER, 'Beta product', 1, 'final'),
            $this->readyJob(self::MAELSTROM_HULL, 'Alpha product', 1, 'final'),
            $this->readyJob(self::RIFTER_HULL, 'Alpha component', 1),
            $this->readyJob(self::FUEL_BLOCK, 'Zulu component', 1),
            $this->readyJob(self::RIFTER_BLUEPRINT, 'Blueprint', 1, 'blueprint', 'copy'),
            $this->materialLine(35, 'Pyerite', 10, 0),
            $this->jobLine(36, 'Without runs', 'component', null)->setRuns(null),
            $doneChild,
        ];
        $builder = $this->chainBuilder([self::RIFTER_HULL => [self::TRITANIUM]]);

        $todo = $builder->todoJobLinesOf($lines, fn (): array => $this->materialNeedsByLineId, ProjectLineFulfillments::none(), static fn (): bool => true);

        self::assertSame(
            ['Blueprint', 'Zulu component', 'Alpha component', 'Alpha product', 'Beta product'],
            array_map(static fn (IndustryProjectBomLine $line): string => $line->getTypeName(), iterator_to_array($todo, false)),
        );
    }

    private function chainBuilder(array $producedIngredientsByTypeId = []): ProjectChainBuilder
    {
        return new ProjectChainBuilder(
            (new \ReflectionClass(PlannedCopyDurations::class))->newInstanceWithoutConstructor(),
            new InMemoryChainRecipeIngredients($producedIngredientsByTypeId),
        );
    }

    private function readyJob(int $typeId, string $typeName, int $runs, string $jobGroup = 'component', string $activity = 'manufacturing', ?int $parentTypeId = null): IndustryProjectBomLine
    {
        $line = $this->jobLine($typeId, $typeName, $jobGroup, $parentTypeId, $runs, $activity);
        $this->materialNeedsByLineId[self::lineId($line)] = [];

        return $line;
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    private function openProject(string $name, ProjectStatus $status, string $createdAt, array $bomLines): IndustryProject
    {
        $project = (new IndustryProject(new User()))->rename($name)->changeLifecycle(ProjectLifecycle::reaching($status));
        (new \ReflectionProperty(IndustryProject::class, 'createdAt'))->setValue($project, new \DateTimeImmutable($createdAt.' +00:00'));
        foreach ($bomLines as $line) {
            $project->getBomItems()->add($line);
        }

        return $project;
    }
}
