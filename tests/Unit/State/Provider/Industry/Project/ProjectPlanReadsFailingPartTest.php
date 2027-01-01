<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Provider\Industry\Project;

use ApiPlatform\Metadata\Get;
use ApiPlatform\State\ProviderInterface;
use App\Entity\IndustryProject;
use App\Entity\User;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Memory\ReadScopeMemory;
use App\State\Provider\Industry\Project\ProjectPlanReadsProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[Group('issue-2244')]
final class ProjectPlanReadsFailingPartTest extends TestCase
{
    private const string FAILING_PART_MESSAGE = 'The work stations cannot be read.';

    public function testPartThatFailsWithAnythingButAnUnprocessableEntityFailsTheWholeRead(): void
    {
        $provider = $this->providerWhoseWorkStationsPartThrows(new \LogicException(self::FAILING_PART_MESSAGE));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage(self::FAILING_PART_MESSAGE);

        $provider->provide(new Get(), ['projectId' => $this->projectId()], ['request' => Request::create('/', 'GET', ['parts' => 'workStations'])]);
    }

    public function testPartThatFailsWithAnUnprocessableEntityIsReportedAsItsErrorAndLeavesTheOthersAlone(): void
    {
        $provider = $this->providerWhoseWorkStationsPartThrows(new UnprocessableEntityHttpException(self::FAILING_PART_MESSAGE));

        $resource = $provider->provide(new Get(), ['projectId' => $this->projectId()], ['request' => Request::create('/', 'GET', ['parts' => 'workStations'])]);

        self::assertNull($resource->workStations);
        self::assertSame(['workStations' => self::FAILING_PART_MESSAGE], $resource->errors->getArrayCopy());
    }

    private function projectId(): string
    {
        return (new IndustryProject(new User()))->getId()->toRfc4122();
    }

    private function providerWhoseWorkStationsPartThrows(\Throwable $failure): ProjectPlanReadsProvider
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createStub(User::class));
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn(new IndustryProject(new User()));
        $workStations = $this->createStub(ProviderInterface::class);
        $workStations->method('provide')->willThrowException($failure);
        $unusedPart = $this->createStub(ProviderInterface::class);

        return new ProjectPlanReadsProvider(
            new AuthenticatedUser($security),
            $projectRepository,
            $this->createStub(ProjectAccessChecker::class),
            new ReadScopeMemory(),
            $workStations,
            $unusedPart,
            $unusedPart,
            $unusedPart,
        );
    }
}
