<?php

declare(strict_types=1);

namespace App\ApiResource\Intel;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model;
use App\ApiResource\Input\Intel\IntelAlertInput;
use App\State\Processor\Intel\IntelAlertProcessor;

#[ApiResource(
    shortName: 'IntelAlert',
    operations: [
        new Post(
            uriTemplate: '/intel/alerts',
            status: 200,
            input: IntelAlertInput::class,
            processor: IntelAlertProcessor::class,
            normalizationContext: ['skip_null_values' => false],
            openapi: new Model\Operation(
                summary: 'Send a hostile intel report through the Web push and Discord channels of the pilot',
                tags: ['Intel'],
            ),
        ),
    ],
    security: "is_granted('ROLE_USER')",
)]
final class IntelAlert
{
    #[ApiProperty(identifier: true)]
    public string $id = 'intel-alert';

    #[ApiProperty(required: true)]
    public bool $sent = false;
}
