<?php

declare(strict_types=1);

namespace App\Service\Pve;

use App\Dto\Pve\ScanReadFailure;
use App\Enum\ScanReadFailureReason;
use App\Exception\EsiApiException;
use App\Exception\EveAuthRequiredException;

final class ScanReadFailures
{
    private const HTTP_ERROR_LIMITED = 420;
    private const HTTP_RATE_LIMITED = 429;
    private const NETWORK_ERROR_STATUS = 0;

    /** @var list<ScanReadFailure> */
    private array $failures = [];

    private bool $rateLimited = false;

    public function record(\Throwable $failure, string $characterName, ?int $contractId = null): void
    {
        $httpStatus = null;

        if ($failure instanceof EsiApiException) {
            $reason = ScanReadFailureReason::EsiError;
            $httpStatus = $failure->statusCode === self::NETWORK_ERROR_STATUS ? null : $failure->statusCode;
            $this->rateLimited = $this->rateLimited
                || in_array($failure->statusCode, [self::HTTP_ERROR_LIMITED, self::HTTP_RATE_LIMITED], true);
        } elseif ($failure instanceof EveAuthRequiredException) {
            $reason = ScanReadFailureReason::AuthRequired;
        } else {
            $reason = ScanReadFailureReason::UnexpectedError;
        }

        $this->failures[] = new ScanReadFailure($characterName, $contractId, $reason, $httpStatus);
    }

    public function isRateLimited(): bool
    {
        return $this->rateLimited;
    }

    /**
     * @return list<ScanReadFailure>
     */
    public function all(): array
    {
        return $this->failures;
    }
}
