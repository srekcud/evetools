<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Industry\Project;

use App\Entity\CachedCharacterSkill;
use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectLineReservation;
use App\Entity\IndustryProjectParticipant;
use App\Entity\User;
use App\Enum\ParticipantStatus;
use App\Industry\Domain\CharacterSkills;
use App\Repository\CachedCharacterSkillRepository;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\IndustryProjectLineReservationRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Service\Industry\Project\DoctrineChainSkillHolders;
use App\Service\Industry\Project\ProjectChainNode;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

#[CoversClass(DoctrineChainSkillHolders::class)]
#[AllowMockObjectsWithoutExpectations]
#[Group('issue-1753')]
final class DoctrineChainSkillHoldersTest extends TestCase
{
    private const int ADVANCED_INDUSTRY = 3380;
    private const int FIRST_JOB_ID = 9001;

    private IndustryProject $project;
    private Character $installer;
    private Character $reserver;
    private Character $candidate;
    private Character $neverSynchronised;
    private IndustryProjectBomLine $line;

    protected function setUp(): void
    {
        $this->project = (new IndustryProject())->setOwner(new User());
        $this->installer = (new Character())->setName('installer');
        $this->reserver = (new Character())->setName('reserver');
        $this->candidate = (new Character())->setName('candidate');
        $this->neverSynchronised = (new Character())->setName('never');
        $this->line = new IndustryProjectBomLine();
        (new \ReflectionProperty(IndustryProjectBomLine::class, 'id'))->setValue($this->line, Uuid::v7());
    }

    public function testCharacterThatInstalledALinkedJobIsAssignedToTheStep(): void
    {
        $assigned = $this->holders()->assignedTo($this->project, [$this->nodeWithJob('node-a', self::FIRST_JOB_ID)]);

        self::assertEquals(['node-a' => [CharacterSkills::synchronised([self::ADVANCED_INDUSTRY => 4])]], $assigned);
    }

    public function testUserHoldingAReservationOnTheLineAssignsAllTheirCharactersToTheStep(): void
    {
        $assigned = $this->holders()->assignedTo($this->project, [$this->nodeWithJob($this->line->getId()->toRfc4122())]);

        self::assertEquals(
            [$this->line->getId()->toRfc4122() => [CharacterSkills::synchronised([self::ADVANCED_INDUSTRY => 2]), CharacterSkills::neverSynchronised()]],
            $assigned,
        );
    }

    public function testStepWithoutJobNorReservationHasNoAssignedCharacter(): void
    {
        self::assertSame([], $this->holders()->assignedTo($this->project, [$this->nodeWithJob('node-lonely')]));
    }

    public function testCandidatesAreTheCharactersOfTheAcceptedParticipants(): void
    {
        $candidates = $this->holders()->candidatesOf($this->project);

        self::assertEquals([CharacterSkills::synchronised([self::ADVANCED_INDUSTRY => 5]), CharacterSkills::neverSynchronised()], $candidates);
    }

    private function holders(): DoctrineChainSkillHolders
    {
        $jobs = $this->createStub(CachedIndustryJobRepository::class);
        $jobs->method('findByJobIds')->willReturnCallback(
            fn (array $jobIds): array => array_intersect_key(
                [self::FIRST_JOB_ID => (new CachedIndustryJob())->setCharacter($this->installer)],
                array_flip($jobIds),
            ),
        );

        $reserverUser = (new User())->addCharacter($this->reserver)->addCharacter($this->neverSynchronised);
        $reservation = new IndustryProjectLineReservation(
            $this->line,
            (new IndustryProjectParticipant())->setUser($reserverUser)->setStatus(ParticipantStatus::Accepted),
            1,
        );
        $reservations = $this->createStub(IndustryProjectLineReservationRepository::class);
        $reservations->method('findByProject')->willReturn([$reservation]);

        $candidateUser = (new User())->addCharacter($this->candidate)->addCharacter($this->neverSynchronised);
        $participants = $this->createStub(IndustryProjectParticipantRepository::class);
        $participants->method('findAcceptedGroupedByProject')->willReturn([
            $this->project->getId()->toRfc4122() => [(new IndustryProjectParticipant())->setUser($candidateUser)->setStatus(ParticipantStatus::Accepted)],
        ]);

        $skills = $this->createStub(CachedCharacterSkillRepository::class);
        $skills->method('findAllSkillsForCharacter')->willReturnCallback(
            fn (Character $character): array => match ($character->getName()) {
                'installer' => [self::ADVANCED_INDUSTRY => (new CachedCharacterSkill())->setSkillId(self::ADVANCED_INDUSTRY)->setLevel(4)],
                'reserver' => [self::ADVANCED_INDUSTRY => (new CachedCharacterSkill())->setSkillId(self::ADVANCED_INDUSTRY)->setLevel(2)],
                'candidate' => [self::ADVANCED_INDUSTRY => (new CachedCharacterSkill())->setSkillId(self::ADVANCED_INDUSTRY)->setLevel(5)],
                default => [],
            },
        );

        return new DoctrineChainSkillHolders($jobs, $reservations, $participants, $skills);
    }

    private function nodeWithJob(string $id, ?int $esiJobId = null): ProjectChainNode
    {
        $jobs = null === $esiJobId ? [] : [['esiJobId' => $esiJobId, 'status' => 'active', 'runs' => 1, 'characterName' => null, 'endDate' => null, 'cost' => null, 'facilityName' => null]];

        return new ProjectChainNode($id, 'component', null, 1, null, 'manufacturing', 1, null, null, null, null, 'todo', 'none', null, [], $jobs, [], null, null, null, null);
    }
}
