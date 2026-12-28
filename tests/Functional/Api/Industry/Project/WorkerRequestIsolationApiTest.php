<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1868')]
final class WorkerRequestIsolationApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
    }

    #[DataProvider('projectReads')]
    public function testAnOutsiderReadingRightAfterTheOwnerOnTheSameKernelGetsNothingOfTheOwner(string $uriAfterTheProject): void
    {
        $projectUri = $this->projectUri($this->hecateBatch).$uriAfterTheProject;

        $this->actAs($this->owner);
        $this->request('GET', $projectUri);
        self::assertResponseStatusCodeSame(200);
        $ownerBody = (string) $this->client->getResponse()->getContent();

        $this->actAs($this->outsider);
        $this->request('GET', $projectUri);
        self::assertResponseStatusCodeSame(403);
        self::assertStringNotContainsString('Hecate', (string) $this->client->getResponse()->getContent());

        $this->actAs($this->owner);
        $this->request('GET', $projectUri);
        self::assertResponseStatusCodeSame(200);
        self::assertSame($ownerBody, (string) $this->client->getResponse()->getContent());
    }

    public function testTheOutsiderListsNoProjectOfTheOwnerRightAfterTheOwnerListedThem(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', '/api/industry/projects');
        self::assertNotSame([], $this->responseJson());

        $this->actAs($this->outsider);
        $this->request('GET', '/api/industry/projects');

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->responseJson());
    }

    public function testTheOutsiderPlaceActionsDoNotCarryTheOwnerProjects(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', '/api/industry/place-actions');
        self::assertResponseStatusCodeSame(200);
        $ownerBody = (string) $this->client->getResponse()->getContent();

        $this->actAs($this->outsider);
        $this->request('GET', '/api/industry/place-actions');

        self::assertResponseStatusCodeSame(200);
        self::assertNotSame($ownerBody, (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Hecate', (string) $this->client->getResponse()->getContent());
    }

    public static function projectReads(): iterable
    {
        yield 'project' => [''];
        yield 'cockpit' => ['/cockpit'];
        yield 'bom' => ['/bom'];
        yield 'work-stations' => ['/work-stations'];
        yield 'sourcing-decisions' => ['/sourcing-decisions'];
        yield 'station-quantities' => ['/station-quantities'];
        yield 'transport-legs' => ['/transport-legs'];
        yield 'place-actions' => ['/place-actions'];
    }
}
