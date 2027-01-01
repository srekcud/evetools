<?php

declare(strict_types=1);

namespace App\Tests\Unit\State\Processor\Industry;

use ApiPlatform\Metadata\Post;
use App\ApiResource\Industry\CharacterSkillCollectionResource;
use App\ApiResource\Industry\CharacterSkillResource;
use App\Entity\CachedCharacterSkill;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;
use App\Repository\CachedCharacterSkillRepository;
use App\Service\Account\AuthenticatedUser;
use App\Service\ESI\CharacterAttributesSynchronizer;
use App\Service\ESI\CharacterStandingsSynchronizer;
use App\Service\ESI\EsiClient;
use App\Service\ESI\TokenManager;
use App\Service\Sync\CharacterSyncFailure;
use App\State\Mapper\Industry\IndustryResourceMapper;
use App\State\Processor\Industry\SyncCharacterSkillsProcessor;
use App\Tests\Unit\Support\StubsSdeStructureBonuses;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\ErrorHandler\BufferingLogger;

#[CoversClass(SyncCharacterSkillsProcessor::class)]
#[CoversClass(CharacterSyncFailure::class)]
#[Group('issue-197')]
final class SyncCharacterSkillsProcessorTest extends TestCase
{
    use StubsSdeStructureBonuses;

    private const string SKILLS_SCOPE = 'esi-skills.read_skills.v1';
    private const string JOBS_SCOPE = 'esi-industry.read_character_jobs.v1';
    private const string STANDINGS_SCOPE = 'esi-characters.read_standings.v1';
    private const string PILOT_ONE = 'Pilot One';
    private const string PILOT_TWO = 'Pilot Two';
    private const int PILOT_ONE_ID = 2_112_000_001;
    private const int PILOT_TWO_ID = 2_112_000_002;
    private const string PILOT_ONE_SKILLS_ENDPOINT = '/characters/2112000001/skills/';
    private const string PILOT_TWO_SKILLS_ENDPOINT = '/characters/2112000002/skills/';
    private const int BLUEPRINT_SCIENCE_SKILL = 999_000_001;
    private const int INVENTION_SCIENCE_SKILL = 999_000_002;
    private const int INVENTION_ENCRYPTION_SKILL = 999_000_003;
    private const int SKILL_OUTSIDE_THE_SYNCED_LIST = 999_000_101;

    private User $user;
    private Character $pilotOne;
    private Character $pilotTwo;
    private EveToken $pilotOneToken;
    private EveToken $pilotTwoToken;
    private BufferingLogger $logger;

    private array $accessTokenRequests = [];

    private array $skillsEndpointCalls = [];

    private array $accessTokenFailures = [];

    private array $skillsEndpointFailures = [];

    private array $cachedSkillsByCharacterName = [];

    private array $esiSkillsByEndpoint = [];

    private array $persistedSkillsByCharacterName = [];

    private array $esiResponsesByEndpoint = [];

    private array $persistedSkills = [];

    private array $flushedCharacterNames = [];

    private array $sdeSkillRows = [];

    private array $standingsSyncedCharacterNames = [];

    private array $attributesSyncedCharacterNames = [];

    private array $attributesSyncFailures = [];

    private array $standingsSyncFailures = [];

    private int $sdeSkillQueryCount = 0;

    protected function setUp(): void
    {
        $this->user = new User();
        $this->pilotOneToken = (new EveToken())->setScopes([self::SKILLS_SCOPE, self::STANDINGS_SCOPE]);
        $this->pilotTwoToken = (new EveToken())->setScopes([self::SKILLS_SCOPE, self::JOBS_SCOPE, self::STANDINGS_SCOPE]);
        $this->pilotOne = $this->addCharacter(self::PILOT_ONE, self::PILOT_ONE_ID, $this->pilotOneToken);
        $this->pilotTwo = $this->addCharacter(self::PILOT_TWO, self::PILOT_TWO_ID, $this->pilotTwoToken);
        $this->logger = new BufferingLogger();
        $this->cachedSkillsByCharacterName = [self::PILOT_ONE => [], self::PILOT_TWO => []];
    }

    protected function tearDown(): void
    {
        $this->logger->cleanLogs();
    }

