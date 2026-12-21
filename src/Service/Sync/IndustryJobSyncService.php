<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\CachedIndustryJob;
use App\Entity\Character;
use App\Entity\EveToken;
use App\Entity\Notification;
use App\Entity\User;
use App\Exception\EsiApiException;
use App\Repository\CachedIndustryJobRepository;
use App\Repository\IndustryProjectJobMatchRepository;
use App\Repository\Sde\InvTypeRepository;
use App\Service\ESI\CharacterService;
use App\Service\ESI\EsiClient;
use App\Service\Industry\Project\DerivedContributionService;
use App\Service\Industry\Project\OpenProjectsJobMatcher;
use App\Service\Mercure\MercurePublisherService;
use App\Service\Notification\NotificationDispatcher;
use App\Service\UnknownTypeName;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

class IndustryJobSyncService
{
    private const int FORBIDDEN_STATUS_CODE = 403;

    private const string PERSONAL_JOBS_SCOPE = 'esi-industry.read_character_jobs.v1';

    private const array COMPLETED_STATUSES = [CachedIndustryJob::STATUS_READY, CachedIndustryJob::STATUS_DELIVERED];

    private const string CORPORATION_JOBS_CACHE_KEY_PREFIX = 'industry_corporation_jobs_';

    private const string CORPORATION_JOBS_READ_AT_CACHE_KEY_PREFIX = 'industry_corporation_jobs_read_at_';

    public const int CORPORATION_JOBS_FRESH_FOR_SECONDS = 1800;

    public function __construct(
        private readonly EsiClient $esiClient,
        private readonly CachedIndustryJobRepository $jobRepository,
        private readonly InvTypeRepository $invTypeRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly MercurePublisherService $mercurePublisher,
        private readonly IndustryProjectJobMatchRepository $jobMatchRepository,
        private readonly NotificationDispatcher $notificationDispatcher,
        private readonly CacheItemPoolInterface $esiCache,
        private readonly CharacterService $characterService,
        private readonly DerivedContributionService $derivedContributionService,
        private readonly OpenProjectsJobMatcher $openProjectsJobMatcher,
    ) {
    }

    public function syncUserJobs(User $user, bool $includeCorporationJobs = true): void
    {
        $userId = $user->getId()?->toRfc4122() ?? throw new \LogicException('Cannot sync industry jobs of a user without id');

        $this->mercurePublisher->syncStarted($userId, 'industry-jobs', 'Fetching industry jobs...');

        try {
            $characters = $user->getCharacters();
            $characterCount = count($characters);
            $statusesByJobId = [];
            $failures = [];
            $processedCount = 0;

            foreach ($characters as $character) {
                $outcome = $this->syncCharacterOfUser($character, $user, $includeCorporationJobs);
                if ($outcome instanceof CharacterSyncFailure) {
                    $failures[] = $outcome->toArray();
                } else {
                    $statusesByJobId = array_replace($statusesByJobId, $outcome);
                }

                $processedCount++;
                $this->mercurePublisher->syncProgress(
                    $userId,
                    'industry-jobs',
                    intdiv(100 * $processedCount, $characterCount),
                    sprintf('%d/%d characters processed', $processedCount, $characterCount),
                );
            }

            $this->openProjectsJobMatcher->matchOpenProjectsOf($user);

            $message = self::jobCountsMessage(self::jobCounts($statusesByJobId));
            if ($failures !== []) {
                $message .= sprintf(', %d characters not synced', count($failures));
            }
            $this->mercurePublisher->syncCompleted($userId, 'industry-jobs', $message, [
                ...self::jobCounts($statusesByJobId),
                'failedCharacters' => $failures,
            ]);
        } catch (\Throwable $e) {
            $this->mercurePublisher->syncError($userId, 'industry-jobs', $e->getMessage());
            throw $e;
        }
    }

