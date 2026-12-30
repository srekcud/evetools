<?php

declare(strict_types=1);

namespace App\Service\Account;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PostHogPersonEraser
{
    private const string BULK_DELETE_URL = 'https://eu.posthog.com/api/projects/%s/persons/bulk_delete/';
    private const int REQUEST_TIMEOUT_SECONDS = 10;
    private const int ACCEPTED_STATUS = 202;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly string $personalApiKey,
        private readonly string $projectId,
    ) {
    }

    public function erase(string $userId): void
    {
        $personalApiKey = trim($this->personalApiKey);
        $projectId = trim($this->projectId);
        if ($personalApiKey === '' || $projectId === '') {
            $this->logger->warning('PostHog is not configured, the person of deleted account {userId} is not deleted', ['userId' => $userId]);

            return;
        }

        try {
            $response = $this->httpClient->request('POST', sprintf(self::BULK_DELETE_URL, rawurlencode($projectId)), [
                'auth_bearer' => $personalApiKey,
                'json' => [
                    'distinct_ids' => [$userId],
                    'delete_events' => true,
                    'delete_recordings' => true,
                ],
                'timeout' => self::REQUEST_TIMEOUT_SECONDS,
            ]);
            $status = $response->getStatusCode();
            if ($status !== self::ACCEPTED_STATUS) {
                throw $this->failure($userId, sprintf('PostHog answered %d', $status));
            }

            if (($response->toArray()['deletion_errors'] ?? []) !== []) {
                throw $this->failure($userId, 'PostHog reported deletion errors');
            }
        } catch (ExceptionInterface $exception) {
            throw $this->failure($userId, $exception->getMessage());
        }
    }

    private function failure(string $userId, string $reason): PostHogDeletionFailedException
    {
        $this->logger->error('PostHog person of deleted account {userId} could not be deleted: {reason}', [
            'userId' => $userId,
            'reason' => $reason,
        ]);

        return new PostHogDeletionFailedException($reason);
    }
}
