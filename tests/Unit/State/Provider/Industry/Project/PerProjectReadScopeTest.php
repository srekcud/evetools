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
use App\State\Provider\Industry\Project\ProjectSourcingDecisionsProvider;
use App\State\Provider\Industry\Project\ProjectStationQuantitiesProvider;
use App\State\Provider\Industry\Project\ProjectTransportLegsProvider;
use App\State\Provider\Industry\Project\ProjectWorkStationsProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Uid\Uuid;

#[Group('issue-1569')]
final class PerProjectReadScopeTest extends TestCase
{
    private const string PROBE_NAMESPACE = 'probe';
    private const string PROBE_KEY = 'project-read';

    private int $probeComputations = 0;
    private ReadScopeMemory $memory;

    protected function setUp(): void
    {
        $this->memory = new ReadScopeMemory();
    }

    #[DataProvider('providersReadingOneProject')]
    public function testEverythingRememberedDuringTheReadIsSharedWithinTheRequestAndForgottenAfterwards(string $providerClass): void
    {
        $provider = $this->providerWithAProbeAfterTheAccessCheck($providerClass);

        try {
            $provider->provide(new Get(), ['projectId' => Uuid::v7()->toRfc4122()]);
            self::fail('The probe stops the read after the access check.');
        } catch (AccessDeniedHttpException) {
        }

        self::assertSame(1, $this->probeComputations);
        $this->probe();
        self::assertSame(2, $this->probeComputations);
    }

    public static function providersReadingOneProject(): iterable
    {
        yield 'work-stations' => [ProjectWorkStationsProvider::class];
        yield 'sourcing-decisions' => [ProjectSourcingDecisionsProvider::class];
        yield 'transport-legs' => [ProjectTransportLegsProvider::class];
        yield 'station-quantities' => [ProjectStationQuantitiesProvider::class];
        yield 'plan-reads' => [ProjectPlanReadsProvider::class];
    }

    private function providerWithAProbeAfterTheAccessCheck(string $providerClass): ProviderInterface
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->createStub(User::class));
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturn(new IndustryProject(new User()));
        $accessChecker = $this->createStub(ProjectAccessChecker::class);
        $accessChecker->method('assertAcceptedMember')->willReturnCallback(function (): void {
            $this->probe();
            $this->probe();

            throw new AccessDeniedHttpException('Probe');
        });

        self::assertTrue(class_exists($providerClass), $providerClass.' is missing');

        $arguments = [];
        foreach ((new \ReflectionClass($providerClass))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $arguments[] = match ($type = $parameter->getType()?->getName()) {
                AuthenticatedUser::class => new AuthenticatedUser($security),
                IndustryProjectRepository::class => $projectRepository,
                ProjectAccessChecker::class => $accessChecker,
                ReadScopeMemory::class => $this->memory,
                default => $this->collaborator($type),
            };
        }

        return new $providerClass(...$arguments);
    }

    private function collaborator(string $class): object
    {
        $reflection = new \ReflectionClass($class);

        return $reflection->isFinal() ? $reflection->newInstanceWithoutConstructor() : $this->createStub($class);
    }

    private function probe(): void
    {
        $this->memory->remember(self::PROBE_NAMESPACE, self::PROBE_KEY, function (): int {
            return ++$this->probeComputations;
        });
    }
}
