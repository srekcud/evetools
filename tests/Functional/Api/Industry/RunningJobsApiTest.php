<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Tests\Functional\Api\Industry\Project\BuildsIshtarGroupProject;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2061')]
final class RunningJobsApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string ENDPOINT = '/api/industry/running-jobs';
    private const int LATER_JOB_ID = 7_061_001;
    private const int SOONER_JOB_ID = 7_061_002;
    private const int ENDED_JOB_ID = 7_061_003;
    private const int OUTSIDER_JOB_ID = 7_061_004;
    private const int MASS_PRODUCTION_LEVEL = 4;
    private const int EXTRA_PROJECTS = 6;
    private const int QUERIES_NOT_DEPENDING_ON_PROJECTS = 12;
    private const string PROJECT_LINK_PATTERN = '/FROM industry_project_job_matches/';
    private const string UNREAD_TABLES_PATTERN = '/industry_stockpile_targets|cached_assets|industry_project_contributions|industry_project_sales|industry_project_bom_line_marks/';

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $this->em->persist((new CachedCharacterSkill())
            ->setCharacter($this->owner->getMainCharacter())
            ->setSkillId(CachedCharacterSkill::SKILL_MASS_PRODUCTION)
            ->setLevel(self::MASS_PRODUCTION_LEVEL));
        $this->installJob($this->owner, self::LATER_JOB_ID, '+5 days');
        $this->installJob($this->owner, self::SOONER_JOB_ID, '+2 hours');
        $this->installJob($this->owner, self::ENDED_JOB_ID, '-10 minutes');
        $this->installJob($this->outsider, self::OUTSIDER_JOB_ID, '+3 days');
        $this->ishtarJobLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::SOONER_JOB_ID)->setRuns(self::ISHTAR_RUNS));
        $this->ishtarJobLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(self::OUTSIDER_JOB_ID)->setRuns(self::ISHTAR_RUNS));
        $this->em->flush();
    }

    public function testTheTimelineListsTheRunningJobsOfTheUserEndingFirstWithTheirVisibleProject(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT);

        self::assertResponseStatusCodeSame(200);
        $timeline = $this->responseJson()['timeline'];
        self::assertSame([self::SOONER_JOB_ID, self::LATER_JOB_ID], array_column($timeline, 'jobId'));
        self::assertSame('Aria Solberg', $timeline[0]['characterName']);
        self::assertSame(['id' => $this->ishtarBatch->getId()->toRfc4122(), 'name' => 'Ishtar batch'], $timeline[0]['project']);
        self::assertNull($timeline[1]['project']);
    }

    public function testEachCharacterCarriesItsUsedAndMaximumSlotsAndNeverAZeroForUnknownSkills(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT);

        $character = $this->responseJson()['characters'][0];
        self::assertSame('Aria Solberg', $character['characterName']);
        self::assertFalse($character['skillsUnknown']);
        self::assertSame(['used' => 2, 'max' => 1 + self::MASS_PRODUCTION_LEVEL], $character['slots']['manufacturing']);
        self::assertSame(['used' => 0, 'max' => 1], $character['slots']['reaction']);

        $this->actAs($this->outsider);
        $this->request('GET', self::ENDPOINT);

        $outsiderCharacter = $this->responseJson()['characters'][0];
        self::assertTrue($outsiderCharacter['skillsUnknown']);
        self::assertSame(['used' => 1, 'max' => null], $outsiderCharacter['slots']['manufacturing']);
    }

    public function testTheLightReadCarriesNeitherPlansNorFreeSlotSuggestionsNorStock(): void
    {
        $this->actAs($this->owner);
        $this->request('GET', self::ENDPOINT);

        $body = $this->responseJson();
        self::assertSame(['characters', 'timeline'], array_keys($body));
        self::assertArrayNotHasKey('freeSlots', $body['characters'][0]);
        self::assertArrayNotHasKey('jobs', $body['characters'][0]);
    }

    public function testAnOutsiderNeverSeesTheProjectOfAJobMatchedToAProjectHeCannotSee(): void
    {
        $this->actAs($this->outsider);
        $this->request('GET', self::ENDPOINT);

        $content = (string) $this->client->getResponse()->getContent();
        self::assertSame([self::OUTSIDER_JOB_ID], array_column($this->responseJson()['timeline'], 'jobId'));
        self::assertNull($this->responseJson()['timeline'][0]['project']);
        self::assertStringNotContainsString('Ishtar batch', $content);
    }

    public function testTheQueryCountDoesNotGrowWithTheProjectsNorTheirLinesAndReadsNoPlanNorStock(): void
    {
        for ($index = 0; $index < self::EXTRA_PROJECTS; ++$index) {
            $project = $this->persistProject('Extra batch '.$index);
            $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $this->addJobLine($project, 999_061_000 + $index, 'Component '.$index, 'component', 2, 20, 10, 20, null);
        }
        $this->em->flush();
        $this->em->clear();
        $this->actAs($this->owner);

        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', self::ENDPOINT));

        self::assertResponseStatusCodeSame(200);
        self::assertSame([], $this->queriesMatching($queries, self::UNREAD_TABLES_PATTERN));
        self::assertCount(1, $this->queriesMatching($queries, self::PROJECT_LINK_PATTERN));
        self::assertLessThanOrEqual(self::QUERIES_NOT_DEPENDING_ON_PROJECTS, \count($queries));
    }

    private function installJob(User $pilot, int $esiJobId, string $endsAt): void
    {
        $this->em->persist(
            (new CachedIndustryJob())
                ->setCharacter($pilot->getMainCharacter())
                ->setJobId($esiJobId)
                ->setActivityId(1)
                ->setBlueprintTypeId(self::ISHTAR_TYPE_ID)
                ->setProductTypeId(self::ISHTAR_TYPE_ID)
                ->setRuns(self::ISHTAR_RUNS)
                ->setCost(1_000_000.0)
                ->setStatus('active')
                ->setStartDate(new \DateTimeImmutable('-1 hour'))
                ->setEndDate(new \DateTimeImmutable($endsAt))
                ->setCachedAt(new \DateTimeImmutable()),
        );
    }
}
