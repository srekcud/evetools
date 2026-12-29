<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use App\Repository\IndustryProjectParticipantRepository;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Integration\RecordsSqlQueries;
use Doctrine\ORM\PersistentCollection;
use PHPUnit\Framework\Attributes\Group;

#[Group('issue-1569')]
final class IndustryProjectParticipantRepositoryBomLineCollectionsTest extends IntegrationTestCase
{
    use RecordsSqlQueries;

    private IndustryProjectParticipantRepository $repository;
    private array $projectIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = self::getContainer()->get(IndustryProjectParticipantRepository::class);
        $owner = $this->createCharacter(null, 'Aria Solberg')->getUser();
        $projects = [];
        foreach (['Ishtar batch' => [34, 11_478], 'Hecate batch' => [35_683, 38]] as $name => $typeIds) {
            $project = (new IndustryProject())->setOwner($owner)->setName($name)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
            foreach ($typeIds as $typeId) {
                $project->addBomItem((new IndustryProjectBomLine())->setTypeId($typeId)->setTypeName('Type '.$typeId)->setRequiredQuantity(10)->setIsJob(false));
            }
            $this->em->persist($project);
            $projects[] = $project;
        }
        $this->em->flush();
        $this->projectIds = array_map(static fn (IndustryProject $project): string => $project->getId()->toRfc4122(), $projects);
        $this->em->clear();
    }

    public function testDefaultCollectionsAreTheJobLinksAndTheMarksInOneQueryEach(): void
    {
        $projects = $this->projectsWithTheirLines();

        $queries = $this->sqlExecutedDuring(fn () => $this->repository->loadBomLineCollections($projects));

        self::assertCount(2, $queries);
        self::assertSame(['jobMatches' => true, 'marks' => true, 'purchases' => false], $this->initializedCollections($projects));
    }

    public function testOnlyTheRequestedCollectionIsLoadedInOneQuery(): void
    {
        $projects = $this->projectsWithTheirLines();

        $queries = $this->sqlExecutedDuring(fn () => $this->repository->loadBomLineCollections($projects, ['purchases']));

        self::assertCount(1, $queries);
        self::assertSame(['jobMatches' => false, 'marks' => false, 'purchases' => true], $this->initializedCollections($projects));
    }

    public function testCollectionsAlreadyInitializedOnEveryLineAreNotReadAgain(): void
    {
        $projects = $this->projectsWithTheirLines();
        $this->repository->loadBomLineCollections($projects, ['jobMatches', 'purchases']);

        $queries = $this->sqlExecutedDuring(fn () => $this->repository->loadBomLineCollections($projects, ['jobMatches', 'purchases']));

        self::assertSame([], $queries);
    }

    public function testALoadedCollectionDoesNotStopTheNextRequestedOneFromBeingRead(): void
    {
        $projects = $this->projectsWithTheirLines();
        $this->repository->loadBomLineCollections($projects, ['jobMatches']);

        $queries = $this->sqlExecutedDuring(fn () => $this->repository->loadBomLineCollections($projects, ['jobMatches', 'purchases']));

        self::assertCount(1, $queries);
        self::assertSame(['jobMatches' => true, 'marks' => false, 'purchases' => true], $this->initializedCollections($projects));
    }

    private function projectsWithTheirLines(): array
    {
        $projects = array_map(fn (string $id): IndustryProject => $this->em->find(IndustryProject::class, $id), $this->projectIds);
        foreach ($projects as $project) {
            $project->getBomItems()->toArray();
        }

        return $projects;
    }

    private function initializedCollections(array $projects): array
    {
        $lines = array_merge(...array_map(static fn (IndustryProject $project): array => $project->getBomItems()->toArray(), $projects));
        $initialized = [];
        foreach (['jobMatches', 'marks', 'purchases'] as $collection) {
            $initialized[$collection] = array_all($lines, static function (IndustryProjectBomLine $line) use ($collection): bool {
                $value = (new \ReflectionProperty(IndustryProjectBomLine::class, $collection))->getValue($line);

                return $value instanceof PersistentCollection && $value->isInitialized();
            });
        }

        return $initialized;
    }
}
