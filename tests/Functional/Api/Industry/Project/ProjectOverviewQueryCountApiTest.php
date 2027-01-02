<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\ESI\CharacterLocationReader;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1521')]
final class ProjectOverviewQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string OVERVIEW_URI = '/api/industry/projects/overview';
    private const string JOB_MATCHES_TABLE_PATTERN = '/industry_project_job_matches/';
    private const string BOM_LINE_MARKS_TABLE_PATTERN = '/industry_project_bom_line_marks/';
    private const string OWNER_STRUCTURE_CONFIGURATIONS_PATTERN = '/FROM industry_structure_configs \\w+ WHERE .* ORDER BY \\w+\\.is_default DESC/';
    private const string SALES_TABLE_PATTERN = '/FROM industry_projects \\w+ LEFT JOIN industry_project_sales /';
    private const string CONTRIBUTIONS_TABLE_PATTERN = '/FROM industry_projects \\w+ LEFT JOIN industry_project_contributions /';
    private const string PURCHASES_TABLE_PATTERN = '/LEFT JOIN industry_project_purchases /';
    private const int EXTRA_PROJECTS = 3;
    private const int EXTRA_JOB_LINES_PER_PROJECT = 40;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 60_000;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $reader = $this->createStub(CharacterLocationReader::class);
        $reader->method('read')->willReturn(null);
        self::getContainer()->set(CharacterLocationReader::class, $reader);
        $this->addJobLine($this->hecateBatch, 11478, 'R.A.M.- Starship Tech', 'component', 3, 300, 10, 20, self::ISHTAR_TYPE_ID);
        $this->addExtraProjectsOwnedWithAcceptedMember();
    }

    public function testOverviewSqlCountDoesNotGrowWhenEveryProjectGainsJobLines(): void
    {
        $queriesWithFewJobLines = $this->overviewQueries();

        $this->addJobLinesToEveryProject();
        $queriesWithManyJobLines = $this->overviewQueries();

        self::assertSame(count($queriesWithFewJobLines), count($queriesWithManyJobLines));
    }

    public function testOverviewLoadsJobMatchesAndBomLineMarksOncePerCollectionWhateverTheJobLineCount(): void
    {
        $this->addJobLinesToEveryProject();

        $queries = $this->overviewQueries();

        self::assertCount(1, $this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::BOM_LINE_MARKS_TABLE_PATTERN));
    }

    #[Group('issue-1983')]
    public function testOverviewReadsTheStructureConfigurationsOfTheOwnerOnceWhateverItsProjectCount(): void
    {
        $queries = $this->overviewQueries();

        self::assertCount(1, $this->queriesMatching($queries, self::OWNER_STRUCTURE_CONFIGURATIONS_PATTERN));
    }

    #[Group('issue-1983')]
    public function testOverviewLoadsTheSalesContributionsAndPurchasesOncePerCollectionWhateverTheProjectCount(): void
    {
        $queries = $this->overviewQueries();

        self::assertCount(1, $this->queriesMatching($queries, self::SALES_TABLE_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::CONTRIBUTIONS_TABLE_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::PURCHASES_TABLE_PATTERN));
    }

    private function addExtraProjectsOwnedWithAcceptedMember(): void
    {
        for ($index = 0; $index < self::EXTRA_PROJECTS; ++$index) {
            $project = $this->persistProject('Extra batch '.$index);
            $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $this->addMembership($project, $this->member, ParticipantRole::Member, ParticipantStatus::Accepted);
            $this->addMaterialLine($project, 34, 'Tritanium', 10_000 + $index, 4.0);
            $this->addJobLine($project, 11478, 'R.A.M.- Starship Tech', 'component', 3 + $index, 300, 10, 20, self::ISHTAR_TYPE_ID);
        }
        $this->em->flush();
    }

    private function addJobLinesToEveryProject(): void
    {
        $this->em->clear();
        foreach ($this->em->getRepository(IndustryProject::class)->findAll() as $projectIndex => $project) {
            for ($lineIndex = 0; $lineIndex < self::EXTRA_JOB_LINES_PER_PROJECT; ++$lineIndex) {
                $typeId = self::FIRST_EXTRA_JOB_TYPE_ID + $projectIndex * 100 + $lineIndex;
                $this->addJobLine($project, $typeId, 'Component '.$typeId, 'component', 2 + $lineIndex % 5, 20 + $lineIndex, 10, 20, self::ISHTAR_TYPE_ID);
            }
        }
        $this->em->flush();
    }

    private function overviewQueries(): array
    {
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', self::OVERVIEW_URI));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
