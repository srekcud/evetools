<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\User;
use App\Industry\Application\PlannedProduction;
use App\Industry\Domain\ActivityKind;
use App\Industry\Domain\Job;
use App\Industry\Domain\MaterialEfficiency;
use App\Industry\Domain\Plan;
use App\Industry\Domain\Quantity;
use App\Industry\Domain\Runs;
use App\Industry\Domain\TimeEfficiency;
use App\Service\Industry\Project\IndustryProjectService;
use App\Service\Industry\Project\ProjectJobMaterialNeedsLoader;
use App\Service\Memory\ReadScopeMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ProjectJobMaterialNeedsLoader::class)]
#[Group('issue-449')]
final class ProjectJobMaterialNeedsLoaderTest extends TestCase
{
    use BuildsChainBomLines;

    private const int TRITANIUM = 34;
    private const int PRODUCT = 449_301;

    public function testNeedsAreReadFromThePlanOfTheProjectOwner(): void
    {
        $owner = new User();
        $project = (new IndustryProject())->setOwner($owner);
        $line = $this->jobLine(self::PRODUCT, 'Product', 'final', null, runs: 10);
        $job = new Job(self::PRODUCT, ActivityKind::Manufacturing, new Runs(10), new MaterialEfficiency(10), new TimeEfficiency(20), [self::TRITANIUM => new Quantity(500)]);
        $service = $this->createMock(IndustryProjectService::class);
        $service->expects(self::once())->method('planOf')->with($project, $owner)->willReturn(new PlannedProduction(new Plan([$job], [], []), []));

        $needs = (new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory()))->load($project, [$line]);

        self::assertSame([self::lineId($line) => [self::TRITANIUM => 500]], $needs);
    }

    public function testNeedsAreUnknownWhenThePlanCannotBeComputed(): void
    {
        $project = (new IndustryProject())->setOwner(new User());
        $service = $this->createStub(IndustryProjectService::class);
        $service->method('planOf')->willThrowException(new \RuntimeException('No blueprint or reaction found for product type ID 449301'));

        $needs = (new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory()))->load($project, [$this->jobLine(self::PRODUCT, 'Product', 'final', null)]);

        self::assertNull($needs);
    }

    #[Group('issue-1731')]
    public function testPlanFailureIsLoggedWithTheProjectAndTheCauseAndTheNeedsStayUnknown(): void
    {
        $project = $this->projectWithId('01970000-0000-7000-8000-0000000017c1');
        $failure = new \RuntimeException('No blueprint or reaction found for product type ID 449301');
        $service = $this->createStub(IndustryProjectService::class);
        $service->method('planOf')->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            self::isString(),
            ['projectId' => '01970000-0000-7000-8000-0000000017c1', 'exception' => $failure],
        );

        $needs = (new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory(), $logger))->load($project, [$this->jobLine(self::PRODUCT, 'Product', 'final', null)]);

        self::assertNull($needs);
    }

    #[Group('issue-1731')]
    public function testPlanThatIsComputedLogsNothing(): void
    {
        $project = $this->projectWithId('01970000-0000-7000-8000-0000000017c2');
        $line = $this->jobLine(self::PRODUCT, 'Product', 'final', null, runs: 10);
        $job = new Job(self::PRODUCT, ActivityKind::Manufacturing, new Runs(10), new MaterialEfficiency(10), new TimeEfficiency(20), [self::TRITANIUM => new Quantity(500)]);
        $service = $this->createStub(IndustryProjectService::class);
        $service->method('planOf')->willReturn(new PlannedProduction(new Plan([$job], [], []), []));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        (new ProjectJobMaterialNeedsLoader($service, new ReadScopeMemory(), $logger))->load($project, [$line]);
    }

    private function projectWithId(string $id): IndustryProject
    {
        $project = (new IndustryProject())->setOwner(new User());
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($project, Uuid::fromString($id));

        return $project;
    }
}