    public function corporationJobsLastReadAt(int $corporationId): ?\DateTimeImmutable
    {
        $readAtItem = $this->esiCache->getItem(self::CORPORATION_JOBS_READ_AT_CACHE_KEY_PREFIX . $corporationId);
        if (!$readAtItem->isHit()) {
            return null;
        }

        return (new \DateTimeImmutable())->setTimestamp($readAtItem->get());
    }

    public function syncCharacterJobs(Character $character): void
    {
        $token = $character->getEveToken();
        if ($token === null) {
            return;
        }

        $user = $character->getUser();
        $userId = $user?->getId()?->toRfc4122();

        // Notify sync started
        if ($userId !== null) {
            $this->mercurePublisher->syncStarted($userId, 'industry-jobs', 'Fetching industry jobs...');
        }

        try {
            $counts = self::jobCounts($this->syncJobsOfCharacter($character, $token, $user));

            if ($userId !== null) {
                $this->mercurePublisher->syncCompleted($userId, 'industry-jobs', self::jobCountsMessage($counts), $counts);
            }
        } catch (\Throwable $e) {
            if ($userId !== null) {
                $this->mercurePublisher->syncError($userId, 'industry-jobs', $e->getMessage());
            }
            throw $e;
        }
    }

    /** @return array<int, string>|CharacterSyncFailure */
    private function syncCharacterOfUser(Character $character, User $user, bool $includeCorporationJobs): array|CharacterSyncFailure
    {
        $token = $character->getEveToken();
        if ($token === null) {
            return CharacterSyncFailure::missingToken($character);
        }
        if (!$token->hasScope(self::PERSONAL_JOBS_SCOPE)) {
            return CharacterSyncFailure::missingScope($character);
        }

        try {
            return $this->syncJobsOfCharacter($character, $token, $user, $includeCorporationJobs);
        } catch (\Throwable $e) {
            $failure = CharacterSyncFailure::fromThrowable($character, $e);
            $this->logger->warning('Failed to sync jobs for character', $failure->logContext($e->getMessage()));

            return $failure;
        }
    }

