<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLineMark;
use App\Entity\IndustryProjectJobMatch;
use App\Enum\BomLineMarkState;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\Industry\Project\CachedProjectPriceAlertReader;
use App\Service\Industry\Project\ProjectPriceAlertReader;
use App\Service\JitaMarketService;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\ClockInterface;

#[Group('issue-1851')]
final class PlacedActionsQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string JOB_MATCHES_TABLE_PATTERN = '/industry_project_job_matches/';
    private const string MARKS_TABLE_PATTERN = '/industry_project_bom_line_marks/';
    private const int EXTRA_PROJECTS = 3;
    private const int JOB_LINES_ADDED_PER_PROJECT = 10;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 999_851_000;

    private int $nextEsiJobId = 718_510_001;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        self::getContainer()->set(JitaMarketService::class, $this->createStub(JitaMarketService::class));
        self::getContainer()->set(CachedProjectPriceAlertReader::class, new CachedProjectPriceAlertReader(
            self::getContainer()->get(ProjectPriceAlertReader::class),
            new ArrayAdapter(),
            self::getContainer()->get(ClockInterface::class),
        ));
        for ($index = 0; $index < self::EXTRA_PROJECTS; ++$index) {
            $project = $this->persistProject('Extra batch '.$index);
            $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $this->addJobLine($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 3, 3, 4, 8, null);
        }
        $this->em->flush();
    }

    public static function placedActionReads(): iterable
    {
        yield 'every project of the pilot' => [false];
        yield 'one project' => [true];
    }

    #[DataProvider('placedActionReads')]
    public function testLinkedJobsAndMarksAreReadOnceWhateverTheNumberOfLines(bool $oneProject): void
    {
        $this->addMarkedAndLinkedJobLinesToEveryProject();
        $uri = $oneProject ? $this->projectUri($this->ishtarBatch).'/place-actions' : '/api/industry/place-actions';

        $queries = $this->queriesOf($uri);

        self::assertSame(
            [1, 1],
            [
                \count($this->queriesMatching($queries, self::JOB_MATCHES_TABLE_PATTERN)),
                \count($this->queriesMatching($queries, self::MARKS_TABLE_PATTERN)),
            ],
        );
    }

    private function addMarkedAndLinkedJobLinesToEveryProject(): void
    {
        $this->em->clear();
        foreach ($this->em->getRepository(IndustryProject::class)->findAll() as $projectIndex => $project) {
            for ($lineIndex = 0; $lineIndex < self::JOB_LINES_ADDED_PER_PROJECT; ++$lineIndex) {
                $typeId = self::FIRST_EXTRA_JOB_TYPE_ID + $projectIndex * 100 + $lineIndex;
                $line = $this->addJobLine($project, $typeId, 'Component '.$typeId, 'component', 4, 40, 10, 20, self::ISHTAR_TYPE_ID);
                $line->setMark((new IndustryProjectBomLineMark(BomLineMarkState::Launched, 2, new \DateTimeImmutable(self::REVIEWED_AT)))->setLine($line));
                $match = (new IndustryProjectJobMatch())->setEsiJobId($this->nextEsiJobId++)->setRuns(1)->setStatus('active')->setManual(true);
                $line->addJobMatch($match);
                $this->em->persist($match);
                $this->em->persist($line->getMark());
            }
        }
        $this->em->flush();
    }

    private function queriesOf(string $uri): array
    {
        $this->em->clear();
        $this->actAs($this->owner);
        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', $uri));
        self::assertResponseStatusCodeSame(200);

        return $queries;
    }
}
