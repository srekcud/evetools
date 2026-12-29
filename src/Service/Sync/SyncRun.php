<?php

declare(strict_types=1);

namespace App\Service\Sync;

use App\Entity\Character;
use App\Service\Mercure\MercurePublisherService;
use Psr\Log\LoggerInterface;

class SyncRun
{
    /** @var list<string> */
    private array $stepErrors = [];

    /**
     * @param list<string> $recipientUserIds
     */
    public function __construct(
        private readonly MercurePublisherService $mercurePublisher,
        private readonly LoggerInterface $logger,
        private readonly array $recipientUserIds,
        private readonly string $syncType,
    ) {
    }

    public function progress(int $percent, string $message): void
    {
        foreach ($this->recipientUserIds as $userId) {
            $this->mercurePublisher->syncProgress($userId, $this->syncType, $percent, $message);
        }
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function complete(string $message, ?array $data = null): void
    {
        foreach ($this->recipientUserIds as $userId) {
            $this->mercurePublisher->syncCompleted($userId, $this->syncType, $message, $data);
        }
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function fail(string $message, ?array $data = null): void
    {
        foreach ($this->recipientUserIds as $userId) {
            $this->mercurePublisher->syncError($userId, $this->syncType, $message, $data);
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T                      $work
     * @param (\Closure(\Throwable): string)|null $describeFailure
     *
     * @return T
     */
    public function guard(\Closure $work, ?\Closure $describeFailure = null): mixed
    {
        try {
            return $work();
        } catch (\Throwable $failure) {
            $this->fail($describeFailure === null ? $failure->getMessage() : $describeFailure($failure));

            throw $failure;
        }
    }

    /**
     * @param \Closure(): mixed                 $work
     * @param (\Closure(\Throwable): void)|null $onFailure
     */
    public function attempt(\Closure $work, ?\Closure $onFailure = null): bool
    {
        try {
            $work();
        } catch (\Throwable $failure) {
            $this->fail($failure->getMessage());
            if ($onFailure !== null) {
                $onFailure($failure);
            }

            return false;
        }

        return true;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T|CharacterSyncFailure
     */
    public function isolateCharacter(Character $character, string $logMessage, \Closure $read): mixed
    {
        try {
            return $read();
        } catch (\Throwable $throwable) {
            $failure = CharacterSyncFailure::fromThrowable($character, $throwable);
            $this->logger->warning($logMessage, $failure->logContext($throwable->getMessage()));

            return $failure;
        }
    }

    /**
     * @param \Closure(): void $work
     */
    public function step(int $percent, string $progressMessage, string $stepName, string $logMessage, \Closure $work): void
    {
        $this->progress($percent, $progressMessage);

        try {
            $work();
        } catch (\Throwable $failure) {
            $this->stepErrors[] = $stepName . ': ' . $failure->getMessage();
            $this->logger->error($logMessage, ['error' => $failure->getMessage()]);
        }
    }

    /**
     * @param list<string> $errors
     */
    public function addStepErrors(array $errors): void
    {
        array_push($this->stepErrors, ...$errors);
    }

    /**
     * @return list<string>
     */
    public function stepErrors(): array
    {
        return $this->stepErrors;
    }
}
