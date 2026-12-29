<?php

declare(strict_types=1);

namespace App\State\Provider\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminStatsResource;
use App\ApiResource\Admin\AdminCharacterDto;
use App\ApiResource\Admin\CharacterToRepairDto;
use App\ApiResource\Admin\EsiLimitedFamilyDto;
use App\ApiResource\Admin\EsiLimitedHourDto;
use App\ApiResource\Admin\EsiRateLimitGroupDto;
use App\ApiResource\Admin\MercureCookieUserDto;
use App\ApiResource\Admin\ModuleActiveUsersDto;
use App\ApiResource\Admin\PveCorporationStatsDto;
use App\ApiResource\Admin\SchedulerHealthEntryDto;
use App\ApiResource\Admin\SchedulerHealthRunDto;
use App\Entity\User;
use App\Repository\SdeBuildStateRepository;
use App\Security\AdminCharacterEntry;
use App\Security\AdminCharacterLister;
use App\Security\AdminChecker;
use App\Service\Account\AuthenticatedUser;
use App\Service\Admin\AdminService;
use App\Service\Admin\CharacterRepairLister;
use App\Service\Admin\CharacterToRepair;
use App\Service\ESI\Dto\EsiErrorBudgetFamilyCount;
use App\Service\ESI\Dto\EsiErrorBudgetHourCount;
use App\Service\ESI\Dto\EsiRateLimitGroupSnapshot;
use App\Service\ESI\EsiErrorBudget;
use App\Service\ESI\EsiRateLimitBudget;
use App\Service\Mercure\MercureCookieSizeMonitor;
use App\Service\Mercure\MercureCookieUsage;
use App\Service\Sde\SdeBuildStatusResolver;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProviderInterface<AdminStatsResource>
 */
class AdminStatsProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthenticatedUser $authenticatedUser,
        private readonly AdminService $adminService,
        private readonly AdminChecker $adminChecker,
        private readonly EsiErrorBudget $errorBudget,
        private readonly MercureCookieSizeMonitor $mercureCookieMonitor,
        private readonly CharacterRepairLister $characterRepairLister,
        private readonly AdminCharacterLister $adminCharacterLister,
        private readonly SdeBuildStateRepository $sdeBuildStateRepository,
        private readonly SdeBuildStatusResolver $sdeBuildStatusResolver,
        private readonly EsiRateLimitBudget $rateLimitBudget = new EsiRateLimitBudget(new ArrayAdapter()),
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminStatsResource
    {
        $user = $this->authenticatedUser->require();

        $this->checkAdminAccess($user);

        $stats = $this->adminService->getStats();

        $resource = new AdminStatsResource();

        // Users
        $resource->users->total = $stats['users']['total'] ?? 0;
        $resource->users->valid = $stats['users']['valid'] ?? 0;
        $resource->users->invalid = $stats['users']['invalid'] ?? 0;
        $resource->users->activeLastWeek = $stats['users']['activeLastWeek'] ?? 0;
        $resource->users->activeLastMonth = $stats['users']['activeLastMonth'] ?? 0;

        // Characters
        $resource->characters->total = $stats['characters']['total'] ?? 0;
        $resource->characters->withValidTokens = $stats['characters']['withValidTokens'] ?? 0;
        $resource->characters->needingSync = $stats['characters']['needingSync'] ?? 0;
        $resource->characters->activeSyncScope = $stats['characters']['activeSyncScope'] ?? 0;

        // Tokens
        $resource->tokens->total = $stats['tokens']['total'] ?? 0;
        $resource->tokens->expired = $stats['tokens']['expired'] ?? 0;
        $resource->tokens->expiring24h = $stats['tokens']['expiring24h'] ?? 0;
        $resource->tokens->healthy = $stats['tokens']['healthy'] ?? 0;

        // Assets
        $resource->assets->totalItems = $stats['assets']['totalItems'] ?? 0;
        $resource->assets->personalAssets = $stats['assets']['personalAssets'] ?? 0;
        $resource->assets->corporationAssets = $stats['assets']['corporationAssets'] ?? 0;

        // Industry
        $resource->industry->activeProjects = $stats['industry']['activeProjects'] ?? 0;
        $resource->industry->completedProjects = $stats['industry']['completedProjects'] ?? 0;

        // Industry Jobs
        $resource->industryJobs->activeJobs = $stats['industryJobs']['activeJobs'] ?? 0;
        $resource->industryJobs->completedRecently = $stats['industryJobs']['completedRecently'] ?? 0;
        $resource->industryJobs->lastSync = $stats['industryJobs']['lastSync'] ?? null;

        // Syncs
        $resource->syncs->lastAssetSync = $stats['syncs']['lastAssetSync'] ?? null;
        $resource->syncs->lastIndustrySync = $stats['syncs']['lastIndustrySync'] ?? null;
        $resource->syncs->structuresCached = $stats['syncs']['structuresCached'] ?? 0;
        $resource->syncs->ansiblexCount = $stats['syncs']['ansiblexCount'] ?? 0;
        $resource->syncs->walletTransactionCount = $stats['syncs']['walletTransactionCount'] ?? 0;
        $resource->syncs->lastWalletSync = $stats['syncs']['lastWalletSync'] ?? null;
        $resource->syncs->lastMiningSync = $stats['syncs']['lastMiningSync'] ?? null;

        // PVE
        $resource->pve->totalIncome30d = $stats['pve']['totalIncome30d'] ?? 0.0;
        $resource->pve->byCorporation = array_map(
            fn(array $corp) => new PveCorporationStatsDto(
                $corp['corporationId'] ?? 0,
                $corp['corporationName'] ?? '',
                $corp['total'] ?? 0.0
            ),
            $stats['pve']['byCorporation'] ?? []
        );

        // Notifications
        $resource->notifications->total = $stats['notifications']['total'] ?? 0;
        $resource->notifications->unread = $stats['notifications']['unread'] ?? 0;
        $resource->notifications->pushSubscriptions = $stats['notifications']['pushSubscriptions'] ?? 0;
        $resource->notifications->preferences = $stats['notifications']['preferences'] ?? 0;

        // Market
        $resource->market->historyTypes = $stats['market']['historyTypes'] ?? 0;
        $resource->market->historyEntries = $stats['market']['historyEntries'] ?? 0;
        $resource->market->alertsActive = $stats['market']['alertsActive'] ?? 0;
        $resource->market->alertsTriggered = $stats['market']['alertsTriggered'] ?? 0;
        $resource->market->favorites = $stats['market']['favorites'] ?? 0;

        $resource->moduleActiveUsers = array_map(
            static fn (array $row): ModuleActiveUsersDto => new ModuleActiveUsersDto(
                $row['module'],
                $row['activeLast7Days'],
                $row['activeLast30Days'],
            ),
            $stats['moduleActiveUsers'] ?? [],
        );

        // Scheduler Health
        $resource->schedulerHealth = array_map(
            fn(array $entry) => new SchedulerHealthEntryDto(
                $entry['type'] ?? '',
                $entry['status'] ?? 'unknown',
                $entry['health'] ?? 'unknown',
                $entry['started_at'] ?? null,
                $entry['completed_at'] ?? null,
                $entry['message'] ?? null,
                $entry['expected_interval'],
                $entry['on_demand'],
                $entry['triggerable'],
                array_map(
                    static fn (array $run) => new SchedulerHealthRunDto(
                        $run['started_at'],
                        $run['completed_at'],
                        $run['status'],
                        $run['message'],
                        $run['stuck'],
                    ),
                    $entry['runs'],
                ),
                $entry['success_rate_24h'],
            ),
            $stats['schedulerHealth'] ?? []
        );

        $this->fillEsiErrorBudget($resource);
        $this->fillEsiRateLimits($resource);
        $this->fillMercureCookie($resource);
        $this->fillSdeBuild($resource);
        $this->fillCharactersToRepair($resource);
        $this->fillAdminCharacters($resource);

        return $resource;
    }

    private function fillCharactersToRepair(AdminStatsResource $resource): void
    {
        $entries = $this->characterRepairLister->all();

        $resource->charactersToRepair->count = count($entries);
        $resource->charactersToRepair->characters = array_map(
            static fn (CharacterToRepair $entry): CharacterToRepairDto => new CharacterToRepairDto(
                $entry->eveCharacterId,
                $entry->characterName,
                $entry->userId,
                $entry->userLastLoginAt,
                $entry->state->value,
                $entry->missingScopes,
                $entry->sinceAt,
            ),
            $entries,
        );
    }

    private function fillAdminCharacters(AdminStatsResource $resource): void
    {
        $entries = $this->adminCharacterLister->all();

        $resource->adminCharacters->count = count($entries);
        $resource->adminCharacters->characters = array_map(
            static fn (AdminCharacterEntry $entry): AdminCharacterDto => new AdminCharacterDto(
                $entry->eveCharacterId,
                $entry->characterName,
                $entry->hasUser,
            ),
            $entries,
        );
    }

    private function fillSdeBuild(AdminStatsResource $resource): void
    {
        $state = $this->sdeBuildStateRepository->current();
        $block = $resource->sdeBuild;

        $block->status = $this->sdeBuildStatusResolver->resolve($state)->value;
        $block->importedBuildNumber = $state->getImportedBuildNumber();
        $block->importedReleaseDate = $state->getImportedReleaseDate()?->format(\DateTimeInterface::ATOM);
        $block->importedAt = $state->getImportedAt()?->format(\DateTimeInterface::ATOM);
        $block->latestBuildNumber = $state->getLatestBuildNumber();
        $block->latestReleaseDate = $state->getLatestReleaseDate()?->format(\DateTimeInterface::ATOM);
        $block->latestCheckedAt = $state->getLatestCheckedAt()?->format(\DateTimeInterface::ATOM);
    }

    private function fillMercureCookie(AdminStatsResource $resource): void
    {
        $usages = $this->mercureCookieMonitor->usersNearLimit();
        $mercureCookie = $resource->mercureCookie;

        $mercureCookie->limitBytes = MercureCookieSizeMonitor::BROWSER_COOKIE_LIMIT_BYTES;
        $mercureCookie->warningThresholdBytes = $this->mercureCookieMonitor->warningThresholdBytes();
        $mercureCookie->nearLimitCount = count($usages);
        $mercureCookie->users = array_map(
            static fn (MercureCookieUsage $usage): MercureCookieUserDto => new MercureCookieUserDto($usage->userId, $usage->mainCharacterName, $usage->cookieBytes, $usage->topicCount),
            $usages,
        );
    }

    private function fillEsiErrorBudget(AdminStatsResource $resource): void
    {
        $snapshot = $this->errorBudget->snapshot();
        $budget = $resource->esiErrorBudget;

        $budget->remain = $snapshot->remain;
        $budget->resetSeconds = $snapshot->resetSeconds;
        $budget->observedAt = $snapshot->observedAt;
        $budget->windowEndsAt = $snapshot->windowEndsAt;
        $budget->level = $snapshot->level;
        $budget->limited420 = $snapshot->limited420;
        $budget->limited429 = $snapshot->limited429;
        $budget->hoursNotRead = $snapshot->hoursNotRead;
        $budget->byFamily = array_map(
            static fn (EsiErrorBudgetFamilyCount $family): EsiLimitedFamilyDto => new EsiLimitedFamilyDto($family->family, $family->limited420, $family->limited429),
            $snapshot->byFamily,
        );
        $budget->hourly = array_map(
            static fn (EsiErrorBudgetHourCount $hour): EsiLimitedHourDto => new EsiLimitedHourDto($hour->hour, $hour->limited420, $hour->limited429),
            $snapshot->hourly,
        );
    }

    private function fillEsiRateLimits(AdminStatsResource $resource): void
    {
        $groups = $this->rateLimitBudget->snapshot();
        $resource->esiRateLimitsRead = $groups !== null;
        $resource->esiRateLimits = array_map(
            static fn (EsiRateLimitGroupSnapshot $group): EsiRateLimitGroupDto => new EsiRateLimitGroupDto(
                $group->group,
                $group->remaining,
                $group->limit,
                $group->windowSeconds,
                $group->observedAt,
                $group->level,
            ),
            $groups ?? [],
        );
    }

    private function checkAdminAccess(User $user): void
    {
        if (!$this->adminChecker->isAdmin($user)) {
            throw new AccessDeniedHttpException('Forbidden');
        }
    }
}
