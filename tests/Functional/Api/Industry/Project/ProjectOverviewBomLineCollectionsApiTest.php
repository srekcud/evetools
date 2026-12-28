<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry\Project;

use App\Entity\CachedIndustryJob;
use App\Entity\IndustryProjectBomLineMark;
use App\Entity\IndustryProjectJobMatch;
use App\Enum\BomLineMarkState;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\ESI\CharacterLocationReader;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-1521')]
final class ProjectOverviewBomLineCollectionsApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;

    private const string OVERVIEW_URI = '/api/industry/projects/overview';
    private const string PLACE_ACTIONS_URI = '/api/industry/place-actions';
    private const int MATCHED_JOB_TYPE_ID = 11_540;
    private const int UNMATCHED_JOB_TYPE_ID = 11_542;
    private const int MARKED_JOB_TYPE_ID = 11_541;
    private const int UNMARKED_FIRST_JOB_TYPE_ID = 11_543;
    private const int UNMARKED_SECOND_JOB_TYPE_ID = 11_544;
    private const int UNMARKED_THIRD_JOB_TYPE_ID = 11_545;
    private const int MATCHED_LINE_RUNS = 7;
    private const int UNMATCHED_LINE_RUNS = 3;
    private const int MARKED_LINE_RUNS = 4;
    private const int UNMARKED_LINE_RUNS = 6;
    private const int OWNER_ACTIONS_ON_MATCHED_PROJECT = 1;
    private const int OWNER_ACTIONS_ON_MARKED_PROJECT = 3;
    private const int ESI_JOB_ID = 7_362_901;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        $reader = $this->createStub(CharacterLocationReader::class);
        $reader->method('read')->willReturn(null);
        self::getContainer()->set(CharacterLocationReader::class, $reader);
    }

    public function testAwaitedCountsFollowTheJobMatchOfTheirOwnProjectAndTheDoneMarkOfTheirOwnProject(): void
    {
        $matchedProject = $this->persistProject('Matched batch');
        $this->addMembership($matchedProject, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        $this->addMembership($matchedProject, $this->member, ParticipantRole::Member, ParticipantStatus::Accepted);
        $matchedLine = $this->addJobLine($matchedProject, self::MATCHED_JOB_TYPE_ID, 'Capital Armor Plates', 'component', self::MATCHED_LINE_RUNS, 70, 10, 20, self::ISHTAR_TYPE_ID);
        $unmatchedLine = $this->addJobLine($matchedProject, self::UNMATCHED_JOB_TYPE_ID, 'Capital Drone Bay', 'component', self::UNMATCHED_LINE_RUNS, 30, 10, 20, self::ISHTAR_TYPE_ID);
        $markedProject = $this->persistProject('Marked batch');
        $this->addMembership($markedProject, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
        $this->addMembership($markedProject, $this->member, ParticipantRole::Member, ParticipantStatus::Accepted);
        $markedLine = $this->addJobLine($markedProject, self::MARKED_JOB_TYPE_ID, 'Capital Shield Emitter', 'component', self::MARKED_LINE_RUNS, 40, 8, 16, self::ISHTAR_TYPE_ID);
        $unmarkedFirstLine = $this->addJobLine($markedProject, self::UNMARKED_FIRST_JOB_TYPE_ID, 'Capital Sensor Cluster', 'component', self::UNMARKED_LINE_RUNS, 60, 6, 12, self::ISHTAR_TYPE_ID);
        $unmarkedSecondLine = $this->addJobLine($markedProject, self::UNMARKED_SECOND_JOB_TYPE_ID, 'Capital Cargo Bay', 'component', self::UNMARKED_LINE_RUNS + 1, 84, 6, 12, self::ISHTAR_TYPE_ID);
        $unmarkedThirdLine = $this->addJobLine($markedProject, self::UNMARKED_THIRD_JOB_TYPE_ID, 'Capital Jump Bridge', 'component', self::UNMARKED_LINE_RUNS + 2, 96, 6, 12, self::ISHTAR_TYPE_ID);

        foreach ([$matchedLine, $unmatchedLine, $markedLine, $unmarkedFirstLine, $unmarkedSecondLine, $unmarkedThirdLine] as $line) {
            $this->planJobLineWithSuppliedMaterials($line);
        }

        $jobMatch = (new IndustryProjectJobMatch())->setEsiJobId(self::ESI_JOB_ID)->setRuns(self::MATCHED_LINE_RUNS)->setStatus(CachedIndustryJob::STATUS_ACTIVE)->setCost(1_482_350.25);
        $matchedLine->addJobMatch($jobMatch);
        $mark = new IndustryProjectBomLineMark(BomLineMarkState::Done, self::MARKED_LINE_RUNS, new \DateTimeImmutable('2026-12-20T10:00:00+00:00'));
        $markedLine->setMark($mark);
        $this->em->persist($jobMatch);
        $this->em->persist($mark);
        $this->em->flush();
        $matchedProjectId = $matchedProject->getId()->toRfc4122();
        $markedProjectId = $markedProject->getId()->toRfc4122();

        $this->em->clear();
        $this->actAs($this->owner);
        $this->request('GET', self::PLACE_ACTIONS_URI);
        $expectedCounts = $this->actionCountsByProject();

        $this->em->clear();
        $this->actAs($this->owner);
        $this->request('GET', self::OVERVIEW_URI);

        self::assertResponseStatusCodeSame(200);
        $awaitedCounts = $this->awaitedCountsByProject();
        self::assertSame($expectedCounts[$matchedProjectId], $awaitedCounts[$matchedProjectId]['Aria Solberg']);
        self::assertSame($expectedCounts[$markedProjectId], $awaitedCounts[$markedProjectId]['Aria Solberg']);
        self::assertSame(self::OWNER_ACTIONS_ON_MATCHED_PROJECT, $awaitedCounts[$matchedProjectId]['Aria Solberg']);
        self::assertSame(self::OWNER_ACTIONS_ON_MARKED_PROJECT, $awaitedCounts[$markedProjectId]['Aria Solberg']);
        self::assertNotSame($awaitedCounts[$matchedProjectId]['Aria Solberg'], $awaitedCounts[$markedProjectId]['Aria Solberg']);
    }

    private function actionCountsByProject(): array
    {
        $counts = [];
        foreach ($this->responseJson() as $action) {
            $counts[$action['projectId']] = ($counts[$action['projectId']] ?? 0) + 1;
        }

        return $counts;
    }

    private function awaitedCountsByProject(): array
    {
        $counts = [];
        foreach ($this->responseJson() as $entry) {
            foreach ($entry['awaited'] as $awaited) {
                $counts[$entry['projectId']][$awaited['name']] = $awaited['count'];
            }
        }

        return $counts;
    }
}
