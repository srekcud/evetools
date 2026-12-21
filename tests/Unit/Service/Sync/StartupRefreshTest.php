<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Sync;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\CharacterWalletReading;
use App\Entity\EveToken;
use App\Entity\User;
use App\Enum\StartupRefreshPolicy;
use App\Message\SyncCharacterAssets;
use App\Message\SyncCharacterPlanetaryColonies;
use App\Message\SyncCharacterWalletTransactions;
use App\Message\SyncCorporationAssets;
use App\Message\SyncUserBlueprints;
use App\Message\SyncUserIndustryJobs;
use App\Message\SyncUserMiningData;
use App\Repository\CachedAssetRepository;
use App\Repository\CharacterWalletReadingRepository;
use App\Service\Sync\AssetsSyncService;
use App\Service\Sync\CorporationAssetsRefreshGate;
use App\Service\Sync\IndustryJobSyncService;
use App\Service\Sync\StartupRefresh;
use App\Service\Sync\StartupRefreshLastReads;
use App\Service\Sync\StartupRefreshOutcome;
use App\Service\Sync\WalletReadingDueness;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

#[CoversClass(StartupRefresh::class)]
#[Group('issue-1496')]
final class StartupRefreshTest extends TestCase
{
    private const string NOW = '2026-12-21 12:00:00';
    private const string ARIA_USER_ID = '0199a1f0-0000-7000-8000-000000149601';
    private const string DORN_USER_ID = '0199a1f0-0000-7000-8000-000000149602';
    private const int HOLT_CORPORATION_ID = 98_496_001;
    private const int VARR_CORPORATION_ID = 98_496_002;
    private const string PERSONAL_JOBS_SCOPE = 'esi-industry.read_character_jobs.v1';
    private const string PLANETARY_SCOPE = 'esi-planets.manage_planets.v1';
    private const string MINING_SCOPE = 'esi-industry.read_character_mining.v1';

    private const array EVERY_SCOPE = [
        EveConstants::CHARACTER_ASSETS_SCOPE,
        self::PERSONAL_JOBS_SCOPE,
        EveConstants::CHARACTER_BLUEPRINTS_SCOPE,
        self::PLANETARY_SCOPE,
        WalletReadingDueness::WALLET_SCOPE,
        self::MINING_SCOPE,
    ];

    private const array EVERY_SYNC_TYPE = [
        'character-assets',
        'industry-jobs',
        'blueprints',
        'planetary',
        'corporation-assets',
        'wallet-transactions',
        'mining',
    ];

    private MockClock $clock;
    private ArrayAdapter $cache;
    private int $nextCharacterNumber = 1;

    private User $aria;
    private Character $ariaMain;
    private Character $ariaAlt;

