<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\ProjectLifecycle;
use App\Enum\ProjectStatus;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

#[Group('issue-2143')]
final class ProjectPlanRecalculationApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
    }

    public function testAcceptedMemberIsRefusedBecauseOnlyTheOwnerMayRecalculate(): void
    {
        $this->client->loginUser($this->member, 'api');
        $this->request('POST', $this->recalculationUri());

        self::assertResponseStatusCodeSame(403);
    }

    public function testOutsiderIsRefused(): void
    {
        $this->client->loginUser($this->outsider, 'api');
        $this->request('POST', $this->recalculationUri());

        self::assertResponseStatusCodeSame(403);
    }

    public function testCompletedProjectIsRefusedWithTheReason(): void
    {
        $this->ishtarBatch->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Completed));
        $this->em->flush();

        $this->client->loginUser($this->owner, 'api');
        $this->request('POST', $this->recalculationUri());

        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString('completed', (string) $this->client->getResponse()->getContent());
    }

    public function testUnknownProjectAnswers404(): void
    {
        $this->client->loginUser($this->owner, 'api');
        $this->request('POST', '/api/industry/projects/'.Uuid::v7()->toRfc4122().'/recalculate-plan');

        self::assertResponseStatusCodeSame(404);
    }

    private function recalculationUri(): string
    {
        return $this->projectUri($this->ishtarBatch).'/recalculate-plan';
    }
}
