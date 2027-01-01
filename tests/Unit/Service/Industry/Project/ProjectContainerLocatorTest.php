<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectContainer;
use App\Entity\PersonalStockContainer;
use App\Repository\IndustryProjectRepository;
use App\Repository\PersonalStockContainerRepository;
use App\Service\Industry\Project\ProjectContainerLocator;
use App\Service\Industry\Project\ProjectContainerPlacer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ProjectContainerLocator::class)]
#[Group('issue-2243')]
final class ProjectContainerLocatorTest extends TestCase
{
    use BuildsProjectContainerAssetCache;

    private const string NAME = '1_Srek';
    private const string OTHER_NAME = '1_Srek_bis';

    private array $personalStockContainerNames = [];

    public function testLocatesAContainerAtThePlanStationWhereOneOfTheProjectNamesIsFound(): void
    {
        $project = $this->projectDeclaring([self::NAME, self::OTHER_NAME]);
        $this->cacheContainer(self::OTHER_NAME, $this->officeAtStationA);

        $located = $this->locatorOf($project)->locateOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(1, $located);
        self::assertSame([[self::NAME, null], [self::OTHER_NAME, self::STATION_A]], $this->containersOf($project));
    }

    public function testAddsAContainerOfTheSameNameAtEveryFurtherStationWhereItIsFound(): void
    {
        $project = $this->projectDeclaring([self::NAME]);
        $this->cacheContainer(self::NAME, $this->officeAtStationA);
        $this->cacheContainer('1_SREK', $this->cacheOffice(self::STATION_C));

        $located = $this->locatorOf($project)->locateOpenProjectsOfCorporation(self::CORPORATION_ID);

        self::assertSame(2, $located);
        self::assertSame([[self::NAME, self::STATION_A], [self::NAME, self::STATION_C]], $this->containersOf($project));
    }

    public function testRecordsNothingForAContainerFoundOutsideThePlanStations(): void
    {
        $project = $this->projectDeclaring([self::NAME]);
        $this->cacheContainer(self::NAME, $this->officeAtStationB);

        self::assertSame(0, $this->locatorOf($project)->locateOpenProjectsOfCorporation(self::CORPORATION_ID));
        self::assertSame([[self::NAME, null]], $this->containersOf($project));
    }

    public function testRecordsNothingForAContainerNamedLikeAPersonalStockContainer(): void
    {
        $project = $this->projectDeclaring([self::NAME]);
        $this->personalStockContainerNames = [self::NAME];
        $this->cacheContainer(self::NAME, $this->officeAtStationA);

        self::assertSame(0, $this->locatorOf($project)->locateOpenProjectsOfCorporation(self::CORPORATION_ID));
        self::assertSame([[self::NAME, null]], $this->containersOf($project));
    }

    public function testRecordsNothingWhenTheContainerIsInADivisionTheOwnerCannotSee(): void
    {
        $project = $this->projectDeclaring([self::NAME]);
        $this->cacheContainer(self::NAME, $this->officeAtStationA, 'CorpSAG3');

        self::assertSame(0, $this->locatorOf($project)->locateOpenProjectsOfCorporation(self::CORPORATION_ID));
        self::assertSame([[self::NAME, null]], $this->containersOf($project));
    }

    private function projectDeclaring(array $names): IndustryProject
    {
        $project = $this->project();
        $project->declareContainers($names);

        return $project;
    }

    private function locatorOf(IndustryProject $project): ProjectContainerLocator
    {
        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('findOpenOwnedByCorporation')->willReturn([$project]);
        $personalContainers = $this->createStub(PersonalStockContainerRepository::class);
        $personalContainers->method('findByUser')->willReturn(array_map(
            static fn (string $name): PersonalStockContainer => new PersonalStockContainer($project->getOwner(), 1, $name, 'Division 2', self::STATION_A, 'A'),
            $this->personalStockContainerNames,
        ));
        $stations = $this->stationsOf(
            [$this->planStructureA, $this->planStructureC],
            [$this->planStructureA->getId()->toRfc4122(), $this->planStructureC->getId()->toRfc4122()],
        );

        return new ProjectContainerLocator(
            $projectRepository,
            $stations,
            new ProjectContainerPlacer($stations, $personalContainers),
            $this->containerService,
            $this->visibleAssetsFinder,
            $this->assetRepository,
            $this->createStub(EntityManagerInterface::class),
            new NullLogger(),
        );
    }

    private function containersOf(IndustryProject $project): array
    {
        $containers = array_map(
            static fn (IndustryProjectContainer $container): array => [$container->getName(), $container->getLocationId()],
            $project->getContainers()->toArray(),
        );
        sort($containers);

        return $containers;
    }
}
