<?php

declare(strict_types=1);

namespace App\ApiResource\Pve;

use App\Dto\Pve\ScanReadFailure;

class ScanReadFailureResource
{
    public string $characterName = '';

    public ?int $contractId = null;

    public string $reason = '';

    public ?int $httpStatus = null;

    public static function fromFailure(ScanReadFailure $failure): self
    {
        $resource = new self();
        $resource->characterName = $failure->characterName;
        $resource->contractId = $failure->contractId;
        $resource->reason = $failure->reason->value;
        $resource->httpStatus = $failure->httpStatus;

        return $resource;
    }
}
