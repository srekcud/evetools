<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Enum\ContributionStatus;
use App\Enum\ContributionType;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Tests\Functional\Api\Industry\SeedsJitaOrderBooksAndCostIndices;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1903')]
final class IndustryWorkshopProjectsQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;
    use SeedsJitaOrderBooksAndCostIndices;

    private const string WORKSHOP_URI = '/api/industry/workshop-projects';
    private const int FEW_EXTRA_PROJECTS = 2;
    private const int MORE_EXTRA_PROJECTS = 5;
    private const int JOB_LINES_PER_PROJECT = 10;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 70_000;
    private const int FIRST_ESI_JOB_ID = 500_000;
    private const float SOLD_PROJECT_PROFIT = 9_000_000.0;

    private int $extraProjects = 0;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->recordEsiRequestsInsteadOfSendingThem();
        $this->seedNoJitaSellOrderFor(self::HECATE_TYPE_ID);
    }

    public function testQueryCountDoesNotGrowWithTheNumberOfProjectsAndTheirJobLines(): void
    {
        $this->addSoloProjects(self::FEW_EXTRA_PROJECTS);
        $queriesWithFewProjects = $this->workshopQueries();

        $this->addSoloProjects(self::MORE_EXTRA_PROJECTS);
        $queriesWithMoreProjects = $this->workshopQueries();

        self::assertSame(count($queriesWithFewProjects), count($queriesWithMoreProjects));
    }

    public function testEveryProjectKeepsItsOwnSalesAndApprovedContributions(): void
    {
        $this->addSoloProjects(self::FEW_EXTRA_PROJECTS);

        $this->workshopQueries();

        self::assertSame(
            [
                ['Solo 0', ['amount' => self::SOLD_PROJECT_PROFIT, 'status' => 'final'], 1_000_000.0],
                ['Solo 1', ['amount' => null, 'status' => 'awaiting_sales'], 1_000_000.0],
            ],
            $this->soloRows(),
        );
    }

    private function addSoloProjects(int $count): void
    {
        $this->em->clear();
        $this->owner = $this->em->find(User::class, $this->owner->getId()) ?? throw new \LogicException('The owner is not persisted.');
        for ($added = 0; $added < $count; ++$added) {
            $index = $this->extraProjects++;
            $project = $this->persistProject('Solo '.$index);
            $project->changeSaleSettings($project->getSaleSettings()->withFees(0.0, 0.0));
            $membership = $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $materialLine = $this->addMaterialLine($project, self::TRITANIUM_TYPE_ID, 'Tritanium', 1_000, 4.0);
            $this->addContribution($membership, $materialLine, ContributionType::Material, 1_000, 1_000_000.0, ContributionStatus::Approved);
            $this->addJobLine($project, self::HECATE_TYPE_ID, 'Hecate', 'final', 1, 1, 10, 20, null);
            for ($line = 0; $line < self::JOB_LINES_PER_PROJECT; ++$line) {
                $typeId = self::FIRST_EXTRA_JOB_TYPE_ID + $index * 100 + $line;
                $jobLine = $this->addJobLine($project, $typeId, 'Component '.$typeId, 'component', 2, 20, 10, 20, self::HECATE_TYPE_ID);
                $jobMatch = (new IndustryProjectJobMatch())->setBomLine($jobLine)->setEsiJobId(self::FIRST_ESI_JOB_ID + $index * 100 + $line)->setStatus('active')->setRuns(1)->setMatchedAt(new \DateTimeImmutable());
                $jobLine->getJobMatches()->add($jobMatch);
                $this->em->persist($jobMatch);
            }
            if (0 === $index % 2) {
                $this->addSale($project, self::HECATE_TYPE_ID, 'Hecate', 1, 10_000_000.0, 'Jita IV - Moon 4', '2026-11-02T10:00:00+00:00');
            }
        }
        $this->em->flush();
    }

    /**
     * @return list<string>
     */
    private function workshopQueries(): array
    {
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', self::WORKSHOP_URI));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }

    /**
     * @return list<array{string, array{amount: float|null, status: string}, float|null}>
     */
    private function soloRows(): array
    {
        $namesById = [];
        foreach ($this->em->getRepository(IndustryProject::class)->findAll() as $project) {
            $namesById[$project->getId()->toRfc4122()] = $project->getName();
        }

        $rows = [];
        foreach ($this->responseJson() as $row) {
            $name = $namesById[$row['projectId']];
            if (str_starts_with($name, 'Solo ')) {
                $rows[] = [$name, ['amount' => null === $row['profit']['amount'] ? null : (float) $row['profit']['amount'], 'status' => $row['profit']['status']], (float) $row['engagedCapital']];
            }
        }
        sort($rows);

        return $rows;
    }
}
