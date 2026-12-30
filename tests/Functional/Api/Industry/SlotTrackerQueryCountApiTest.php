<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\Industry;

use App\Entity\CachedCharacterSkill;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLineMark;
use App\Enum\BomLineMarkState;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Service\JitaMarketService;
use App\Tests\Functional\Api\Industry\Project\BuildsIshtarGroupProject;
use App\Tests\Integration\RecordsSqlQueries;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[Group('issue-2041')]
final class SlotTrackerQueryCountApiTest extends WebTestCase
{
    use BuildsIshtarGroupProject;
    use RecordsSqlQueries;

    private const string MARKS_TABLE_PATTERN = '/industry_project_bom_line_marks/';
    private const int EXTRA_PROJECTS = 3;
    private const int MARKED_LINES_PER_PROJECT = 10;
    private const int FIRST_EXTRA_JOB_TYPE_ID = 999_204_100;

    protected function setUp(): void
    {
        $this->setUpIshtarGroupProject();
        self::getContainer()->set(JitaMarketService::class, $this->createStub(JitaMarketService::class));
        $this->em->persist((new CachedCharacterSkill())
            ->setCharacter($this->owner->getMainCharacter())
            ->setSkillId(CachedCharacterSkill::SKILL_MASS_PRODUCTION)
            ->setLevel(5));
        for ($index = 0; $index < self::EXTRA_PROJECTS; ++$index) {
            $project = $this->persistProject('Extra batch '.$index);
            $this->addMembership($project, $this->owner, ParticipantRole::Owner, ParticipantStatus::Accepted);
            $this->addJobLine($project, self::ISHTAR_TYPE_ID, 'Ishtar', 'final', 3, 3, 4, 8, null);
        }
        $this->em->flush();
    }

    public function testMarksAreReadOncePerProjectWhateverTheNumberOfLines(): void
    {
        $this->addMarkedJobLinesToEveryProject();
        $this->em->clear();
        $this->actAs($this->owner);

        $queries = $this->sqlExecutedDuring(fn () => $this->request('GET', '/api/industry/slots'));

        self::assertResponseStatusCodeSame(200);
        self::assertCount(\count($this->em->getRepository(IndustryProject::class)->findAll()), $this->queriesMatching($queries, self::MARKS_TABLE_PATTERN));
    }

    private function addMarkedJobLinesToEveryProject(): void
    {
        $this->em->clear();
        foreach ($this->em->getRepository(IndustryProject::class)->findAll() as $projectIndex => $project) {
            for ($lineIndex = 0; $lineIndex < self::MARKED_LINES_PER_PROJECT; ++$lineIndex) {
                $typeId = self::FIRST_EXTRA_JOB_TYPE_ID + $projectIndex * 100 + $lineIndex;
                $line = $this->addJobLine($project, $typeId, 'Component '.$typeId, 'component', 4, 40, 10, 20, self::ISHTAR_TYPE_ID);
                $line->setMark((new IndustryProjectBomLineMark(BomLineMarkState::Launched, 2, new \DateTimeImmutable(self::REVIEWED_AT)))->setLine($line));
                $this->em->persist($line->getMark());
            }
        }
        $this->em->flush();
    }
}