    private array $events = [];
    private array $dispatched = [];
    private ?string $failingMessageClass = null;
    private array $syncableCharacters = [];
    private ?Character $director = null;
    private ?\DateTimeImmutable $corporationAssetsCachedAt = null;
    private ?\DateTimeImmutable $corporationJobsReadAt = null;
    private array $lastReadOf = [];
    private array $blueprintsLastReadOfCorporation = [];
    private array $walletReadings = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));
        $this->cache = new ArrayAdapter(clock: $this->clock);

        $this->ariaMain = $this->pilot('Aria Solberg', self::HOLT_CORPORATION_ID, self::EVERY_SCOPE);
        $this->ariaAlt = $this->pilot('Brann Holt', self::HOLT_CORPORATION_ID, self::EVERY_SCOPE);
        $this->aria = $this->userOf(self::ARIA_USER_ID, $this->ariaMain, $this->ariaAlt);
        $this->syncableCharacters = [$this->ariaMain, $this->ariaAlt];
        $this->director = $this->ariaMain;
    }

    public function testNeverPolicyAppliesNothingDispatchesNothingAndLeavesTheLastRunUntouched(): void
    {
        $lastRunAt = new \DateTimeImmutable('2026-12-19 08:00:00', new \DateTimeZone('UTC'));
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Never)->setStartupRefreshLastRunAt($lastRunAt);

        $outcome = $this->openingOf();

        self::assertFalse($outcome->applies);
        self::assertSame([], $outcome->syncs);
        self::assertSame([], $this->dispatched);
        self::assertSame([], $this->events);
        self::assertSame($lastRunAt, $this->aria->getStartupRefreshLastRunAt());
    }

    public function testDailyPolicyAppliesNothingWhenTheLastRunIsTheSameUtcDay(): void
    {
        $lastRunAt = new \DateTimeImmutable('2026-12-21 00:00:05', new \DateTimeZone('UTC'));
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Daily)->setStartupRefreshLastRunAt($lastRunAt);

        $outcome = $this->openingOf();

        self::assertFalse($outcome->applies);
        self::assertSame([], $outcome->syncs);
        self::assertSame([], $this->dispatched);
        self::assertSame([], $this->events);
        self::assertSame($lastRunAt, $this->aria->getStartupRefreshLastRunAt());
    }

    public function testDailyPolicyAppliesOnceTheUtcDayHasChangedEvenLessThanADayAfterTheLastRun(): void
    {
        $this->clock->modify('2026-12-21 00:00:10');
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Daily)
            ->setStartupRefreshLastRunAt(new \DateTimeImmutable('2026-12-20 23:59:59', new \DateTimeZone('UTC')));

        $outcome = $this->openingOf();

        self::assertTrue($outcome->applies);
        self::assertNotSame([], $this->dispatched);
        self::assertSame('2026-12-21T00:00:10+00:00', $this->aria->getStartupRefreshLastRunAt()?->format('c'));
    }

    public function testDailyPolicyCountsTheDayInUtcWhateverTheTimezoneOfTheStoredLastRun(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Daily)
            ->setStartupRefreshLastRunAt(new \DateTimeImmutable('2026-12-21 01:30:00', new \DateTimeZone('+02:00')));

        $outcome = $this->openingOf();

        self::assertTrue($outcome->applies);
        self::assertSame('2026-12-21T12:00:00+00:00', $this->aria->getStartupRefreshLastRunAt()?->format('c'));
    }

    public function testDailyPolicyAppliesWhenItNeverRan(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Daily);

        $outcome = $this->openingOf();

        self::assertTrue($outcome->applies);
        self::assertSame('2026-12-21T12:00:00+00:00', $this->aria->getStartupRefreshLastRunAt()?->format('c'));
    }

    public function testAlwaysPolicyAppliesOnEveryCallEvenTheSameDay(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);

        $first = $this->openingOf();
        $this->clock->sleep(60);
        $second = $this->openingOf();

        self::assertTrue($first->applies);
        self::assertTrue($second->applies);
        self::assertSame('2026-12-21T12:01:00+00:00', $this->aria->getStartupRefreshLastRunAt()?->format('c'));
    }

    public function testTheLastRunIsWrittenAndFlushedBeforeTheFirstMessageIsDispatched(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);

        $this->openingOf();

        self::assertNotSame([], $this->dispatched);
        self::assertSame('flush:2026-12-21T12:00:00+00:00', $this->events[0]);
    }

    public function testEachSyncLineDispatchesItsMessagesForTheTwoCharactersOfTheUser(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $ariaMainId = $this->idOf($this->ariaMain);
        $ariaAltId = $this->idOf($this->ariaAlt);

        $this->openingOf();

        self::assertEqualsCanonicalizing(
            $this->described([
                new SyncCharacterAssets($ariaMainId),
                new SyncCharacterAssets($ariaAltId),
                new SyncUserIndustryJobs(self::ARIA_USER_ID, true),
                new SyncUserBlueprints(self::ARIA_USER_ID, [self::HOLT_CORPORATION_ID]),
                new SyncCharacterPlanetaryColonies($ariaMainId),
                new SyncCharacterPlanetaryColonies($ariaAltId),
                new SyncCorporationAssets(self::HOLT_CORPORATION_ID, $ariaMainId, self::ARIA_USER_ID),
                new SyncCharacterWalletTransactions($ariaMainId),
                new SyncCharacterWalletTransactions($ariaAltId),
                new SyncUserMiningData(self::ARIA_USER_ID),
            ]),
            $this->described($this->dispatched),
        );
    }

    public function testTheOutcomeCountsTheMessagesExpectedByEachSyncLine(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);

        $outcome = $this->openingOf();

        self::assertTrue($outcome->applies);
        self::assertSame(
            [
                'character-assets' => ['started', 2],
                'industry-jobs' => ['started', 1],
                'blueprints' => ['started', 1],
                'planetary' => ['started', 2],
                'corporation-assets' => ['started', 1],
                'wallet-transactions' => ['started', 2],
                'mining' => ['started', 1],
            ],
            $this->statusAndExpectedBySyncType($outcome),
        );
    }

    public function testOnlyTheSevenSyncsOfTheOpeningAreDispatchedNeverAGlobalOneNorATrigger(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);

        $this->openingOf();

        $dispatchedClasses = array_values(array_unique(array_map(static fn (object $message): string => $message::class, $this->dispatched)));
        sort($dispatchedClasses);
        $allowedClasses = [
            SyncCharacterAssets::class,
            SyncCharacterPlanetaryColonies::class,
            SyncCharacterWalletTransactions::class,
            SyncCorporationAssets::class,
            SyncUserBlueprints::class,
            SyncUserIndustryJobs::class,
            SyncUserMiningData::class,
        ];
        sort($allowedClasses);

        self::assertSame($allowedClasses, $dispatchedClasses);
    }

    public function testEachSyncLineReportsItsOwnLastReadBeforeTheOpening(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->ariaMain->setLastSyncAt(new \DateTimeImmutable('2026-12-21 09:00:00', new \DateTimeZone('UTC')));
        $this->ariaAlt->setLastSyncAt(new \DateTimeImmutable('2026-12-21 07:30:00', new \DateTimeZone('UTC')));
        $this->corporationAssetsCachedAt = new \DateTimeImmutable('2026-12-21 08:15:00', new \DateTimeZone('UTC'));
        $this->lastReadOf = [
            'industry-jobs' => new \DateTimeImmutable('2026-12-21 06:10:00', new \DateTimeZone('UTC')),
            'blueprints' => new \DateTimeImmutable('2026-12-20 22:40:00', new \DateTimeZone('UTC')),
            'planetary' => new \DateTimeImmutable('2026-12-21 05:20:00', new \DateTimeZone('UTC')),
            'wallet-transactions' => new \DateTimeImmutable('2026-12-21 11:05:00', new \DateTimeZone('UTC')),
            'mining' => new \DateTimeImmutable('2026-12-19 18:45:00', new \DateTimeZone('UTC')),
        ];

        $outcome = $this->openingOf();

        self::assertSame(
            [
                'character-assets' => '2026-12-21T09:00:00+00:00',
                'industry-jobs' => '2026-12-21T06:10:00+00:00',
                'blueprints' => '2026-12-20T22:40:00+00:00',
                'planetary' => '2026-12-21T05:20:00+00:00',
                'corporation-assets' => '2026-12-21T08:15:00+00:00',
                'wallet-transactions' => '2026-12-21T11:05:00+00:00',
                'mining' => '2026-12-19T18:45:00+00:00',
            ],
            $this->lastReadBySyncType($outcome),
        );
    }

    public function testLastReadIsNullForEverySyncLineWithoutAnyStoredData(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);

        $outcome = $this->openingOf();

        self::assertSame(
            array_fill_keys(self::EVERY_SYNC_TYPE, null),
            $this->lastReadBySyncType($outcome),
        );
    }

    public function testCharactersWithoutTokenOrScopeMakeEverySyncLineUnavailableAndDispatchNothing(): void
    {
        $lapsed = $this->pilotWithoutToken('Corin Vale', self::HOLT_CORPORATION_ID);
        $scopeless = $this->pilot('Elia Varr', self::HOLT_CORPORATION_ID, []);
        $user = $this->userOf(self::DORN_USER_ID, $lapsed, $scopeless);
        $user->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->syncableCharacters = [];
        $this->director = null;

        $outcome = $this->openingOf($user);

        self::assertTrue($outcome->applies);
        self::assertSame(
            array_fill_keys(self::EVERY_SYNC_TYPE, ['unavailable', 0]),
            $this->statusAndExpectedBySyncType($outcome),
        );
        self::assertSame([], $this->dispatched);
        self::assertSame('2026-12-21T12:00:00+00:00', $user->getStartupRefreshLastRunAt()?->format('c'));
    }

    public function testWalletLineDispatchesOnlyForTheCharactersWhoseReadingIsDue(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->walletReadings = [$this->walletReadingOf($this->ariaMain, '+10 minutes')];

        $outcome = $this->openingOf();

        self::assertSame(
            [$this->describe(new SyncCharacterWalletTransactions($this->idOf($this->ariaAlt)))],
            array_values(array_filter(
                $this->described($this->dispatched),
                static fn (string $message): bool => str_starts_with($message, 'SyncCharacterWalletTransactions'),
            )),
        );
        self::assertSame(['started', 1], $this->lineOf($outcome, 'wallet-transactions'));
    }

    public function testWalletLineIsUpToDateWhenNoCharacterReadingIsDue(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->walletReadings = [
            $this->walletReadingOf($this->ariaMain, '+10 minutes'),
            $this->walletReadingOf($this->ariaAlt, '+25 minutes'),
        ];

        $outcome = $this->openingOf();

        self::assertSame(['up_to_date', 0], $this->lineOf($outcome, 'wallet-transactions'));
        self::assertSame(
            [],
            array_values(array_filter(
                $this->described($this->dispatched),
                static fn (string $message): bool => str_starts_with($message, 'SyncCharacterWalletTransactions'),
            )),
        );
    }

    public function testCorporationBlueprintsReadLessThanAnHourAgoAreNotReadAgain(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->blueprintsLastReadOfCorporation[self::HOLT_CORPORATION_ID] = new \DateTimeImmutable('2026-12-21 11:01:00', new \DateTimeZone('UTC'));

        $outcome = $this->openingOf();

        self::assertContains(
            $this->describe(new SyncUserBlueprints(self::ARIA_USER_ID, [])),
            $this->described($this->dispatched),
        );
        self::assertSame(['started', 1], $this->lineOf($outcome, 'blueprints'));
    }

    public function testCorporationBlueprintsReadMoreThanAnHourAgoAreReadAgain(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->blueprintsLastReadOfCorporation[self::HOLT_CORPORATION_ID] = new \DateTimeImmutable('2026-12-21 10:59:00', new \DateTimeZone('UTC'));

        $this->openingOf();

        self::assertContains(
            $this->describe(new SyncUserBlueprints(self::ARIA_USER_ID, [self::HOLT_CORPORATION_ID])),
            $this->described($this->dispatched),
        );
    }

    public function testTwoMembersOfTheSameCorporationOpeningTogetherLaunchOnlyOneCorporationBlueprintsRead(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $dornPilot = $this->pilot('Dorn Achar', self::HOLT_CORPORATION_ID, self::EVERY_SCOPE);
        $dorn = $this->userOf(self::DORN_USER_ID, $dornPilot);
        $dorn->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->syncableCharacters[] = $dornPilot;

        $this->openingOf();
        $this->openingOf($dorn);

        $blueprintMessages = array_values(array_filter(
            $this->described($this->dispatched),
            static fn (string $message): bool => str_starts_with($message, 'SyncUserBlueprints'),
        ));
        self::assertEqualsCanonicalizing(
            $this->described([
                new SyncUserBlueprints(self::ARIA_USER_ID, [self::HOLT_CORPORATION_ID]),
                new SyncUserBlueprints(self::DORN_USER_ID, []),
            ]),
            $blueprintMessages,
        );
    }

    public function testCorporationJobsReadLessThanThirtyMinutesAgoAreExcludedFromTheJobsSync(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->corporationJobsReadAt = new \DateTimeImmutable('2026-12-21 11:50:00', new \DateTimeZone('UTC'));

        $this->openingOf();

        self::assertContains(
            $this->describe(new SyncUserIndustryJobs(self::ARIA_USER_ID, false)),
            $this->described($this->dispatched),
        );
    }

    public function testCorporationJobsReadMoreThanThirtyMinutesAgoAreIncludedInTheJobsSync(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->corporationJobsReadAt = new \DateTimeImmutable('2026-12-21 11:15:00', new \DateTimeZone('UTC'));

        $this->openingOf();

        self::assertContains(
            $this->describe(new SyncUserIndustryJobs(self::ARIA_USER_ID, true)),
            $this->described($this->dispatched),
        );
    }

    public function testCorporationAssetsReadLessThanAnHourAgoAreUpToDateAndNotDispatchedAgain(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->corporationAssetsCachedAt = new \DateTimeImmutable('2026-12-21 11:30:00', new \DateTimeZone('UTC'));

        $outcome = $this->openingOf();

        self::assertSame(['up_to_date', 0], $this->lineOf($outcome, 'corporation-assets'));
        self::assertSame('2026-12-21T11:30:00+00:00', $this->lastReadOfLine($outcome, 'corporation-assets'));
        self::assertSame(
            [],
            array_values(array_filter($this->dispatched, static fn (object $message): bool => $message instanceof SyncCorporationAssets)),
        );
    }

    public function testCorporationAssetsDueAreDispatchedOnceForTwoMembersOfTheCorporationOpeningTogether(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->corporationAssetsCachedAt = new \DateTimeImmutable('2026-12-21 08:00:00', new \DateTimeZone('UTC'));
        $dornPilot = $this->pilot('Dorn Achar', self::HOLT_CORPORATION_ID, self::EVERY_SCOPE);
        $dorn = $this->userOf(self::DORN_USER_ID, $dornPilot);
        $dorn->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->syncableCharacters[] = $dornPilot;

        $first = $this->openingOf();
        $second = $this->openingOf($dorn);

        self::assertSame(['started', 1], $this->lineOf($first, 'corporation-assets'));
        self::assertSame(['up_to_date', 0], $this->lineOf($second, 'corporation-assets'));
        self::assertSame(
            $this->described([new SyncCorporationAssets(self::HOLT_CORPORATION_ID, $this->idOf($this->ariaMain), self::ARIA_USER_ID)]),
            $this->described(array_values(array_filter($this->dispatched, static fn (object $message): bool => $message instanceof SyncCorporationAssets))),
        );
    }

    public function testCorporationAssetsWithoutDirectorAreUnavailableAndNothingIsDispatchedForThem(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->director = null;

        $outcome = $this->openingOf();

        self::assertSame(['unavailable', 0], $this->lineOf($outcome, 'corporation-assets'));
        self::assertSame(
            [],
            array_values(array_filter($this->dispatched, static fn (object $message): bool => $message instanceof SyncCorporationAssets)),
        );
    }

    public function testAFailingCorporationAssetsDispatchReleasesTheClaimAndLetsTheErrorThrough(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $this->failingMessageClass = SyncCorporationAssets::class;

        $raised = null;
        try {
            $this->openingOf();
        } catch (\RuntimeException $exception) {
            $raised = $exception;
        }

        self::assertSame('queue unavailable', $raised?->getMessage());
        self::assertTrue($this->refreshGate()->claim(self::HOLT_CORPORATION_ID));
    }

    public function testCharactersOfAnotherUserAreNeverTouched(): void
    {
        $this->aria->setStartupRefreshPolicy(StartupRefreshPolicy::Always);
        $dornPilot = $this->pilot('Dorn Achar', self::VARR_CORPORATION_ID, self::EVERY_SCOPE);
        $this->userOf(self::DORN_USER_ID, $dornPilot);
        $this->syncableCharacters[] = $dornPilot;

        $this->openingOf();

        $dispatchedForDorn = array_values(array_filter(
            $this->described($this->dispatched),
            fn (string $message): bool => str_contains($message, $this->idOf($dornPilot)) || str_contains($message, self::DORN_USER_ID) || str_contains($message, (string) self::VARR_CORPORATION_ID),
        ));
        self::assertNotSame([], $this->dispatched);
        self::assertSame([], $dispatchedForDorn);
    }

    private function openingOf(?User $user = null): StartupRefreshOutcome
    {
        $user ??= $this->aria;

        $assetsSyncService = $this->createStub(AssetsSyncService::class);
        $assetsSyncService->method('canSync')->willReturnCallback(
            fn (Character $character): bool => in_array($character, $this->syncableCharacters, true),
        );
        $assetsSyncService->method('getCorpAssetsCharacter')->willReturnCallback(fn (int $corporationId): ?Character => $this->director);

        $industryJobSyncService = $this->createStub(IndustryJobSyncService::class);
        $industryJobSyncService->method('corporationJobsLastReadAt')->willReturnCallback(fn (int $corporationId): ?\DateTimeImmutable => $this->corporationJobsReadAt);

        $lastReads = $this->createStub(StartupRefreshLastReads::class);
        $lastReads->method('ofIndustryJobs')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->lastReadOf['industry-jobs'] ?? null);
        $lastReads->method('ofBlueprints')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->lastReadOf['blueprints'] ?? null);
        $lastReads->method('ofBlueprintsOfCorporation')->willReturnCallback(fn (int $corporationId): ?\DateTimeImmutable => $this->blueprintsLastReadOfCorporation[$corporationId] ?? null);
        $lastReads->method('ofPlanetaryColonies')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->lastReadOf['planetary'] ?? null);
        $lastReads->method('ofWalletTransactions')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->lastReadOf['wallet-transactions'] ?? null);
        $lastReads->method('ofMining')->willReturnCallback(fn (): ?\DateTimeImmutable => $this->lastReadOf['mining'] ?? null);

        $walletReadingRepository = $this->createStub(CharacterWalletReadingRepository::class);
        $walletReadingRepository->method('findByCharacters')->willReturn($this->walletReadings);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willReturnCallback(function () use ($user): void {
            $this->events[] = 'flush:' . ($user->getStartupRefreshLastRunAt()?->format('c') ?? 'null');
        });

        $messageBus = $this->createStub(MessageBusInterface::class);
        $messageBus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            if ($this->failingMessageClass !== null && $message instanceof $this->failingMessageClass) {
                throw new \RuntimeException('queue unavailable');
            }
            $this->events[] = 'dispatch:' . $message::class;
            $this->dispatched[] = $message;

            return new Envelope($message);
        });

        return (new StartupRefresh(
            $assetsSyncService,
            $this->refreshGate(),
            $industryJobSyncService,
            $lastReads,
            $walletReadingRepository,
            $messageBus,
            $entityManager,
            $this->cache,
            $this->clock,
        ))->run($user);
    }

    private function refreshGate(): CorporationAssetsRefreshGate
    {
        $cachedAssetRepository = $this->createStub(CachedAssetRepository::class);
        $cachedAssetRepository->method('lastCachedAtOfCorporationAssets')->willReturnCallback(fn (int $corporationId): ?\DateTimeImmutable => $this->corporationAssetsCachedAt);

        return new CorporationAssetsRefreshGate($cachedAssetRepository, $this->cache, $this->clock);
    }

    private function pilot(string $name, int $corporationId, array $scopes): Character
    {
        $character = $this->pilotWithoutToken($name, $corporationId);
        $character->setEveToken((new EveToken())->setScopes($scopes));

        return $character;
    }

    private function pilotWithoutToken(string $name, int $corporationId): Character
    {
        $number = $this->nextCharacterNumber++;
        $character = (new Character())
            ->setEveCharacterId(2_114_960_000 + $number)
            ->setName($name)
            ->setCorporationId($corporationId)
            ->setCorporationName('Corporation ' . $corporationId);
        (new \ReflectionProperty(Character::class, 'id'))->setValue(
            $character,
            Uuid::fromString(sprintf('0199a1f0-0000-7000-8000-%012d', 1_496_100 + $number)),
        );

        return $character;
    }

    private function userOf(string $userId, Character ...$characters): User
    {
        $user = new User();
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, Uuid::fromString($userId));
        foreach ($characters as $character) {
            $user->addCharacter($character);
        }
        $user->setMainCharacter($characters[0]);

        return $user;
    }

    private function walletReadingOf(Character $character, string $nextReadAtModifier): CharacterWalletReading
    {
        return (new CharacterWalletReading())
            ->setCharacter($character)
            ->setReadAt($this->clock->now()->modify('-20 minutes'))
            ->setNextReadAt($this->clock->now()->modify($nextReadAtModifier));
    }

    private function idOf(Character $character): string
    {
        return (string) $character->getId()?->toRfc4122();
    }

    private function describe(object $message): string
    {
        return (new \ReflectionClass($message))->getShortName() . json_encode(get_object_vars($message), JSON_THROW_ON_ERROR);
    }

    private function described(array $messages): array
    {
        return array_map($this->describe(...), $messages);
    }

    private function lineOf(StartupRefreshOutcome $outcome, string $syncType): array
    {
        $byType = $this->statusAndExpectedBySyncType($outcome);
        self::assertArrayHasKey($syncType, $byType);

        return $byType[$syncType];
    }

    private function lastReadOfLine(StartupRefreshOutcome $outcome, string $syncType): ?string
    {
        $byType = $this->lastReadBySyncType($outcome);
        self::assertArrayHasKey($syncType, $byType);

        return $byType[$syncType];
    }

    private function statusAndExpectedBySyncType(StartupRefreshOutcome $outcome): array
    {
        $byType = [];
        foreach ($outcome->syncs as $sync) {
            $byType[$sync->syncType] = [$sync->status->value, $sync->expected];
        }

        return $byType;
    }

    private function lastReadBySyncType(StartupRefreshOutcome $outcome): array
    {
        $byType = [];
        foreach ($outcome->syncs as $sync) {
            $byType[$sync->syncType] = $sync->lastReadAt?->format('c');
        }

        return $byType;
    }
}
