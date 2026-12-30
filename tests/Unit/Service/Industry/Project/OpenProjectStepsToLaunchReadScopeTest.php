<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectBomLineRepository;
use App\Repository\IndustryProjectRepository;
use App\Repository\OwnedBlueprintRepository;
use App\Service\Industry\Blueprint\OriginalBlueprintFinder;
use App\Service\Industry\Project\OpenProjectStepsToLaunch;
use App\Service\Industry\Project\ProjectChainLoader;
use App\Service\Industry\Project\ProjectContainerFulfillment;
use App\Service\Industry\Project\ProjectLineFulfillments;
use App\Service\Memory\ReadScopeMemory;
use App\Tests\Unit\Service\Industry\Blueprint\BuildsBlueprintLibrary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenProjectStepsToLaunch::class)]
#[Group('issue-2072')]
final class OpenProjectStepsToLaunchReadScopeTest extends TestCase
{
    use BuildsBlueprintLibrary;
    use BuildsChainBomLines;

    private const array EVERY_CATEGORY = ['manufacturing', 'reaction'];
    private const int RIFTER_HULL = 2_072_001;
    private const int FUEL_BLOCK = 2_072_002;

    public function testBlueprintsOfTheOwnerAreReadOnceForEveryProjectPlannedByOneRead(): void
    {
        $repository = $this->createMock(OwnedBlueprintRepository::class);
        $repository->expects(self::once())->method('findBestUsesByCharacters')->willReturn([]);
        $repository->expects(self::once())->method('findBestUsesByCorporationId')->willReturn([]);
        $memory = new ReadScopeMemory();
        $finder = new OriginalBlueprintFinder($repository, $this->visibilityOf([]), $memory);
        $owner = $this->userOf(self::MAIN_USER_ID, $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE]));

        $plannedProjectCount = 0;
        $chainLoader = $this->createStub(ProjectChainLoader::class);
        $chainLoader->method('todoJobLinesOf')->willReturnCallback(function () use ($finder, $owner, &$plannedProjectCount): \Generator {
            ++$plannedProjectCount;
            $finder->bestUsesOwnedBy($owner);

            yield from [];
        });
        $fulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $fulfillment->method('of')->willReturn(ProjectLineFulfillments::none());
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturn([
            $this->projectWithJobs('Rifter wave one', '2026-11-17 10:00:00', [$this->jobLine(self::RIFTER_HULL, 'Rifter Hull', 'component', null, 4)]),
            $this->projectWithJobs('Fuel wave one', '2026-11-18 10:00:00', [$this->jobLine(self::FUEL_BLOCK, 'Helium Fuel Block', 'component', null, 3, 'reaction')]),
        ]);
        $openProjectSteps = new OpenProjectStepsToLaunch(
            $projectRepository,
            $this->createStub(IndustryProjectBomLineRepository::class),
            $fulfillment,
            $chainLoader,
            $memory,
        );

        $openProjectSteps->firstStepsOf($owner, self::EVERY_CATEGORY);

        self::assertSame(2, $plannedProjectCount);
    }

    public function testBlueprintsAreReadAgainByTheNextRead(): void
    {
        $repository = $this->createMock(OwnedBlueprintRepository::class);
        $repository->expects(self::exactly(2))->method('findBestUsesByCharacters')->willReturn([]);
        $repository->method('findBestUsesByCorporationId')->willReturn([]);
        $memory = new ReadScopeMemory();
        $finder = new OriginalBlueprintFinder($repository, $this->visibilityOf([]), $memory);
        $owner = $this->userOf(self::MAIN_USER_ID, $this->pilot('Aria Solberg', self::MAIN_CORPORATION_ID, self::MAIN_CORPORATION_NAME, [self::PERSONAL_SCOPE]));

        $chainLoader = $this->createStub(ProjectChainLoader::class);
        $chainLoader->method('todoJobLinesOf')->willReturnCallback(function () use ($finder, $owner): \Generator {
            $finder->bestUsesOwnedBy($owner);

            yield from [];
        });
        $fulfillment = $this->createStub(ProjectContainerFulfillment::class);
        $fulfillment->method('of')->willReturn(ProjectLineFulfillments::none());
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturn([
            $this->projectWithJobs('Rifter wave one', '2026-11-17 10:00:00', [$this->jobLine(self::RIFTER_HULL, 'Rifter Hull', 'component', null, 4)]),
        ]);
        $openProjectSteps = new OpenProjectStepsToLaunch(
            $projectRepository,
            $this->createStub(IndustryProjectBomLineRepository::class),
            $fulfillment,
            $chainLoader,
            $memory,
        );

        $openProjectSteps->firstStepsOf($owner, self::EVERY_CATEGORY);
        $openProjectSteps->firstStepsOf($owner, self::EVERY_CATEGORY);
    }

    /**
     * @param list<IndustryProjectBomLine> $bomLines
     */
    private function projectWithJobs(string $name, string $createdAt, array $bomLines): IndustryProject
    {
        $project = (new IndustryProject(new User()))->rename($name)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        (new \ReflectionProperty(IndustryProject::class, 'createdAt'))->setValue($project, new \DateTimeImmutable($createdAt.' +00:00'));
        foreach ($bomLines as $line) {
            $project->getBomItems()->add($line);
        }

        return $project;
    }
}
