<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\Industry\Project\CachedProjectPriceAlertReader;
use App\Service\Industry\Project\ProjectPriceAlertReader;
use App\Service\JitaMarketService;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\ClockInterface;

#[Group('issue-1571')]
final class IndustryActionsQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string ACTIONS_URI = '/api/industry/actions';
    private const string JOB_MATCHES_TABLE_PATTERN = '/industry_project_job_matches/';
    private const string SALES_TABLE_PATTERN = '/industry_project_sales/';
    private const string CONTRIBUTIONS_TABLE_PATTERN = '/industry_project_contributions/';
    private const int EXTRA_PROJECTS = 3;
    private const int EXTRA_JOB_LINES_PER_PROJECT = 30;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 70_000;
    private const int FIRST_EXTRA_SALE_TYPE_ID = 80_000;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        self::getContainer()->set(JitaMarketService::class, $this->createStub(JitaMarketService::class));
        self::getContainer()->set(CachedProjectPriceAlertReader::class, new CachedProjectPriceAlertReader(
            self::getContainer()->get(ProjectPriceAlertReader::class),
            new ArrayAdapter(),
            self::getContainer()->get(ClockInterface::class),
        ));
        $this->addExtraProjectsOwnedWithSales();
    }

    public function testQueryCountDoesNotGrowWhenEveryProjectGainsJobLines(): void
    {
        $queriesWithFewJobLines = $this->actionsQueries();

        $this->addJobLinesToEveryProject();
        $queriesWithManyJobLines = $this->actionsQueries();

        self::assertSame(count($queriesWithFewJobLines), count($queriesWithManyJobLines));
    }

    public function testJobMatchesAreReadOnceForAllTheProjectsWhateverTheJobLineCount(): void
    {
        $this->addJobLinesToEveryProject();

        $queries = $this->actionsQueries();

        self::assertCount(1, $this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN));
    }

    public function testSalesAndContributionsAreReadOnceForAllTheProjectsWhenThePriceAlertsAreCached(): void
    {
        $this->actionsQueries();

        $queries = $this->actionsQueries();

        self::assertSame(
            [1, 1],
            [
                count($this->queriesMatching($queries, self::SALES_TABLE_PATTERN)),
                count($this->queriesMatching($queries, self::CONTRIBUTIONS_TABLE_PATTERN)),
            ],
        );
    }

    private function addExtraProjectsOwnedWithSales(): void
    {
        for ($index = 0; $index < self::EXTRA_PROJECTS; ++$index) {
            $project = $this->persistProject('Extra batch '.$index);
            $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $this->addMaterialLine($project, 34, 'Tritanium', 10_000 + $index, 4.0);
            $this->addJobLine($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 3 + $index, 3 + $index, 4, 8, null);
            $this->addSale($project, self::FIRST_EXTRA_SALE_TYPE_ID + $index, 'Extra product '.$index, 1, 1_000_000.0, 'Jita IV - Moon 4', '2026-11-02T10:00:00+00:00');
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

    /**
     * @return list<string>
     */
    private function actionsQueries(): array
    {
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', self::ACTIONS_URI));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
