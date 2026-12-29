<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\MatchJobsResultResource;
use App\ApiResource\Industry\ProjectJobMatchResource;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\IndustryProject;
use App\Entity\IndustryProjectBomLine;
use App\Entity\IndustryProjectJobMatch;
use App\Entity\IndustryProjectParticipant;
use App\Entity\ProjectLifecycle;
use App\Entity\User;
use App\Enum\ParticipantRole;
use App\Enum\ParticipantStatus;
use App\Enum\ProjectStatus;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Repository\CharacterRepository;
use App\Repository\IndustryProjectParticipantRepository;
use App\Repository\IndustryProjectRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\Industry\IndustryJobMatcher;
use App\Service\Industry\LineMatchFailure;
use App\Service\Industry\Project\DerivedContributionService;
use App\Service\Industry\Project\ProjectAccessChecker;
use App\Service\Industry\Project\ProjectJobActivityRecorder;
use App\Service\Sync\CharacterSyncFailure;
use App\Service\Sync\CharacterSyncIsolation;
use App\Service\Sync\IndustryJobSyncService;
use App\State\Processor\Industry\MatchJobsProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(MatchJobsProcessor::class)]
#[CoversClass(CharacterSyncFailure::class)]
#[Group('issue-197')]
#[Group('issue-362')]
#[Group('issue-363')]
final class MatchJobsProcessorTest extends TestCase
{
    private const string PROJECT_ID = '0196f6a2-7c1e-7d3a-9b40-197000000001';
    private const string PILOT_ONE = 'Pilot One';
    private const string PILOT_TWO = 'Pilot Two';
    private const string PILOT_THREE = 'Pilot Three';
    private const int PILOT_ONE_ID = 2_112_000_001;
    private const int PILOT_TWO_ID = 2_112_000_002;
    private const int PILOT_THREE_ID = 2_112_000_003;

    private User $user;
    private Character $pilotTwo;
    private Character $pilotThree;
    private IndustryProject $project;
    private BufferingLogger $logger;
    private ?User $authenticatedUser;
    private ?IndustryProject $foundProject;
    private User $admin;

    private array $syncFailuresByCharacterName = [];

    private array $syncedCharacterNames = [];

    private int $matchOpenProjectsCalls = 0;

    private string $projectIdInUrl = self::PROJECT_ID;

    private int $projectLookups = 0;

    private array $refreshedLines = [];

    private array $recordedProjects = [];

    private array $lineMatchFailures = [];

    private array $refreshFailuresByTypeId = [];

    private int $isolatedRuns = 0;

    private int $managerResets = 0;

    private array $charactersMissingAtReload = [];

    private array $openProjectsOfUser = [];

    private array $projectsPassedToMatching = [];

    private array $otherProjectLineFailures = [];

    protected function setUp(): void
    {
        $this->user = new User();
        $this->addCharacterWithToken(self::PILOT_ONE, self::PILOT_ONE_ID);
        $this->pilotTwo = $this->addCharacterWithToken(self::PILOT_TWO, self::PILOT_TWO_ID);
        $this->pilotThree = $this->addCharacterWithToken(self::PILOT_THREE, self::PILOT_THREE_ID);
        $this->project = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        (new \ReflectionProperty(IndustryProject::class, 'id'))->setValue($this->project, Uuid::fromString(self::PROJECT_ID));
        $this->admin = new User();
        $this->project->addMember((new IndustryProjectParticipant())->setUser($this->admin)->setRole(ParticipantRole::Admin)->setStatus(ParticipantStatus::Accepted));
        $this->logger = new BufferingLogger();
        $this->authenticatedUser = $this->user;
        $this->foundProject = $this->project;
    }

    protected function tearDown(): void
    {
        $this->logger->cleanLogs();
    }

