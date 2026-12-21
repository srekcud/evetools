<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Constant\EveConstants;
use App\Entity\Character;
use App\Entity\User;
use App\Enum\StartupRefreshPolicy;
use App\Enum\StartupRefreshStatus;
use App\Message\SyncCharacterAssets;
use App\Message\SyncCharacterPlanetaryColonies;
use App\Message\SyncCharacterWalletTransactions;
use App\Message\SyncCorporationAssets;
use App\Message\SyncUserBlueprints;
use App\Message\SyncUserIndustryJobs;
use App\Message\SyncUserMiningData;
use App\Repository\CharacterWalletReadingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class StartupRefresh
{
    public const int CORPORATION_BLUEPRINTS_FRESH_FOR_SECONDS = 3600;
    public const int CORPORATION_BLUEPRINTS_CLAIM_TTL_SECONDS = 900;

    private const string CORPORATION_BLUEPRINTS_CLAIM_KEY_PREFIX = 'startup_refresh_corporation_blueprints_claim_';
    private const string PERSONAL_JOBS_SCOPE = 'esi-industry.read_character_jobs.v1';
    private const string PLANETARY_SCOPE = 'esi-planets.manage_planets.v1';
    private const string MINING_SCOPE = 'esi-industry.read_character_mining.v1';
    private const string UTC_DAY_FORMAT = 'Y-m-d';

    private const string CHARACTER_ASSETS = 'character-assets';
    private const string INDUSTRY_JOBS = 'industry-jobs';
    private const string BLUEPRINTS = 'blueprints';
    private const string PLANETARY = 'planetary';
    private const string CORPORATION_ASSETS = 'corporation-assets';
    private const string WALLET_TRANSACTIONS = 'wallet-transactions';
    private const string MINING = 'mining';

    public function __construct(
        private AssetsSyncService $assetsSyncService,
        private CorporationAssetsRefreshGate $corporationAssetsRefreshGate,
        private IndustryJobSyncService $industryJobSyncService,
        private StartupRefreshLastReads $lastReads,
        private CharacterWalletReadingRepository $walletReadingRepository,
        private MessageBusInterface $messageBus,
        private EntityManagerInterface $entityManager,
        private CacheInterface $cache,
        private ClockInterface $clock,
    ) {
    }

    public function run(User $user): StartupRefreshOutcome
    {
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
        if (!$this->applies($user, $now)) {
            return new StartupRefreshOutcome(false, []);
        }

        $user->setStartupRefreshLastRunAt($now);
        $this->entityManager->flush();

        $userId = $user->getId()?->toRfc4122() ?? throw new \LogicException('Cannot refresh the data of a user without id');
        $characters = $user->getCharacters()->getValues();

        return new StartupRefreshOutcome(true, [
            $this->characterAssets($characters),
            $this->industryJobs($user, $userId, $characters, $now),
            $this->blueprints($user, $userId, $characters, $now),
            $this->planetary($user, $characters),
            $this->corporationAssets($user, $userId),
            $this->walletTransactions($user, $characters, $now),
            $this->mining($user, $userId, $characters),
        ]);
    }

    private function applies(User $user, \DateTimeImmutable $now): bool
    {
        return match ($user->getStartupRefreshPolicy()) {
            StartupRefreshPolicy::Never => false,
            StartupRefreshPolicy::Always => true,
            StartupRefreshPolicy::Daily => $this->lastRunDay($user) !== $now->format(self::UTC_DAY_FORMAT),
        };
    }

    private function lastRunDay(User $user): ?string
    {
        return $user->getStartupRefreshLastRunAt()?->setTimezone(new \DateTimeZone('UTC'))->format(self::UTC_DAY_FORMAT);
    }

    /** @param list<Character> $characters */
    private function characterAssets(array $characters): StartupRefreshSync
    {
        $syncable = array_values(array_filter($characters, $this->assetsSyncService->canSync(...)));
        foreach ($syncable as $character) {
            $this->messageBus->dispatch(new SyncCharacterAssets($this->idOf($character)));
        }

        return $this->line(
            self::CHARACTER_ASSETS,
            count($syncable),
            $this->latestOf(array_map(static fn (Character $character): ?\DateTimeImmutable => $character->getLastSyncAt(), $characters)),
        );
    }

    /** @param list<Character> $characters */
    private function industryJobs(User $user, string $userId, array $characters, \DateTimeImmutable $now): StartupRefreshSync
    {
        $lastReadAt = $this->lastReads->ofIndustryJobs($user);
        if ($this->withScope($characters, self::PERSONAL_JOBS_SCOPE) === []) {
            return $this->line(self::INDUSTRY_JOBS, 0, $lastReadAt);
        }

        $this->messageBus->dispatch(new SyncUserIndustryJobs($userId, $this->corporationJobsAreDue($user, $now)));

        return $this->line(self::INDUSTRY_JOBS, 1, $lastReadAt);
    }

    private function corporationJobsAreDue(User $user, \DateTimeImmutable $now): bool
    {
        $corporationIds = $user->getCharacterCorporationIds();
        if ($corporationIds === []) {
            return true;
        }

        $freshSince = $now->modify(sprintf('-%d seconds', IndustryJobSyncService::CORPORATION_JOBS_FRESH_FOR_SECONDS));
        foreach ($corporationIds as $corporationId) {
            $lastReadAt = $this->industryJobSyncService->corporationJobsLastReadAt($corporationId);
            if ($lastReadAt === null || $lastReadAt <= $freshSince) {
                return true;
            }
        }

        return false;
    }

    /** @param list<Character> $characters */
    private function blueprints(User $user, string $userId, array $characters, \DateTimeImmutable $now): StartupRefreshSync
    {
        $lastReadAt = $this->lastReads->ofBlueprints($user);
        if ($this->withScope($characters, EveConstants::CHARACTER_BLUEPRINTS_SCOPE) === []) {
            return $this->line(self::BLUEPRINTS, 0, $lastReadAt);
        }

        $this->messageBus->dispatch(new SyncUserBlueprints($userId, $this->claimedDueCorporationIds($user, $now)));

        return $this->line(self::BLUEPRINTS, 1, $lastReadAt);
    }

    /** @return list<int> */
    private function claimedDueCorporationIds(User $user, \DateTimeImmutable $now): array
    {
        $freshSince = $now->modify(sprintf('-%d seconds', self::CORPORATION_BLUEPRINTS_FRESH_FOR_SECONDS));

        return array_values(array_filter(
            $user->getPlayerCorporationIds(),
            function (int $corporationId) use ($freshSince): bool {
                $lastReadAt = $this->lastReads->ofBlueprintsOfCorporation($corporationId);

                return ($lastReadAt === null || $lastReadAt <= $freshSince) && $this->claimCorporationBlueprints($corporationId);
            },
        ));
    }

    private function claimCorporationBlueprints(int $corporationId): bool
    {
        $claimed = false;
        $this->cache->get(
            self::CORPORATION_BLUEPRINTS_CLAIM_KEY_PREFIX . $corporationId,
            function (ItemInterface $item) use (&$claimed): int {
                $item->expiresAt($this->clock->now()->modify(sprintf('+%d seconds', self::CORPORATION_BLUEPRINTS_CLAIM_TTL_SECONDS)));
                $claimed = true;

                return $this->clock->now()->getTimestamp();
            },
        );

        return $claimed;
    }

    /** @param list<Character> $characters */
    private function planetary(User $user, array $characters): StartupRefreshSync
    {
        $eligible = $this->withScope($characters, self::PLANETARY_SCOPE);
        $lastReadAt = $this->lastReads->ofPlanetaryColonies($user);
        foreach ($eligible as $character) {
            $this->messageBus->dispatch(new SyncCharacterPlanetaryColonies($this->idOf($character)));
        }

        return $this->line(self::PLANETARY, count($eligible), $lastReadAt);
    }

    private function corporationAssets(User $user, string $userId): StartupRefreshSync
    {
        $corporationId = $user->getMainCharacter()?->getCorporationId();
        if ($corporationId === null) {
            return new StartupRefreshSync(self::CORPORATION_ASSETS, StartupRefreshStatus::Unavailable, 0, null);
        }

        $lastReadAt = $this->corporationAssetsRefreshGate->lastSyncedAt($corporationId);
        $director = $this->assetsSyncService->getCorpAssetsCharacter($corporationId);
        if ($director === null) {
            return new StartupRefreshSync(self::CORPORATION_ASSETS, StartupRefreshStatus::Unavailable, 0, $lastReadAt);
        }

        if ($this->corporationAssetsRefreshGate->nextRefreshAt($corporationId) !== null || !$this->corporationAssetsRefreshGate->claim($corporationId)) {
            return new StartupRefreshSync(self::CORPORATION_ASSETS, StartupRefreshStatus::UpToDate, 0, $lastReadAt);
        }

        try {
            $this->messageBus->dispatch(new SyncCorporationAssets($corporationId, $this->idOf($director), $userId));
        } catch (\Throwable $dispatchFailure) {
            $this->corporationAssetsRefreshGate->release($corporationId);

            throw $dispatchFailure;
        }

        return new StartupRefreshSync(self::CORPORATION_ASSETS, StartupRefreshStatus::Started, 1, $lastReadAt);
    }

    /** @param list<Character> $characters */
    private function walletTransactions(User $user, array $characters, \DateTimeImmutable $now): StartupRefreshSync
    {
        $lastReadAt = $this->lastReads->ofWalletTransactions($user);
        $walletCharacters = WalletReadingDueness::walletCharactersById($this->withScope($characters, WalletReadingDueness::WALLET_SCOPE));
        if ($walletCharacters === []) {
            return new StartupRefreshSync(self::WALLET_TRANSACTIONS, StartupRefreshStatus::Unavailable, 0, $lastReadAt);
        }

        $notDue = WalletReadingDueness::notDueAmong(
            $walletCharacters,
            $this->walletReadingRepository->findByCharacters(array_values($walletCharacters)),
            $now,
        );
        $due = array_diff_key($walletCharacters, $notDue);
        if ($due === []) {
            return new StartupRefreshSync(self::WALLET_TRANSACTIONS, StartupRefreshStatus::UpToDate, 0, $lastReadAt);
        }

        foreach ($due as $character) {
            $this->messageBus->dispatch(new SyncCharacterWalletTransactions($this->idOf($character)));
        }

        return new StartupRefreshSync(self::WALLET_TRANSACTIONS, StartupRefreshStatus::Started, count($due), $lastReadAt);
    }

    /** @param list<Character> $characters */
    private function mining(User $user, string $userId, array $characters): StartupRefreshSync
    {
        $lastReadAt = $this->lastReads->ofMining($user);
        if ($this->withScope($characters, self::MINING_SCOPE) === []) {
            return $this->line(self::MINING, 0, $lastReadAt);
        }

        $this->messageBus->dispatch(new SyncUserMiningData($userId));

        return $this->line(self::MINING, 1, $lastReadAt);
    }

    private function line(string $syncType, int $expected, ?\DateTimeImmutable $lastReadAt): StartupRefreshSync
    {
        return new StartupRefreshSync(
            $syncType,
            $expected > 0 ? StartupRefreshStatus::Started : StartupRefreshStatus::Unavailable,
            $expected,
            $lastReadAt,
        );
    }

    /**
     * @param list<Character> $characters
     *
     * @return list<Character>
     */
    private function withScope(array $characters, string $scope): array
    {
        return array_values(array_filter(
            $characters,
            static fn (Character $character): bool => $character->isAuthValid() && $character->getEveToken()?->hasScope($scope) === true,
        ));
    }

    /** @param list<?\DateTimeImmutable> $moments */
    private function latestOf(array $moments): ?\DateTimeImmutable
    {
        $known = array_filter($moments, static fn (?\DateTimeImmutable $moment): bool => $moment !== null);

        return $known === [] ? null : max($known);
    }

    private function idOf(Character $character): string
    {
        return $character->getId()?->toRfc4122() ?? throw new \LogicException('Cannot refresh the data of a character without id');
    }
}
