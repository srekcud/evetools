<?php

declare(strict_types=1);

namespace App\ApiResource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model;
use App\State\Provider\Admin\SdeCacheUsageProvider;

#[ApiResource(
    shortName: 'SdeCacheUsage',
    description: 'SDE cache usage of the web process',
    operations: [
        new Get(
            uriTemplate: '/admin/sde-cache',
            provider: SdeCacheUsageProvider::class,
            openapi: new Model\Operation(summary: 'Get the SDE cache usage', tags: ['Administration']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
    security: "is_granted('ROLE_USER')",
)]
class SdeCacheUsageResource
{
    #[ApiProperty(identifier: true)]
    public string $id = 'sde-cache';

    public bool $apcuEnabled = false;

    public ?int $usedMemoryBytes = null;

    public ?int $totalMemoryBytes = null;

    public ?int $hits = null;

    public ?int $misses = null;

    public ?string $since = null;
}