    public static function provideSingleCharacterSyncFailure(): iterable
    {
        yield 'E1 forbidden' => [
            new EsiApiException('Forbidden for Pilot Two', 403),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_error', 'statusCode' => 403],
        ];
        yield 'E2 maintenance' => [
            new EsiApiException('Service unavailable for Pilot Two', 503),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 503],
        ];
        yield 'E3 error limit' => [
            new EsiApiException('Error limited for Pilot Two', 420),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_rate_limited', 'statusCode' => 420],
        ];
        yield 'E4 rate limit' => [
            new EsiApiException('Too many requests for Pilot Two', 429),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_rate_limited', 'statusCode' => 429],
        ];
        yield 'E5 server error' => [
            new EsiApiException('Internal server error for Pilot Two', 500),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 500],
        ];
        yield 'E6 network error' => [
            new EsiApiException('Network error for Pilot Two', 0),
            ['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 0],
        ];
        yield 'E7 revoked authorization' => [
            new EveAuthRequiredException((string) self::PILOT_TWO_ID),
            ['characterName' => self::PILOT_TWO, 'reason' => 'authentication_required', 'statusCode' => null],
        ];
        yield 'E8 unexpected value' => [
            new \UnexpectedValueException('ESI returned no corporation for Pilot Two'),
            ['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null],
        ];
    }

    #[DataProvider('provideSingleCharacterSyncFailure')]
    public function testNamesTheCharacterWhoseJobSyncFailedWithItsReason(\Throwable $failure, array $expectedFailure): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_TWO] = $failure;

        $result = $this->matchJobs();

        $this->assertSame(2, $result->syncedCharacters);
        $this->assertSame([$expectedFailure], $result->failedCharacters);
        $this->assertSame(1, $this->matchOpenProjectsCalls);
    }

    public function testLogsAnEsiMaintenanceAsAWarningWithTheStatusCode(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_TWO] = new EsiApiException('Service unavailable for Pilot Two', 503);

        $this->matchJobs();

        $this->assertSame(
            [['warning', ['characterName' => self::PILOT_TWO, 'error' => 'Service unavailable for Pilot Two', 'statusCode' => 503]]],
            $this->loggedLevelsAndContexts(),
        );
    }

    public function testLogsAFailureOtherThanEsiAsAWarningWithoutStatusCode(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_THREE] = new EveAuthRequiredException((string) self::PILOT_THREE_ID, 'Grant revoked for Pilot Three');

        $this->matchJobs();

        $this->assertSame(
            [['warning', ['characterName' => self::PILOT_THREE, 'error' => 'Grant revoked for Pilot Three']]],
            $this->loggedLevelsAndContexts(),
        );
    }

    public function testDoesNotSyncNorCountNorLogACharacterWithoutToken(): void
    {
        $this->pilotTwo->setEveToken(null);

        $result = $this->matchJobs();

        $this->assertSame(2, $result->syncedCharacters);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'missing_token', 'statusCode' => null]],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE, self::PILOT_THREE], $this->syncedCharacterNames);
        $this->assertSame([], $this->loggedLevelsAndContexts());
    }

    public function testMatchesTheCachedJobsOnceAndNamesEveryCharacterInOrderWhenAllSyncsFail(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_ONE] = new EsiApiException('Service unavailable for Pilot One', 503);
        $this->syncFailuresByCharacterName[self::PILOT_TWO] = new EsiApiException('Unauthorized for Pilot Two', 401);
        $this->pilotThree->setEveToken(null);

        $result = $this->matchJobs();

        $this->assertSame(0, $result->syncedCharacters);
        $this->assertSame(
            [
                ['characterName' => self::PILOT_ONE, 'reason' => 'esi_unavailable', 'statusCode' => 503],
                ['characterName' => self::PILOT_TWO, 'reason' => 'esi_error', 'statusCode' => 401],
                ['characterName' => self::PILOT_THREE, 'reason' => 'missing_token', 'statusCode' => null],
            ],
            $result->failedCharacters,
        );
        $this->assertSame(1, $this->matchOpenProjectsCalls);
        $this->assertSame(
            [
                ['warning', ['characterName' => self::PILOT_ONE, 'error' => 'Service unavailable for Pilot One', 'statusCode' => 503]],
                ['warning', ['characterName' => self::PILOT_TWO, 'error' => 'Unauthorized for Pilot Two', 'statusCode' => 401]],
            ],
            $this->loggedLevelsAndContexts(),
        );
    }

    public function testNamesFailedCharactersInTheOrderOfTheUserCharacters(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_THREE] = new EsiApiException('Too many requests for Pilot Three', 429);
        $this->syncFailuresByCharacterName[self::PILOT_ONE] = new \RuntimeException('Database lost for Pilot One');

        $result = $this->matchJobs();

        $this->assertSame(1, $result->syncedCharacters);
        $this->assertSame(
            [
                ['characterName' => self::PILOT_ONE, 'reason' => 'sync_failed', 'statusCode' => null],
                ['characterName' => self::PILOT_THREE, 'reason' => 'esi_rate_limited', 'statusCode' => 429],
            ],
            $result->failedCharacters,
        );
    }

    public function testCountsEveryCharacterAndNamesNoneWhenAllSyncsSucceed(): void
    {
        $result = $this->matchJobs();

        $this->assertSame(3, $result->syncedCharacters);
        $this->assertSame([], $result->failedCharacters);
        $this->assertSame([self::PILOT_ONE, self::PILOT_TWO, self::PILOT_THREE], $this->syncedCharacterNames);
        $this->assertSame(1, $this->matchOpenProjectsCalls);
    }

    #[Group('issue-321')]
    public function testTheJobsOfTheProjectAreRecordedOnceAfterTheyAreMatched(): void
    {
        $this->matchJobs();

        self::assertSame([[$this->project, 1]], $this->recordedProjects);
    }

    #[Group('issue-321')]
    #[Group('issue-1200')]
    public function testTheJobsAreNotRecordedWhenTheAccessCheckRefusesTheMatch(): void
    {
        $this->authenticatedUser = new User();

        $this->outcomeOfMatchJobs();

        self::assertSame([], $this->recordedProjects);
    }

    public function testAnswersWithoutWarningField(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_TWO] = new EsiApiException('Service unavailable for Pilot Two', 503);

        $result = $this->matchJobs();

        $this->assertSame(
            ['jobMatches', 'jobsCost', 'syncedCharacters', 'failedCharacters', 'failedLines'],
            array_keys(get_object_vars($result)),
        );
    }

    #[Group('issue-1200')]
    public function testAnAcceptedAdminWhoIsNotTheOwnerSyncsOnlyHisOwnCharactersThenMatchesTheProject(): void
    {
        $this->authenticatedUser = $this->admin;
        $this->admin->addCharacter($this->characterWithToken('Admin Pilot', 2_112_000_901));

        self::assertSame(
            ['matched', 1, ['Admin Pilot']],
            [$this->outcomeOfMatchJobs(), $this->matchOpenProjectsCalls, $this->syncedCharacterNames],
        );
    }

    #[Group('issue-1200')]
    public function testAnAcceptedMemberSyncsNoneOfTheCharactersOfTheOwner(): void
    {
        $this->authenticatedUser = $this->admin;
        $this->admin->addCharacter($this->characterWithToken('Admin Pilot', 2_112_000_901));

        $this->outcomeOfMatchJobs();

        self::assertNotContains(self::PILOT_ONE, $this->syncedCharacterNames);
    }

    #[Group('issue-1200')]
    public function testAUserWithoutAccessIsDeniedWithoutSyncingNorMatching(): void
    {
        $this->authenticatedUser = new User();

        self::assertSame(
            ['403 You do not have access to this project', 0, [], []],
            [$this->outcomeOfMatchJobs(), $this->matchOpenProjectsCalls, $this->syncedCharacterNames, $this->refreshedLines],
        );
    }

    #[Group('issue-1200')]
    public function testAPendingParticipantIsDeniedWithoutSyncingNorMatching(): void
    {
        $pending = new User();
        $this->project->addMember((new IndustryProjectParticipant())->setUser($pending)->setRole(ParticipantRole::Member)->setStatus(ParticipantStatus::Pending));
        $this->authenticatedUser = $pending;

        self::assertSame(
            ['403 You do not have access to this project', 0, []],
            [$this->outcomeOfMatchJobs(), $this->matchOpenProjectsCalls, $this->syncedCharacterNames],
        );
    }

    public function testRejectsAnUnknownProjectWith404(): void
    {
        $this->foundProject = null;

        $rejection = $this->rejectionOfMatchJobs();

        $this->assertInstanceOf(NotFoundHttpException::class, $rejection);
        $this->assertSame(404, $rejection->getStatusCode());
        $this->assertSame(0, $this->matchOpenProjectsCalls);
        $this->assertSame([], $this->syncedCharacterNames);
    }

    #[Group('issue-200')]
    public function testProjectIdThatIsNotAUuidIsNotFoundWithoutReadingTheProjectsNorSyncing(): void
    {
        $this->projectIdInUrl = 'abc';

        self::assertSame(
            ['404 Project not found', 0, [], 0],
            [$this->outcomeOfMatchJobs(), $this->projectLookups, $this->syncedCharacterNames, $this->matchOpenProjectsCalls],
        );
    }

    #[Group('issue-200')]
    public function testUnknownValidProjectUuidIsNotFoundAfterOneProjectLookup(): void
    {
        $this->projectIdInUrl = '0192f0c4-7b1e-7a3c-9d2e-2000000000ff';
        $this->foundProject = null;

        self::assertSame(['404 Project not found', 1], [$this->outcomeOfMatchJobs(), $this->projectLookups]);
    }

    public function testRejectsAnonymousWith401(): void
    {
        $this->authenticatedUser = null;

        $rejection = $this->rejectionOfMatchJobs();

        $this->assertInstanceOf(UnauthorizedHttpException::class, $rejection);
        $this->assertSame(401, $rejection->getStatusCode());
        $this->assertSame(0, $this->matchOpenProjectsCalls);
        $this->assertSame([], $this->syncedCharacterNames);
    }

    public function testListsTheJobMatchesOfTheProjectLinesWithTheirJobsCost(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $ramLine = (new IndustryProjectBomLine())->setTypeId(11478)->setTypeName('R.A.M.- Starship Tech')->setRequiredQuantity(400)->setIsJob(true)->setJobGroup('component')->setActivityType('manufacturing')->setRuns(4);
        $this->project->addBomItem($ishtarLine);
        $this->project->addBomItem($ramLine);
        $ishtarLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(7_362_501)->setRuns(5)->setStatus('active')->setCost(1_482_350.25));
        $ramLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(7_362_502)->setRuns(4)->setStatus('delivered')->setCost(86_250.5));

        $result = $this->matchJobs();

        self::assertContainsOnlyInstancesOf(ProjectJobMatchResource::class, $result->jobMatches);
        self::assertSame(
            [[7_362_501, 5, $ishtarLine->getId()->toRfc4122()], [7_362_502, 4, $ramLine->getId()->toRfc4122()]],
            array_map(static fn (ProjectJobMatchResource $match): array => [$match->esiJobId, $match->runs, $match->bomLineId], $result->jobMatches),
        );
        self::assertSame(1_568_600.75, $result->jobsCost);
        self::assertSame([[$ishtarLine->getId()->toRfc4122(), 1], [$ramLine->getId()->toRfc4122(), 1]], $this->refreshedLines);
    }

    #[Group('issue-798')]
    public function testSynchronisesEachCharacterWithATokenInsideItsOwnIsolation(): void
    {
        $this->pilotTwo->setEveToken(null);

        $this->matchJobs();

        $this->assertSame(2, $this->isolatedRuns);
    }

    #[Group('issue-798')]
    public function testResetsTheManagerOfAFailedCharacterThenSyncsTheNextOnesAndAnswersWithoutError(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_TWO] = new \RuntimeException('duplicate key value violates unique constraint');

        $result = $this->matchJobs();

        $this->assertSame(
            [1, [self::PILOT_ONE, self::PILOT_TWO, self::PILOT_THREE], 2, [['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null]]],
            [$this->managerResets, $this->syncedCharacterNames, $result->syncedCharacters, $result->failedCharacters],
        );
        $this->assertSame(1, $this->matchOpenProjectsCalls);
    }

    #[Group('issue-798')]
    public function testReadsTheProjectAgainWhenACharacterFailedSoThatTheMatchingUsesAManagedProject(): void
    {
        $this->syncFailuresByCharacterName[self::PILOT_ONE] = new \RuntimeException('connection reset');

        $this->matchJobs();

        $this->assertSame(2, $this->projectLookups);
        $this->assertSame([[$this->project, 1]], $this->recordedProjects);
    }

    #[Group('issue-798')]
    public function testReadsTheProjectOnlyOnceWhenNoCharacterFailed(): void
    {
        $this->matchJobs();

        $this->assertSame([1, 0], [$this->projectLookups, $this->managerResets]);
    }

    #[Group('issue-798')]
    public function testTreatsACharacterMissingAtReloadAsAFailedSyncOfThatCharacter(): void
    {
        $this->charactersMissingAtReload[] = self::PILOT_TWO_ID;

        $result = $this->matchJobs();

        $this->assertSame(
            [[self::PILOT_ONE, self::PILOT_THREE], [['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null]]],
            [$this->syncedCharacterNames, $result->failedCharacters],
        );
    }

    #[Group('issue-798')]
    public function testListsTheLinesTheMatcherCouldNotMatch(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $this->project->addBomItem($ishtarLine);
        $this->lineMatchFailures = [LineMatchFailure::producerMissingFromSde($ishtarLine), LineMatchFailure::noRuns($ishtarLine)];

        $result = $this->matchJobs();

        $this->assertSame(
            [
                ['typeId' => 12005, 'typeName' => 'Ishtar', 'reason' => 'producer_missing_from_sde'],
                ['typeId' => 12005, 'typeName' => 'Ishtar', 'reason' => 'no_runs'],
            ],
            $result->failedLines,
        );
    }

    #[Group('issue-1193')]
    public function testListsTheJobMatchesOfCopyAndInventionLinesButRefreshesTheContributionsOfTheManufacturingLinesOnly(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $copyLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(10)->setIsJob(true)->setJobGroup('blueprint')->setActivityType('copy')->setRuns(10);
        $inventionLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(3)->setIsJob(true)->setJobGroup('blueprint')->setActivityType('invention')->setRuns(3);
        $this->project->addBomItem($ishtarLine);
        $this->project->addBomItem($copyLine);
        $this->project->addBomItem($inventionLine);
        $copyLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(7_193_501)->setRuns(10)->setStatus('active')->setCost(480_000.0));
        $inventionLine->addJobMatch((new IndustryProjectJobMatch())->setEsiJobId(7_193_502)->setRuns(3)->setStatus('active')->setCost(120_000.0));

        $result = $this->matchJobs();

        self::assertSame(
            [[7_193_501, 10, $copyLine->getId()->toRfc4122()], [7_193_502, 3, $inventionLine->getId()->toRfc4122()]],
            array_map(static fn (ProjectJobMatchResource $match): array => [$match->esiJobId, $match->runs, $match->bomLineId], $result->jobMatches),
        );
        self::assertSame([[$ishtarLine->getId()->toRfc4122(), 1]], $this->refreshedLines);
    }

    #[Group('issue-798')]
    public function testListsALineWhoseContributionCouldNotBeRefreshedAndRefreshesTheOthers(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $ramLine = (new IndustryProjectBomLine())->setTypeId(11478)->setTypeName('R.A.M.- Starship Tech')->setRequiredQuantity(400)->setIsJob(true)->setJobGroup('component')->setActivityType('manufacturing')->setRuns(4);
        $this->project->addBomItem($ishtarLine);
        $this->project->addBomItem($ramLine);
        $this->refreshFailuresByTypeId[12005] = new \LogicException('Project has no participant for its owner.');

        $result = $this->matchJobs();

        $this->assertSame([[$ramLine->getId()->toRfc4122(), 1]], $this->refreshedLines);
        $this->assertSame([['typeId' => 12005, 'typeName' => 'Ishtar', 'reason' => 'contribution_not_refreshed']], $result->failedLines);
        $this->assertSame(
            [['warning', ['projectId' => self::PROJECT_ID, 'typeId' => 12005, 'reason' => 'contribution_not_refreshed', 'error' => 'Project has no participant for its owner.']]],
            $this->loggedLevelsAndContexts(),
        );
    }

    #[Group('issue-798')]
    public function testAnswersWithNoFailedLineWhenEveryLineIsMatchedAndRefreshed(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $this->project->addBomItem($ishtarLine);

        $result = $this->matchJobs();

        $this->assertSame([], $result->failedLines);
        $this->assertSame([], $this->loggedLevelsAndContexts());
    }

    private function rejectionOfMatchJobs(): HttpExceptionInterface
    {
        try {
            $this->matchJobs();
        } catch (HttpExceptionInterface $rejection) {
            return $rejection;
        }

        $this->fail('The job match was not rejected');
    }

    private function outcomeOfMatchJobs(): string
    {
        try {
            $this->matchJobs();
        } catch (HttpExceptionInterface $rejection) {
            return $rejection->getStatusCode().' '.$rejection->getMessage();
        } catch (\Throwable $throwable) {
            return $throwable::class.': '.$throwable->getMessage();
        }

        return 'matched';
    }

    private function addCharacterWithToken(string $name, int $eveCharacterId): Character
    {
        $character = $this->characterWithToken($name, $eveCharacterId);
        $this->user->addCharacter($character);

        return $character;
    }

    private function characterWithToken(string $name, int $eveCharacterId): Character
    {
        $character = (new Character())
            ->setName($name)
            ->setEveCharacterId($eveCharacterId);
        $character->setEveToken(new EveToken());

        return $character;
    }

    #[Group('issue-1246')]
    public function testTheOpenProjectsOfTheUserAndTheProjectAreMatchedInOnePass(): void
    {
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Selling));
        $this->openProjectsOfUser = [$otherProject];

        $this->matchJobs();

        $this->assertSame([[$otherProject, $this->project]], $this->projectsPassedToMatching);
    }

    #[Group('issue-1246')]
    public function testTheProjectAlreadyAmongTheOpenProjectsOfTheUserIsNotCountedTwice(): void
    {
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Published));
        $this->openProjectsOfUser = [$this->project, $otherProject];

        $this->matchJobs();

        $this->assertSame([[$this->project, $otherProject]], $this->projectsPassedToMatching);
    }

    #[Group('issue-1246')]
    public function testTheDraftsOtherThanTheProjectAreNotPassedToTheMatching(): void
    {
        $draftProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->openProjectsOfUser = [$draftProject, $otherProject];

        $this->matchJobs();

        $this->assertSame([[$otherProject, $this->project]], $this->projectsPassedToMatching);
    }

    #[Group('issue-1246')]
    public function testTheProjectIsMatchedEvenWhenItIsADraftAndIsPassedOnce(): void
    {
        $this->project->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::Draft));
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->openProjectsOfUser = [$this->project, $otherProject];

        $this->matchJobs();

        $this->assertSame([[$otherProject, $this->project]], $this->projectsPassedToMatching);
    }

    #[Group('issue-1246')]
    public function testTheOtherProjectsOfThePassHaveTheirActivityRecordedAndTheirContributionsRefreshed(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $otherLine = (new IndustryProjectBomLine())->setTypeId(11478)->setTypeName('R.A.M.- Starship Tech')->setRequiredQuantity(400)->setIsJob(true)->setJobGroup('component')->setActivityType('manufacturing')->setRuns(4);
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->addBomItem($ishtarLine);
        $otherProject->addBomItem($otherLine);
        $this->openProjectsOfUser = [$otherProject];

        $this->matchJobs();

        $this->assertSame([[$otherProject, 1], [$this->project, 1]], $this->recordedProjects);
        $this->assertSame([[$otherLine->getId()->toRfc4122(), 1], [$ishtarLine->getId()->toRfc4122(), 1]], $this->refreshedLines);
    }

    #[Group('issue-1246')]
    public function testTheFailuresOfTheOtherProjectsAreNotReported(): void
    {
        $ishtarLine = (new IndustryProjectBomLine())->setTypeId(12005)->setTypeName('Ishtar')->setRequiredQuantity(5)->setIsJob(true)->setJobGroup('final')->setActivityType('manufacturing')->setRuns(5);
        $otherLine = (new IndustryProjectBomLine())->setTypeId(11478)->setTypeName('R.A.M.- Starship Tech')->setRequiredQuantity(400)->setIsJob(true)->setJobGroup('component')->setActivityType('manufacturing')->setRuns(4);
        $otherProject = (new IndustryProject())->setOwner($this->user)->changeLifecycle(ProjectLifecycle::reaching(ProjectStatus::InProgress));
        $this->project->addBomItem($ishtarLine);
        $otherProject->addBomItem($otherLine);
        $this->openProjectsOfUser = [$otherProject];
        $this->lineMatchFailures = [LineMatchFailure::noRuns($ishtarLine)];
        $this->otherProjectLineFailures = [LineMatchFailure::producerMissingFromSde($otherLine)];

        $result = $this->matchJobs();

        $this->assertSame([['typeId' => 12005, 'typeName' => 'Ishtar', 'reason' => 'no_runs']], $result->failedLines);
        $this->assertSame([[$otherProject, $this->project]], $this->projectsPassedToMatching);
    }

    private function matchJobs(): MatchJobsResultResource
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->authenticatedUser);

        $projectRepository = $this->createStub(IndustryProjectRepository::class);
        $projectRepository->method('find')->willReturnCallback(function (): ?IndustryProject {
            $this->projectLookups++;

            return $this->foundProject;
        });
        $projectRepository->method('findOpenOfAcceptedParticipant')->willReturnCallback(fn (): array => $this->openProjectsOfUser);

        $jobSyncService = $this->createStub(IndustryJobSyncService::class);
        $jobSyncService->method('syncCharacterJobs')->willReturnCallback(function (Character $character): void {
            $this->syncedCharacterNames[] = $character->getName();
            if (isset($this->syncFailuresByCharacterName[$character->getName()])) {
                throw $this->syncFailuresByCharacterName[$character->getName()];
            }
        });

        $jobMatcher = $this->createStub(IndustryJobMatcher::class);
        $jobMatcher->method('matchOpenProjects')->willReturnCallback(function (array $projects): array {
            $this->matchOpenProjectsCalls++;
            $this->projectsPassedToMatching[] = $projects;

            $failures = [];
            foreach ($projects as $project) {
                $failures[$project->getId()->toRfc4122()] = $project === $this->project ? $this->lineMatchFailures : $this->otherProjectLineFailures;
            }

            return $failures;
        });

        $derivedContributionService = $this->createStub(DerivedContributionService::class);
        $derivedContributionService->method('refreshLine')->willReturnCallback(function (IndustryProjectBomLine $line): void {
            if (isset($this->refreshFailuresByTypeId[$line->getTypeId()])) {
                throw $this->refreshFailuresByTypeId[$line->getTypeId()];
            }
            $this->refreshedLines[] = [$line->getId()->toRfc4122(), $this->matchOpenProjectsCalls];
        });

        $jobActivityRecorder = $this->createStub(ProjectJobActivityRecorder::class);
        $jobActivityRecorder->method('recordJobsOf')->willReturnCallback(function (IndustryProject $project): void {
            $this->recordedProjects[] = [$project, $this->matchOpenProjectsCalls];
        });

        $participantRepository = $this->createStub(IndustryProjectParticipantRepository::class);
        $participantRepository->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?IndustryProjectParticipant => array_find(
                $this->project->getMembers()->toArray(),
                static fn (IndustryProjectParticipant $participant): bool => $participant->getUser() === $criteria['user']
                    && $participant->getStatus() === ($criteria['status'] ?? $participant->getStatus())
                    && $participant->getRole() === ($criteria['role'] ?? $participant->getRole()),
            ),
        );

        $characterRepository = $this->createStub(CharacterRepository::class);
        $characterRepository->method('findByEveCharacterId')->willReturnCallback(
            fn (int $eveCharacterId): ?Character => \in_array($eveCharacterId, $this->charactersMissingAtReload, true)
                ? null
                : array_find(($this->authenticatedUser ?? $this->user)->getCharacters()->toArray(), static fn (Character $character): bool => $character->getEveCharacterId() === $eveCharacterId),
        );

        $syncIsolation = $this->createStub(CharacterSyncIsolation::class);
        $syncIsolation->method('run')->willReturnCallback(function (\Closure $work): void {
            $this->isolatedRuns++;
            try {
                $work();
            } catch (\Throwable $throwable) {
                $this->managerResets++;

                throw $throwable;
            }
        });

        $processor = new MatchJobsProcessor(
            new AuthenticatedUser($security),
            $projectRepository,
            $jobMatcher,
            $jobSyncService,
            new ProjectAccessChecker($participantRepository),
            $this->logger,
            $derivedContributionService,
            $jobActivityRecorder,
            $characterRepository,
            $syncIsolation);

        return $processor->process(null, new Post(), ['projectId' => $this->projectIdInUrl]);
    }

    private function loggedLevelsAndContexts(): array
    {
        return array_map(
            static fn (array $log): array => [$log[0], $log[2]],
            $this->logger->cleanLogs(),
        );
    }
}