    public function testDoesNotCallEsiNorCountACharacterWhoseTokenLacksTheSkillsScope(): void
    {
        $this->pilotTwoToken->setScopes([self::JOBS_SCOPE, self::STANDINGS_SCOPE]);

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'missing_scope', 'statusCode' => null]],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE], $this->accessTokenRequests);
        $this->assertSame([self::PILOT_ONE_SKILLS_ENDPOINT], $this->skillsEndpointCalls);
        $this->assertSame([self::PILOT_ONE, self::PILOT_TWO], $this->characterNames($result));
        $this->assertSame([], $this->loggedLevelsAndContexts());
    }

    public function testDoesNotCallEsiNorCountACharacterWithoutToken(): void
    {
        $this->pilotTwo->setEveToken(null);

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'missing_token', 'statusCode' => null]],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE_SKILLS_ENDPOINT], $this->skillsEndpointCalls);
        $this->assertSame([self::PILOT_ONE, self::PILOT_TWO], $this->characterNames($result));
        $this->assertSame([], $this->loggedLevelsAndContexts());
    }

    public function testNamesTheCharacterWhoseAuthorizationIsRevoked(): void
    {
        $this->accessTokenFailures[self::PILOT_TWO] = new EveAuthRequiredException((string) self::PILOT_TWO_ID, 'Grant revoked for Pilot Two');

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'authentication_required', 'statusCode' => null]],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE_SKILLS_ENDPOINT], $this->skillsEndpointCalls);
    }

    public function testNamesTheCharacterWhoseSkillsAreForbidden(): void
    {
        $this->skillsEndpointFailures[self::PILOT_TWO_SKILLS_ENDPOINT] = new EsiApiException('Forbidden for Pilot Two', 403);

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'esi_error', 'statusCode' => 403]],
            $result->failedCharacters,
        );
    }

    public function testNamesAndLogsTheCharacterWhoseSkillsHitAnEsiBadGateway(): void
    {
        $this->skillsEndpointFailures[self::PILOT_TWO_SKILLS_ENDPOINT] = new EsiApiException('Bad gateway for Pilot Two', 502);

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 502]],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE, self::PILOT_TWO], $this->characterNames($result));
        $this->assertSame(
            [['warning', ['characterName' => self::PILOT_TWO, 'error' => 'Bad gateway for Pilot Two', 'statusCode' => 502]]],
            $this->loggedLevelsAndContexts(),
        );
    }

    public function testNamesEveryFailedCharacterInTheOrderOfTheUserCharacters(): void
    {
        $this->skillsEndpointFailures[self::PILOT_ONE_SKILLS_ENDPOINT] = new EsiApiException('Error limited for Pilot One', 420);
        $this->pilotTwo->setEveToken(null);

        $result = $this->syncSkills();

        $this->assertSame(0, $result->syncedCount);
        $this->assertSame(
            [
                ['characterName' => self::PILOT_ONE, 'reason' => 'esi_rate_limited', 'statusCode' => 420],
                ['characterName' => self::PILOT_TWO, 'reason' => 'missing_token', 'statusCode' => null],
            ],
            $result->failedCharacters,
        );
        $this->assertSame([self::PILOT_ONE, self::PILOT_TWO], $this->characterNames($result));
        $this->assertSame(
            [['warning', ['characterName' => self::PILOT_ONE, 'error' => 'Error limited for Pilot One', 'statusCode' => 420]]],
            $this->loggedLevelsAndContexts(),
        );
    }

    public function testCountsEveryCharacterAndNamesNoneWhenAllSyncsSucceed(): void
    {
        $result = $this->syncSkills();

        $this->assertSame(2, $result->syncedCount);
        $this->assertSame([], $result->failedCharacters);
        $this->assertSame([self::PILOT_ONE_SKILLS_ENDPOINT, self::PILOT_TWO_SKILLS_ENDPOINT], $this->skillsEndpointCalls);
    }

    public function testAnswersWithoutWarningField(): void
    {
        $this->skillsEndpointFailures[self::PILOT_TWO_SKILLS_ENDPOINT] = new EsiApiException('Bad gateway for Pilot Two', 502);

        $result = $this->syncSkills();

        $this->assertSame(
            ['characters', 'syncedCount', 'failedCharacters'],
            array_keys(get_object_vars($result)),
        );
    }

    public function testReturnsEachCharacterWithItsOwnCachedSkills(): void
    {
        $this->pilotTwoToken->setScopes([self::JOBS_SCOPE, self::STANDINGS_SCOPE]);
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [
            $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_INDUSTRY, 5, true, '2026-10-20T08:15:00+00:00'),
            $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_REACTIONS, 2, true, '2026-10-21T11:30:00+00:00'),
        ];
        $this->cachedSkillsByCharacterName[self::PILOT_TWO] = [
            $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_INDUSTRY, 3, false, '2026-10-27T19:42:00+00:00'),
            $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 4, false, '2026-10-26T06:05:00+00:00'),
        ];

        $result = $this->syncSkills();

        $this->assertSame(
            [
                [self::PILOT_ONE, 5, 0, 2, 'manual', '2026-10-21T11:30:00+00:00'],
                [self::PILOT_TWO, 3, 4, 0, 'esi', '2026-10-27T19:42:00+00:00'],
            ],
            array_map(
                static fn (CharacterSkillResource $character): array => [
                    $character->characterName,
                    $character->industry,
                    $character->advancedIndustry,
                    $character->reactions,
                    $character->source,
                    $character->lastSyncAt,
                ],
                $result->characters,
            ),
        );
    }

    #[Group('issue-275')]
    public function testWritesTheScienceLevelReadFromEsi(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 4, 5),
        ];

        $this->syncSkills();

        $this->assertSame(
            [
                CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                CachedCharacterSkill::SKILL_SCIENCE => 4,
                CachedCharacterSkill::SKILL_RESEARCH => 0,
                CachedCharacterSkill::SKILL_METALLURGY => 0,
                CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                CachedCharacterSkill::SKILL_ACCOUNTING => 0,
            ],
            $this->persistedLevelsBySkillIdOf(self::PILOT_ONE),
        );
    }

    #[Group('issue-275')]
    public function testWritesScienceAccountingAndBrokerRelationsAtLevelZeroAndNoOtherSkillWhenEsiReturnsNoSkill(): void
    {
        $this->syncSkills();

        $this->assertSame(
            [
                CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                CachedCharacterSkill::SKILL_SCIENCE => 0,
                CachedCharacterSkill::SKILL_RESEARCH => 0,
                CachedCharacterSkill::SKILL_METALLURGY => 0,
                CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                CachedCharacterSkill::SKILL_ACCOUNTING => 0,
            ],
            $this->persistedLevelsBySkillIdOf(self::PILOT_ONE),
        );
    }

    #[Group('issue-275')]
    public function testWritesScienceAtLevelZeroForACharacterSyncedBeforeWithoutScience(): void
    {
        $industry = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_INDUSTRY, 5, false, '2026-10-12T09:00:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$industry];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
        ];

        $this->syncSkills();

        $this->assertSame(
            [
                [
                    CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                    CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                    CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                    CachedCharacterSkill::SKILL_SCIENCE => 0,
                    CachedCharacterSkill::SKILL_RESEARCH => 0,
                    CachedCharacterSkill::SKILL_METALLURGY => 0,
                    CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                    CachedCharacterSkill::SKILL_ACCOUNTING => 0,
                ],
                5,
            ],
            [$this->persistedLevelsBySkillIdOf(self::PILOT_ONE), $industry->getLevel()],
        );
    }

    #[Group('issue-275')]
    public function testUpdatesTheScienceLevelOfAnExistingEsiLine(): void
    {
        $science = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_SCIENCE, 3, false, '2026-10-14T16:20:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$science];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 4, 4),
        ];

        $this->syncSkills();

        $this->assertSame(
            [4, [CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0, CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0, CachedCharacterSkill::SKILL_RESEARCH => 0, CachedCharacterSkill::SKILL_METALLURGY => 0, CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0, CachedCharacterSkill::SKILL_ACCOUNTING => 0]],
            [$science->getLevel(), $this->persistedLevelsBySkillIdOf(self::PILOT_ONE)],
        );
    }

    #[Group('issue-275')]
    public function testSetsTheScienceLevelOfAnExistingEsiLineToZeroWhenEsiNoLongerReturnsScience(): void
    {
        $science = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_SCIENCE, 2, false, '2026-10-15T07:45:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$science];

        $this->syncSkills();

        $this->assertSame(
            [0, [CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0, CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0, CachedCharacterSkill::SKILL_RESEARCH => 0, CachedCharacterSkill::SKILL_METALLURGY => 0, CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0, CachedCharacterSkill::SKILL_ACCOUNTING => 0]],
            [$science->getLevel(), $this->persistedLevelsBySkillIdOf(self::PILOT_ONE)],
        );
    }

    #[Group('issue-275')]
    public function testWritesNoScienceLevelForACharacterWhoseTokenLacksTheSkillsScope(): void
    {
        $this->pilotTwoToken->setScopes([self::JOBS_SCOPE, self::STANDINGS_SCOPE]);

        $this->syncSkills();

        $this->assertSame([[], [self::PILOT_ONE_SKILLS_ENDPOINT]], [$this->persistedSkillsOf(self::PILOT_TWO), $this->skillsEndpointCalls]);
    }

    #[Group('issue-275')]
    public function testWritesNoScienceLevelForACharacterWhoseSkillsHitAnEsiBadGateway(): void
    {
        $this->skillsEndpointFailures[self::PILOT_TWO_SKILLS_ENDPOINT] = new EsiApiException('Bad gateway for Pilot Two', 502);

        $result = $this->syncSkills();

        $this->assertSame(
            [[], [['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 502]]],
            [$this->persistedSkillsOf(self::PILOT_TWO), $result->failedCharacters],
        );
    }

    #[Group('issue-275')]
    #[DataProvider('esiSkillsResponsesWithoutAListOfSkills')]
    public function testWritesNothingAndNamesTheCharacterWhoseEsiSkillsResponseHasNoListOfSkills(array $esiSkillsResponse): void
    {
        $science = $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_SCIENCE, 3, false, '2026-10-16T13:10:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_TWO] = [$science];
        $this->esiResponsesByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = $esiSkillsResponse;

        $result = $this->syncSkills();

        $this->assertSame(
            [
                1,
                [['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null]],
                [],
                3,
                '2026-10-16T13:10:00+00:00',
            ],
            [
                $result->syncedCount,
                $result->failedCharacters,
                $this->persistedSkillsOf(self::PILOT_TWO),
                $science->getLevel(),
                $science->getCachedAt()->format(DATE_ATOM),
            ],
        );
    }

    public static function esiSkillsResponsesWithoutAListOfSkills(): iterable
    {
        yield 'without skills key' => [['total_sp' => 48_000_000, 'unallocated_sp' => 120_000]];
        yield 'skills null' => [['skills' => null, 'total_sp' => 48_000_000]];
        yield 'skills not an array' => [['skills' => 'unavailable', 'total_sp' => 48_000_000]];
        yield 'skills keyed by skill id' => [[
            'skills' => [
                CachedCharacterSkill::SKILL_SCIENCE => [
                    'skill_id' => CachedCharacterSkill::SKILL_SCIENCE,
                    'active_skill_level' => 4,
                    'trained_skill_level' => 4,
                    'skillpoints_in_skill' => 45_255,
                ],
            ],
            'total_sp' => 48_000_000,
        ]];
    }

    #[Group('issue-275')]
    public function testWritesNothingAndNamesTheCharacterWhoseEsiSkillHasNoSkillId(): void
    {
        $industry = $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_INDUSTRY, 4, false, '2026-10-17T10:00:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_TWO] = [$industry];
        $this->esiSkillsByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
            ['active_skill_level' => 3, 'trained_skill_level' => 3, 'skillpoints_in_skill' => 40_000],
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 2, 2),
        ];

        $result = $this->syncSkills();

        $this->assertSame(
            [1, [['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null]], [], 4],
            [$result->syncedCount, $result->failedCharacters, $this->persistedSkillsOf(self::PILOT_TWO), $industry->getLevel()],
        );
    }

    #[Group('issue-275')]
    public function testWritesNothingAndNamesTheCharacterWhoseEsiSkillHasNoActiveSkillLevel(): void
    {
        $science = $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_SCIENCE, 2, false, '2026-10-18T21:30:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_TWO] = [$science];
        $this->esiSkillsByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
            ['skill_id' => CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 'trained_skill_level' => 4, 'skillpoints_in_skill' => 135_765],
        ];

        $result = $this->syncSkills();

        $this->assertSame(
            [1, [['characterName' => self::PILOT_TWO, 'reason' => 'sync_failed', 'statusCode' => null]], [], 2],
            [$result->syncedCount, $result->failedCharacters, $this->persistedSkillsOf(self::PILOT_TWO), $science->getLevel()],
        );
    }

    #[Group('issue-275')]
    public function testSetsAnExistingEsiLineOfASkillAbsentFromEsiToLevelZero(): void
    {
        $advancedIndustry = $this->cachedSkill($this->pilotTwo, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 4, false, '2026-10-19T05:50:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_TWO] = [$advancedIndustry];
        $this->esiSkillsByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 3, 3),
        ];

        $result = $this->syncSkills();

        $this->assertSame(
            [
                [],
                [
                    CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                    CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                    CachedCharacterSkill::SKILL_SCIENCE => 3,
                    CachedCharacterSkill::SKILL_RESEARCH => 0,
                    CachedCharacterSkill::SKILL_METALLURGY => 0,
                    CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                    CachedCharacterSkill::SKILL_ACCOUNTING => 0,
                ],
                0,
            ],
            [$result->failedCharacters, $this->persistedLevelsBySkillIdOf(self::PILOT_TWO), $advancedIndustry->getLevel()],
        );
    }

    #[Group('issue-2219')]
    public function testWritesTheIndustrySlotAndScienceSkillsAndEveryOtherTrainedSkillReadFromEsiWhenTheSdeListsNoSkill(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(self::SKILL_OUTSIDE_THE_SYNCED_LIST, 4, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 4, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_REACTIONS, 3, 4),
            $this->esiSkill(CachedCharacterSkill::SKILL_MASS_PRODUCTION, 2, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION, 1, 3),
            $this->esiSkill(CachedCharacterSkill::SKILL_MASS_REACTIONS, 3, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_REACTIONS, 2, 2),
            $this->esiSkill(CachedCharacterSkill::SKILL_LABORATORY_OPERATION, 4, 4),
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION, 1, 1),
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 5, 5),
        ];

        $this->syncSkills();

        $this->assertSame(
            [
                CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                CachedCharacterSkill::SKILL_INDUSTRY => 5,
                CachedCharacterSkill::SKILL_MASS_PRODUCTION => 2,
                CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 4,
                CachedCharacterSkill::SKILL_SCIENCE => 5,
                CachedCharacterSkill::SKILL_RESEARCH => 0,
                CachedCharacterSkill::SKILL_LABORATORY_OPERATION => 4,
                CachedCharacterSkill::SKILL_METALLURGY => 0,
                CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                CachedCharacterSkill::SKILL_ACCOUNTING => 0,
                CachedCharacterSkill::SKILL_ADVANCED_LABORATORY_OPERATION => 1,
                CachedCharacterSkill::SKILL_ADVANCED_MASS_PRODUCTION => 1,
                CachedCharacterSkill::SKILL_REACTIONS => 3,
                CachedCharacterSkill::SKILL_ADVANCED_REACTIONS => 2,
                CachedCharacterSkill::SKILL_MASS_REACTIONS => 3,
                self::SKILL_OUTSIDE_THE_SYNCED_LIST => 4,
            ],
            $this->persistedLevelsBySkillIdOf(self::PILOT_ONE),
        );
    }

    #[Group('issue-2219')]
    public function testWritesACombatSkillOfEsiAsAnEsiLineWithItsLevelAndSkillPoints(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(self::SKILL_OUTSIDE_THE_SYNCED_LIST, 4, 5),
        ];

        $this->syncSkills();

        $combatLines = array_values(array_filter(
            $this->persistedSkills,
            fn (CachedCharacterSkill $skill): bool => self::SKILL_OUTSIDE_THE_SYNCED_LIST === $skill->getSkillId(),
        ));
        $this->assertSame([[4, 256_000, false]], array_map(
            static fn (CachedCharacterSkill $skill): array => [$skill->getLevel(), $skill->getSkillPoints(), $skill->isManual()],
            $combatLines,
        ));
    }

    #[Group('issue-2219')]
    public function testKeepsTheLevelOfAManualLineOfASkillOutsideTheSyncedListWhenEsiReturnsIt(): void
    {
        $manualCombatSkill = $this->cachedSkill($this->pilotOne, self::SKILL_OUTSIDE_THE_SYNCED_LIST, 2, true, '2026-10-11T22:40:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$manualCombatSkill];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(self::SKILL_OUTSIDE_THE_SYNCED_LIST, 5, 5),
        ];

        $this->syncSkills();

        $this->assertSame([2, '2026-10-11T22:40:00+00:00'], [$manualCombatSkill->getLevel(), $manualCombatSkill->getCachedAt()->format(DATE_ATOM)]);
    }

    #[Group('issue-2219')]
    public function testStampsTheAllSkillsSynchronisationMarkerOfEachCharacterWhoseSkillsAreWritten(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [$this->esiSkill(self::SKILL_OUTSIDE_THE_SYNCED_LIST, 4, 5)];
        $this->esiSkillsByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = [$this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 2, 3)];
        $syncStartedAt = new \DateTimeImmutable();

        $this->syncSkills();

        $this->assertSame(
            [true, true],
            [$this->pilotOne->getAllSkillsSyncedAt() >= $syncStartedAt, $this->pilotTwo->getAllSkillsSyncedAt() >= $syncStartedAt],
        );
    }

    #[Group('issue-2219')]
    public function testLeavesTheAllSkillsSynchronisationMarkerUnsetWhenEsiFailsForTheCharacter(): void
    {
        $this->skillsEndpointFailures[self::PILOT_TWO_SKILLS_ENDPOINT] = new EsiApiException('Bad gateway for Pilot Two', 502);

        $this->syncSkills();

        $this->assertSame([true, null], [null !== $this->pilotOne->getAllSkillsSyncedAt(), $this->pilotTwo->getAllSkillsSyncedAt()]);
    }

    #[Group('issue-2219')]
    public function testLeavesTheAllSkillsSynchronisationMarkerUnsetWhenTheEsiResponseHasNoListOfSkills(): void
    {
        $this->esiResponsesByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = ['skills' => 'none'];

        $this->syncSkills();

        $this->assertNull($this->pilotTwo->getAllSkillsSyncedAt());
    }

    #[Group('issue-1384')]
    public function testWritesInterplanetaryConsolidationAtLevelZeroWhenEsiDoesNotReturnIt(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 4, 4),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION, $levels);
        $this->assertSame(0, $levels[CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION]);
    }

    #[Group('issue-1384')]
    public function testWritesTheInterplanetaryConsolidationLevelReadFromEsi(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION, 4, 5),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION, $levels);
        $this->assertSame(4, $levels[CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION]);
    }

    #[Group('issue-1385')]
    public function testWritesCommandCenterUpgradesAtLevelZeroWhenEsiDoesNotReturnIt(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 4, 4),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES, $levels);
        $this->assertSame(0, $levels[CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES]);
    }

    #[Group('issue-1385')]
    public function testWritesTheCommandCenterUpgradesLevelReadFromEsi(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES, 3, 4),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES, $levels);
        $this->assertSame(3, $levels[CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES]);
    }

    #[Group('issue-475')]
    public function testWritesAdvancedIndustryAtLevelZeroWhenEsiDoesNotReturnIt(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, $levels);
        $this->assertSame(0, $levels[CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY]);
    }

    #[Group('issue-475')]
    public function testKeepsTheRealAdvancedIndustryLevelWhenEsiReturnsIt(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 3, 4),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertArrayHasKey(CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, $levels);
        $this->assertSame(3, $levels[CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY]);
    }

    #[Group('issue-275')]
    public function testWritesEachBlueprintScienceSkillListedByTheSdeOnce(): void
    {
        $this->sdeSkillRows = [
            ['skill_id' => (string) self::BLUEPRINT_SCIENCE_SKILL, 'activity_id' => '1'],
            ['skill_id' => (string) CachedCharacterSkill::SKILL_INDUSTRY, 'activity_id' => '1'],
        ];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(self::BLUEPRINT_SCIENCE_SKILL, 4, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 5, 5),
        ];

        $this->syncSkills();

        $this->assertSame(
            [
                [
                    CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                    CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                    CachedCharacterSkill::SKILL_INDUSTRY => 5,
                    CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                    CachedCharacterSkill::SKILL_SCIENCE => 0,
                    CachedCharacterSkill::SKILL_RESEARCH => 0,
                    CachedCharacterSkill::SKILL_METALLURGY => 0,
                    CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                    CachedCharacterSkill::SKILL_ACCOUNTING => 0,
                    self::BLUEPRINT_SCIENCE_SKILL => 4,
                ],
                10,
            ],
            [$this->persistedLevelsBySkillIdOf(self::PILOT_ONE), count($this->persistedSkillsOf(self::PILOT_ONE))],
        );
    }

    public function testWritesTheInventionSkillsTheCharacterDoesNotHaveAtLevelZeroAndTheTrainedOnesAtTheirLevel(): void
    {
        $this->sdeSkillRows = [
            ['skill_id' => (string) self::INVENTION_SCIENCE_SKILL, 'activity_id' => '8'],
            ['skill_id' => (string) self::INVENTION_ENCRYPTION_SKILL, 'activity_id' => '8'],
        ];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(self::INVENTION_SCIENCE_SKILL, 3, 3),
        ];

        $this->syncSkills();

        $levels = $this->persistedLevelsBySkillIdOf(self::PILOT_ONE);
        $this->assertSame(3, $levels[self::INVENTION_SCIENCE_SKILL] ?? null);
        $this->assertSame(0, $levels[self::INVENTION_ENCRYPTION_SKILL] ?? null);
    }

    public function testAManufacturingSkillStillOnlyGetsALineWhenTheCharacterHasIt(): void
    {
        $this->sdeSkillRows = [
            ['skill_id' => (string) self::BLUEPRINT_SCIENCE_SKILL, 'activity_id' => '1'],
            ['skill_id' => (string) self::INVENTION_SCIENCE_SKILL, 'activity_id' => '8'],
        ];

        $this->syncSkills();

        $this->assertArrayNotHasKey(self::BLUEPRINT_SCIENCE_SKILL, $this->persistedLevelsBySkillIdOf(self::PILOT_ONE));
    }

    #[Group('issue-275')]
    public function testQueriesTheSdeSkillsOnceForAllTheSyncedCharacters(): void
    {
        $result = $this->syncSkills();

        $this->assertSame([2, 1], [$result->syncedCount, $this->sdeSkillQueryCount]);
    }

    #[Group('issue-275')]
    public function testFlushesTheSkillsWrittenForEachSyncedCharacter(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_TWO_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 2, 3),
        ];

        $this->syncSkills();

        $this->assertSame([[self::PILOT_ONE], [self::PILOT_ONE, self::PILOT_TWO]], $this->flushedCharacterNames);
    }

    #[Group('issue-275')]
    public function testStampsTheEsiLinesWithTheSyncTimeAndLeavesTheManualLinesUntouched(): void
    {
        $industry = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_INDUSTRY, 3, false, '2026-10-13T08:00:00+00:00');
        $advancedIndustry = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 5, true, '2026-10-11T22:40:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$industry, $advancedIndustry];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_INDUSTRY, 4, 4),
            $this->esiSkill(CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 2, 2),
            $this->esiSkill(CachedCharacterSkill::SKILL_SCIENCE, 1, 1),
        ];
        $syncStartedAt = new \DateTimeImmutable();

        $this->syncSkills();

        $this->assertSame(
            [4, true, 5, '2026-10-11T22:40:00+00:00', [CachedCharacterSkill::SKILL_SCIENCE, 1, false], true],
            [
                $industry->getLevel(),
                $industry->getCachedAt() >= $syncStartedAt,
                $advancedIndustry->getLevel(),
                $advancedIndustry->getCachedAt()->format(DATE_ATOM),
                [$this->persistedScience()->getSkillId(), $this->persistedScience()->getLevel(), $this->persistedScience()->isManual()],
                $this->persistedScience()->getCachedAt() >= $syncStartedAt,
            ],
        );
    }

    #[Group('issue-347')]
    public function testWritesTheAccountingAndBrokerRelationsLevelsReadFromEsi(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_ACCOUNTING, 4, 5),
            $this->esiSkill(CachedCharacterSkill::SKILL_BROKER_RELATIONS, 3, 3),
        ];

        $this->syncSkills();

        $this->assertSame(
            [
                CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                CachedCharacterSkill::SKILL_SCIENCE => 0,
                CachedCharacterSkill::SKILL_RESEARCH => 0,
                CachedCharacterSkill::SKILL_METALLURGY => 0,
                CachedCharacterSkill::SKILL_BROKER_RELATIONS => 3,
                CachedCharacterSkill::SKILL_ACCOUNTING => 4,
            ],
            $this->persistedLevelsBySkillIdOf(self::PILOT_ONE),
        );
    }

    #[Group('issue-347')]
    public function testKeepsTheLevelOfAManualAccountingLineAndUpdatesTheEsiBrokerRelationsLine(): void
    {
        $accounting = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_ACCOUNTING, 5, true, '2026-10-22T14:00:00+00:00');
        $brokerRelations = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_BROKER_RELATIONS, 1, false, '2026-10-22T14:00:00+00:00');
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$accounting, $brokerRelations];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_ACCOUNTING, 2, 2),
            $this->esiSkill(CachedCharacterSkill::SKILL_BROKER_RELATIONS, 4, 4),
        ];

        $this->syncSkills();

        $this->assertSame(
            [5, '2026-10-22T14:00:00+00:00', 4],
            [$accounting->getLevel(), $accounting->getCachedAt()->format(DATE_ATOM), $brokerRelations->getLevel()],
        );
    }

    #[Group('issue-347')]
    public function testSynchronizesTheStandingsOfEachCharacterWhoseTokenHasTheStandingsScope(): void
    {
        $result = $this->syncSkills();

        $this->assertSame(
            [[self::PILOT_ONE, self::PILOT_TWO], 2, []],
            [$this->standingsSyncedCharacterNames, $result->syncedCount, $result->failedCharacters],
        );
    }

    #[Group('issue-347')]
    public function testNamesTheCharacterWithoutStandingsScopeAndStillSynchronizesItsSkills(): void
    {
        $this->pilotOneToken->setScopes([self::SKILLS_SCOPE]);
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            $this->esiSkill(CachedCharacterSkill::SKILL_ACCOUNTING, 4, 4),
        ];

        $result = $this->syncSkills();

        $this->assertSame(
            [
                [self::PILOT_TWO],
                2,
                [['characterName' => self::PILOT_ONE, 'reason' => 'missing_scope', 'statusCode' => null]],
                [
                    CachedCharacterSkill::SKILL_INTERPLANETARY_CONSOLIDATION => 0,
                    CachedCharacterSkill::SKILL_COMMAND_CENTER_UPGRADES => 0,
                    CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY => 0,
                    CachedCharacterSkill::SKILL_SCIENCE => 0,
                    CachedCharacterSkill::SKILL_RESEARCH => 0,
                    CachedCharacterSkill::SKILL_METALLURGY => 0,
                    CachedCharacterSkill::SKILL_BROKER_RELATIONS => 0,
                    CachedCharacterSkill::SKILL_ACCOUNTING => 4,
                ],
            ],
            [
                $this->standingsSyncedCharacterNames,
                $result->syncedCount,
                $result->failedCharacters,
                $this->persistedLevelsBySkillIdOf(self::PILOT_ONE),
            ],
        );
    }

    #[Group('issue-347')]
    public function testSynchronizesTheStandingsOfACharacterWhoseTokenLacksTheSkillsScope(): void
    {
        $this->pilotTwoToken->setScopes([self::JOBS_SCOPE, self::STANDINGS_SCOPE]);

        $result = $this->syncSkills();

        $this->assertSame(
            [
                [self::PILOT_ONE, self::PILOT_TWO],
                [['characterName' => self::PILOT_TWO, 'reason' => 'missing_scope', 'statusCode' => null]],
            ],
            [$this->standingsSyncedCharacterNames, $result->failedCharacters],
        );
    }

    public function testNamesOnceTheCharacterWhoseAuthorizationIsRevokedAndWhoseTokenLacksTheStandingsScope(): void
    {
        $this->pilotTwoToken->setScopes([self::SKILLS_SCOPE]);
        $this->accessTokenFailures[self::PILOT_TWO] = new EveAuthRequiredException((string) self::PILOT_TWO_ID, 'Grant revoked for Pilot Two');

        $result = $this->syncSkills();

        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'authentication_required', 'statusCode' => null]],
            $result->failedCharacters,
        );
    }

    public function testNamesOnceTheCharacterWhoseSkillsAndStandingsBothFail(): void
    {
        $this->accessTokenFailures[self::PILOT_TWO] = new EveAuthRequiredException((string) self::PILOT_TWO_ID, 'Grant revoked for Pilot Two');
        $this->standingsSyncFailures[self::PILOT_TWO] = new EveAuthRequiredException((string) self::PILOT_TWO_ID, 'Grant revoked for Pilot Two');

        $result = $this->syncSkills();

        $this->assertSame(
            [['characterName' => self::PILOT_TWO, 'reason' => 'authentication_required', 'statusCode' => null]],
            $result->failedCharacters,
        );
    }

    public function testNamesTheCharacterWhoseStandingsFailAfterItsSkillsSynchronized(): void
    {
        $this->standingsSyncFailures[self::PILOT_TWO] = new EsiApiException('Bad gateway for Pilot Two', 502);

        $result = $this->syncSkills();

        $this->assertSame(
            [2, [['characterName' => self::PILOT_TWO, 'reason' => 'esi_unavailable', 'statusCode' => 502]]],
            [$result->syncedCount, $result->failedCharacters],
        );
    }

    #[Group('issue-347')]
    public function testDoesNotSynchronizeTheStandingsOfACharacterWithoutToken(): void
    {
        $this->pilotTwo->setEveToken(null);

        $this->syncSkills();

        $this->assertSame([self::PILOT_ONE], $this->standingsSyncedCharacterNames);
    }

    #[Group('issue-359')]
    public function testSynchronizesTheAttributesOfEachCharacterWhoseTokenHasTheSkillsScope(): void
    {
        $this->pilotTwoToken->setScopes([self::JOBS_SCOPE, self::STANDINGS_SCOPE]);

        $result = $this->syncSkills();

        $this->assertSame([self::PILOT_ONE], $this->attributesSyncedCharacterNames);
        $this->assertSame(1, $result->syncedCount);
    }

    #[Group('issue-359')]
    public function testDoesNotSynchronizeTheAttributesOfACharacterWithoutToken(): void
    {
        $this->pilotTwo->setEveToken(null);

        $this->syncSkills();

        $this->assertSame([self::PILOT_ONE], $this->attributesSyncedCharacterNames);
    }

    #[Group('issue-359')]
    public function testNamesTheCharacterWhoseAttributesCannotBeSynchronizedAndDoesNotCountIt(): void
    {
        $this->attributesSyncFailures[self::PILOT_ONE] = new \UnexpectedValueException('ESI attributes response has no integer intelligence');

        $result = $this->syncSkills();

        $this->assertSame(1, $result->syncedCount);
        $this->assertSame([self::PILOT_TWO], $this->attributesSyncedCharacterNames);
        $this->assertSame(self::PILOT_ONE, $result->failedCharacters[0]['characterName'] ?? null);
        $this->assertCount(1, $result->failedCharacters);
    }

    #[Group('issue-359')]
    public function testWritesTheSkillPointsReadFromEsi(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            ['skill_id' => CachedCharacterSkill::SKILL_SCIENCE, 'active_skill_level' => 4, 'trained_skill_level' => 4, 'skillpoints_in_skill' => 181_019],
        ];

        $this->syncSkills();

        $this->assertSame(181_019, $this->persistedScience()->getSkillPoints());
    }

    #[Group('issue-359')]
    public function testWritesUnknownSkillPointsWhenTheEsiEntryHasNone(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            ['skill_id' => CachedCharacterSkill::SKILL_SCIENCE, 'active_skill_level' => 4, 'trained_skill_level' => 4],
        ];

        $this->syncSkills();

        $this->assertNull($this->persistedScience()->getSkillPoints());
    }

    #[Group('issue-359')]
    public function testWritesUnknownSkillPointsWhenTheEsiValueIsNotAnInteger(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            ['skill_id' => CachedCharacterSkill::SKILL_SCIENCE, 'active_skill_level' => 4, 'trained_skill_level' => 4, 'skillpoints_in_skill' => '181019'],
        ];

        $this->syncSkills();

        $this->assertNull($this->persistedScience()->getSkillPoints());
    }

    #[Group('issue-359')]
    public function testWritesZeroSkillPointsForASkillEsiDoesNotList(): void
    {
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [];

        $this->syncSkills();

        $this->assertSame(0, $this->persistedScience()->getSkillPoints());
    }

    #[Group('issue-359')]
    public function testUpdatesTheSkillPointsOfAnExistingEsiLineAndKeepsThoseOfAManualLine(): void
    {
        $industry = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_INDUSTRY, 3, false, '2026-10-13T08:00:00+00:00')->setSkillPoints(10_000);
        $advancedIndustry = $this->cachedSkill($this->pilotOne, CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 5, true, '2026-10-11T22:40:00+00:00')->setSkillPoints(777);
        $this->cachedSkillsByCharacterName[self::PILOT_ONE] = [$industry, $advancedIndustry];
        $this->esiSkillsByEndpoint[self::PILOT_ONE_SKILLS_ENDPOINT] = [
            ['skill_id' => CachedCharacterSkill::SKILL_INDUSTRY, 'active_skill_level' => 4, 'trained_skill_level' => 4, 'skillpoints_in_skill' => 52_000],
            ['skill_id' => CachedCharacterSkill::SKILL_ADVANCED_INDUSTRY, 'active_skill_level' => 2, 'trained_skill_level' => 2, 'skillpoints_in_skill' => 9_000],
        ];

        $this->syncSkills();

        $this->assertSame([52_000, 777], [$industry->getSkillPoints(), $advancedIndustry->getSkillPoints()]);
    }

    private function persistedScience(): CachedCharacterSkill
    {
        foreach ($this->persistedSkills as $skill) {
            if ($skill->getSkillId() === CachedCharacterSkill::SKILL_SCIENCE) {
                return $skill;
            }
        }

        throw new \LogicException('No science skill was persisted');
    }

    private function persistedLevelsBySkillIdOf(string $characterName): array
    {
        $levelsBySkillId = [];
        foreach ($this->persistedSkillsOf($characterName) as [$skillId, $level]) {
            $levelsBySkillId[$skillId] = $level;
        }
        ksort($levelsBySkillId);

        return $levelsBySkillId;
    }

    private function esiSkill(int $skillId, int $activeSkillLevel, int $trainedSkillLevel): array
    {
        return [
            'skill_id' => $skillId,
            'active_skill_level' => $activeSkillLevel,
            'trained_skill_level' => $trainedSkillLevel,
            'skillpoints_in_skill' => 256_000,
        ];
    }

    private function persistedSkillsOf(string $characterName): array
    {
        return $this->persistedSkillsByCharacterName[$characterName] ?? [];
    }

    private function cachedSkill(Character $character, int $skillId, int $level, bool $isManual, string $cachedAt): CachedCharacterSkill
    {
        return (new CachedCharacterSkill())
            ->setCharacter($character)
            ->setSkillId($skillId)
            ->setLevel($level)
            ->setIsManual($isManual)
            ->setCachedAt(new \DateTimeImmutable($cachedAt));
    }

    private function addCharacter(string $name, int $eveCharacterId, EveToken $token): Character
    {
        $character = (new Character())
            ->setName($name)
            ->setEveCharacterId($eveCharacterId);
        $character->setEveToken($token);
        $this->user->addCharacter($character);

        return $character;
    }

    private function syncSkills(): CharacterSkillCollectionResource
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($this->user);

        $tokenManager = $this->createStub(TokenManager::class);
        $tokenManager->method('getValidAccessToken')->willReturnCallback(function (EveToken $token): string {
            $characterName = $token->getCharacter()?->getName() ?? '';
            $this->accessTokenRequests[] = $characterName;
            if (isset($this->accessTokenFailures[$characterName])) {
                throw $this->accessTokenFailures[$characterName];
            }

            return 'access-token-' . $characterName;
        });

        $esiClient = $this->createStub(EsiClient::class);
        $esiClient->method('get')->willReturnCallback(function (string $endpoint): array {
            $this->skillsEndpointCalls[] = $endpoint;
            if (isset($this->skillsEndpointFailures[$endpoint])) {
                throw $this->skillsEndpointFailures[$endpoint];
            }

            return $this->esiResponsesByEndpoint[$endpoint] ?? ['skills' => $this->esiSkillsByEndpoint[$endpoint] ?? []];
        });

        $skillRepository = $this->createStub(CachedCharacterSkillRepository::class);
        $skillRepository->method('findBy')->willReturnCallback(
            fn (array $criteria): array => $this->cachedSkillsByCharacterName[$criteria['character']->getName()],
        );

        $connection = $this->createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturnCallback(function (): array {
            $this->sdeSkillQueryCount++;

            return $this->sdeSkillRows;
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persistedSkills[] = $entity;
            $this->persistedSkillsByCharacterName[$entity->getCharacter()->getName()][] = [$entity->getSkillId(), $entity->getLevel(), $entity->isManual()];
        });
        $entityManager->method('flush')->willReturnCallback(function (): void {
            $this->flushedCharacterNames[] = array_keys($this->persistedSkillsByCharacterName);
        });

        $mapper = new IndustryResourceMapper($this->sdeStructureBonusSummary());

        $standingsSynchronizer = $this->createStub(CharacterStandingsSynchronizer::class);
        $standingsSynchronizer->method('sync')->willReturnCallback(function (Character $character): void {
            if (isset($this->standingsSyncFailures[$character->getName()])) {
                throw $this->standingsSyncFailures[$character->getName()];
            }
            $this->standingsSyncedCharacterNames[] = $character->getName();
        });

        $attributesSynchronizer = $this->createStub(CharacterAttributesSynchronizer::class);
        $attributesSynchronizer->method('sync')->willReturnCallback(function (Character $character): void {
            if (isset($this->attributesSyncFailures[$character->getName()])) {
                throw $this->attributesSyncFailures[$character->getName()];
            }
            $this->attributesSyncedCharacterNames[] = $character->getName();
        });

        $processor = new SyncCharacterSkillsProcessor(
            new AuthenticatedUser($security),
            $esiClient,
            $tokenManager,
            $skillRepository,
            $mapper,
            $entityManager,
            $this->logger,
            $standingsSynchronizer,
            $attributesSynchronizer);

        return $processor->process(null, new Post());
    }

    private function characterNames(CharacterSkillCollectionResource $result): array
    {
        return array_map(
            static fn (CharacterSkillResource $character): string => $character->characterName,
            $result->characters,
        );
    }

    private function loggedLevelsAndContexts(): array
    {
        return array_map(
            static fn (array $log): array => [$log[0], $log[2]],
            $this->logger->cleanLogs(),
        );
    }
}