    /** @return array<int, string> */
    private function syncJobsOfCharacter(Character $character, EveToken $token, ?User $user, bool $includeCorporationJobs = true): array
    {
        $character->updateAffiliation($this->characterService->getCharacterInfo($character->getEveCharacterId()));

        $allJobs = [];

        // Sync personal jobs
        $personalJobsUnknown = !$token->hasScope(self::PERSONAL_JOBS_SCOPE);
        if (!$personalJobsUnknown) {
            $characterId = $character->getEveCharacterId();
            $personalJobs = $this->esiClient->get(
                "/characters/{$characterId}/industry/jobs/?include_completed=true",
                $token,
            );
            $allJobs = array_merge($allJobs, $personalJobs);
        }

        $corporationJobsUnknown = false;
        if ($token->hasScope('esi-industry.read_corporation_jobs.v1') && !$includeCorporationJobs) {
            $corporationJobsUnknown = true;
        } elseif ($token->hasScope('esi-industry.read_corporation_jobs.v1')) {
            try {
                $allJobs = array_merge($this->corporationJobs($character->getCorporationId(), $token), $allJobs);
            } catch (EsiApiException $e) {
                if ($e->statusCode !== self::FORBIDDEN_STATUS_CODE) {
                    throw $e;
                }
                $corporationJobsUnknown = true;
                $this->logger->warning('Corporation jobs forbidden, delivered marking skipped', [
                    'characterName' => $character->getName(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Deduplicate by job_id (in case a personal job is also in corp jobs)
        $jobsByJobId = [];
        foreach ($allJobs as $jobData) {
            $jobsByJobId[$jobData['job_id']] = $jobData;
        }

        // Build a lookup of EVE character ID → Character entity for installer attribution
        $installerLookup = [];
        if ($user !== null) {
            foreach ($user->getCharacters() as $userChar) {
                $installerLookup[$userChar->getEveCharacterId()] = $userChar;
            }
        }

        // Track which ESI job IDs belong to the user's characters (not corpmates)
        $syncedJobsByJobId = [];
        $playerJobsByJobId = [];

        foreach ($jobsByJobId as $jobData) {
            // Resolve the actual installer character — skip jobs from corpmates
            $installerId = $jobData['installer_id'] ?? null;
            if ($installerId === null || !isset($installerLookup[$installerId])) {
                // Job belongs to a corpmate, not one of the user's characters — skip
                continue;
            }
            $playerJobsByJobId[$jobData['job_id']] = $jobData;
        }

        foreach ($playerJobsByJobId as $jobData) {
            $installerCharacter = $installerLookup[$jobData['installer_id']];

            $existing = $this->jobRepository->findByJobId($jobData['job_id']);

            if ($existing !== null) {
                // Update existing job - fix character attribution
                $existing->setCharacter($installerCharacter);
                $existing->setStatus($jobData['status']);
                $existing->setBlueprintId($jobData['blueprint_id'] ?? null);
                $existing->setStationId($jobData['facility_id'] ?? $jobData['station_id'] ?? null);
                $existing->setBlueprintLocationId($jobData['blueprint_location_id'] ?? null);
                $existing->setOutputLocationId($jobData['output_location_id'] ?? null);
                $existing->setEndDate(new \DateTimeImmutable($jobData['end_date']));
                $existing->setProductTypeId($jobData['product_type_id'] ?? null);
                $existing->setRuns($jobData['runs']);
                $existing->setSuccessfulRuns($jobData['successful_runs'] ?? null);
                $existing->setCost(self::esiCost($jobData));
                $existing->setCachedAt(new \DateTimeImmutable());
                $syncedJobsByJobId[$jobData['job_id']] = $existing;
                continue;
            }

            $job = new CachedIndustryJob();
            $job->setCharacter($installerCharacter);
            $job->setJobId($jobData['job_id']);
            $job->setActivityId($jobData['activity_id']);
            $job->setBlueprintTypeId($jobData['blueprint_type_id']);
            $job->setBlueprintId($jobData['blueprint_id'] ?? null);
            $job->setProductTypeId($jobData['product_type_id'] ?? null);
            $job->setRuns($jobData['runs']);
            $job->setSuccessfulRuns($jobData['successful_runs'] ?? null);
            $job->setCost(self::esiCost($jobData));
            $job->setStatus($jobData['status']);
            $job->setStationId($jobData['facility_id'] ?? $jobData['station_id'] ?? null);
            $job->setBlueprintLocationId($jobData['blueprint_location_id'] ?? null);
            $job->setOutputLocationId($jobData['output_location_id'] ?? null);
            $job->setStartDate(new \DateTimeImmutable($jobData['start_date']));
            $job->setEndDate(new \DateTimeImmutable($jobData['end_date']));
            if ($jobData['status'] === CachedIndustryJob::STATUS_DELIVERED) {
                $job->setCompletionNotifiedAt(new \DateTimeImmutable());
            }

            $this->entityManager->persist($job);
            $syncedJobsByJobId[$jobData['job_id']] = $job;
        }

        if (!$personalJobsUnknown && !$corporationJobsUnknown) {
            $now = new \DateTimeImmutable();
            foreach ($this->jobRepository->findActiveJobsByCharacter($character) as $dbJob) {
                $jobId = $dbJob->getJobId();
                if (isset($jobsByJobId[$jobId]) || $dbJob->getStatus() === CachedIndustryJob::STATUS_PAUSED) {
                    continue;
                }
                $endedInGame = $dbJob->getEndDate() <= $now;
                $dbJob->setStatus($endedInGame ? CachedIndustryJob::STATUS_DELIVERED : CachedIndustryJob::STATUS_CANCELLED);
                $dbJob->setCachedAt($now);
                if ($endedInGame) {
                    $dbJob->setCompletionNotifiedAt($now);
                }
                $syncedJobsByJobId[$jobId] = $dbJob;
                $this->logger->info($endedInGame ? 'Stale industry job marked as delivered' : 'Industry job missing from ESI before its end date marked as cancelled', [
                    'jobId' => $jobId,
                    'characterName' => $character->getName(),
                    'endDate' => $dbJob->getEndDate()->format('c'),
                ]);
            }
        }

        $linesOfSyncedJobs = [];
        foreach ($this->jobMatchRepository->findByEsiJobIds(array_keys($syncedJobsByJobId)) as $jobMatch) {
            $jobMatch->copyJobState($syncedJobsByJobId[$jobMatch->getEsiJobId()]);
            $linesOfSyncedJobs[spl_object_id($jobMatch->getBomLine())] = $jobMatch->getBomLine();
        }
        foreach ($linesOfSyncedJobs as $line) {
            $this->derivedContributionService->refreshLine($line);
        }

        $jobIdsToNotify = array_keys(array_filter(
            $syncedJobsByJobId,
            static fn (CachedIndustryJob $job): bool => $job->getCompletionNotifiedAt() === null
                && in_array($job->getStatus(), self::COMPLETED_STATUSES, true),
        ));

        $this->entityManager->flush();

        $this->logger->info('Industry jobs synced', [
            'characterName' => $character->getName(),
            'jobCount' => count($jobsByJobId),
        ]);

        $userId = $user?->getId()?->toRfc4122();
        if ($user !== null && $userId !== null) {
            $notifiedJobs = $this->sendCompletionNotifications($user, $userId, array_map(
                static fn (int $jobId): array => $jobsByJobId[$jobId],
                $jobIdsToNotify,
            ));
            $this->notifyProjectProgress($userId, $notifiedJobs);
        }

        return array_map(static fn (array $job): string => $job['status'], $playerJobsByJobId);
    }

    /**
     * @param array<int, string> $statusesByJobId
     *
     * @return array{total: int, active: int, ready: int}
     */
    private static function jobCounts(array $statusesByJobId): array
    {
        return [
            'total' => count($statusesByJobId),
            'active' => count(array_keys($statusesByJobId, CachedIndustryJob::STATUS_ACTIVE, true)),
            'ready' => count(array_keys($statusesByJobId, CachedIndustryJob::STATUS_READY, true)),
        ];
    }

    /** @param array{total: int, active: int, ready: int} $counts */
    private static function jobCountsMessage(array $counts): string
    {
        return sprintf('%d active jobs, %d ready to deliver', $counts['active'], $counts['ready']);
    }

    /**
     * @param list<array<string, mixed>> $jobsToNotify
     *
     * @return list<array<string, mixed>>
     */
    private function sendCompletionNotifications(User $user, string $userId, array $jobsToNotify): array
    {
        $notifiedJobs = [];
        foreach ($jobsToNotify as $jobData) {
            if (!$this->jobRepository->claimCompletionNotification($jobData['job_id'], new \DateTimeImmutable())) {
                continue;
            }
            try {
                $this->sendCompletionNotification($user, $userId, $jobData);
            } catch (\Throwable $sendFailure) {
                $this->jobRepository->releaseCompletionNotification($jobData['job_id']);
                throw $sendFailure;
            }
            $notifiedJobs[] = $jobData;
        }

        return $notifiedJobs;
    }

    /** @param array<string, mixed> $jobData */
    private function sendCompletionNotification(User $user, string $userId, array $jobData): void
    {
        $productTypeId = $jobData['product_type_id'] ?? null;
        $productName = $productTypeId !== null ? $this->getTypeName($productTypeId) : null;
        $displayedTypeId = $productTypeId ?? $jobData['blueprint_type_id'];
        $displayedName = $productTypeId !== null ? $productName : $this->getTypeName($displayedTypeId);
        $productLabel = $displayedName ?? UnknownTypeName::label($displayedTypeId);
        $activityName = $this->getActivityName($jobData['activity_id']);
        $notificationData = [
            'jobId' => $jobData['job_id'],
            'productTypeId' => $productTypeId,
            'productName' => $productName,
            'runs' => $jobData['runs'],
            'activityId' => $jobData['activity_id'],
        ];
        $this->mercurePublisher->publishSyncProgress(
            $userId,
            'industry-job-completed',
            'notification',
            null,
            sprintf('%s - %s completed!', $productLabel, $activityName),
            $notificationData,
        );
        $this->notificationDispatcher->dispatch(
            $user,
            Notification::CATEGORY_INDUSTRY,
            Notification::LEVEL_SUCCESS,
            sprintf('Job completed: %s', $productLabel),
            sprintf(
                '%s %s (%dx) %s',
                $productLabel,
                $activityName,
                $jobData['runs'],
                $jobData['status'] === CachedIndustryJob::STATUS_DELIVERED ? 'delivered' : 'ready to deliver',
            ),
            $notificationData,
            '/industry',
        );
    }

    /** @param array<string, mixed> $jobData */
    private static function esiCost(array $jobData): ?float
    {
        return isset($jobData['cost']) ? (float) $jobData['cost'] : null;
    }

    private function getTypeName(int $typeId): ?string
    {
        return $this->invTypeRepository->find($typeId)?->getTypeName();
    }

    private function getActivityName(int $activityId): string
    {
        return match ($activityId) {
            1 => 'Manufacturing',
            3 => 'TE Research',
            4 => 'ME Research',
            5 => 'Copying',
            7 => 'Reverse Engineering',
            8 => 'Invention',
            9 => 'Reactions',
            11 => 'Reactions',
            default => "Activity #{$activityId}",
        };
    }

    /**
     * @return array<mixed>
     */
    private function corporationJobs(int $corporationId, EveToken $token): array
    {
        $cacheItem = $this->esiCache->getItem(self::CORPORATION_JOBS_CACHE_KEY_PREFIX . $corporationId);
        if ($cacheItem->isHit()) {
            return $cacheItem->get();
        }

        $response = $this->esiClient->getPaginatedWithExpiry(
            "/corporations/{$corporationId}/industry/jobs/?include_completed=true",
            $token,
        );
        if ($response->expiresAt !== null) {
            $this->esiCache->save($cacheItem->set($response->items)->expiresAt($response->expiresAt));
            $this->esiCache->save(
                $this->esiCache->getItem(self::CORPORATION_JOBS_READ_AT_CACHE_KEY_PREFIX . $corporationId)
                    ->set(time())
                    ->expiresAfter(self::CORPORATION_JOBS_FRESH_FOR_SECONDS),
            );
        }

        return $response->items;
    }

    /** @param list<array<string, mixed>> $completedJobs */
    private function notifyProjectProgress(string $userId, array $completedJobs): void
    {
        if (empty($completedJobs)) {
            return;
        }

        $esiJobIds = array_map(fn($j) => $j['job_id'], $completedJobs);
        $matches = $this->jobMatchRepository->findByEsiJobIds($esiJobIds);

        if (empty($matches)) {
            return;
        }

        // Group by project
        $projectUpdates = [];
        foreach ($matches as $match) {
            $line = $match->getBomLine();
            $project = $line->getProject();
            $projectId = $project->getId()->toRfc4122();
            if (!isset($projectUpdates[$projectId])) {
                $projectUpdates[$projectId] = [
                    'projectName' => $project->getName(),
                    'completedSteps' => [],
                ];
            }
            $productTypeId = $line->getTypeId();
            $projectUpdates[$projectId]['completedSteps'][] = $this->getTypeName($productTypeId) ?? UnknownTypeName::label($productTypeId);
        }

        foreach ($projectUpdates as $projectId => $update) {
            $productNames = implode(', ', $update['completedSteps']);
            $this->mercurePublisher->publishSyncProgress(
                $userId,
                'industry-project',
                'notification',
                null,
                sprintf('Project "%s": %s completed', $update['projectName'], $productNames),
                [
                    'projectId' => $projectId,
                    'completedSteps' => $update['completedSteps'],
                ],
            );
        }
    }
}
